<?php

namespace App\Models\Concerns;

use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The account's API key: one token, provisioned on demand, revealable and
 * rotatable. Every other token stays what it always was — created by hand or
 * by `zilfu login`, shown once, revoked one at a time.
 */
trait HasPrimaryApiToken
{
    /**
     * The name the key carries in the token list. Users never type it.
     */
    public const PRIMARY_TOKEN_NAME = 'Default';

    public function primaryApiToken(): ?PersonalAccessToken
    {
        return $this->tokens()->where('is_primary', true)->first();
    }

    /**
     * The key, minting one the first time it is asked for. Called on every
     * view of the API settings, so accounts that predate the key get one the
     * moment they look for it, and a fresh signup never sees an empty state.
     */
    public function ensurePrimaryApiToken(): PersonalAccessToken
    {
        if ($existing = $this->primaryApiToken()) {
            return $existing;
        }

        /**
         * Two parallel loads of the same page would otherwise mint two keys,
         * and the loser would be a live credential nothing displays. The user
         * row is the lock: cheap, and already unique per caller.
         */
        return DB::transaction(function () {
            User::query()->whereKey($this->getKey())->lockForUpdate()->first();

            return $this->primaryApiToken() ?? $this->issuePrimaryApiToken();
        });
    }

    /**
     * Replace the key. The old one dies with it — that is the point of the
     * button — so every client holding it starts failing immediately.
     */
    public function rotatePrimaryApiToken(): PersonalAccessToken
    {
        /**
         * Locked for the same reason minting is: two rotates in flight would
         * each delete the rows they can see and then insert their own, leaving
         * a second primary that `primaryApiToken()` never returns — a live
         * credential the UI cannot show, rotate or revoke.
         */
        return DB::transaction(function () {
            User::query()->whereKey($this->getKey())->lockForUpdate()->first();

            $this->tokens()->where('is_primary', true)->delete();

            return $this->issuePrimaryApiToken();
        });
    }

    /**
     * Mint the token, then keep an encrypted copy of the plaintext Sanctum is
     * about to forget. Authentication still runs off the sha256 in `token`.
     */
    private function issuePrimaryApiToken(): PersonalAccessToken
    {
        $new = $this->createToken(self::PRIMARY_TOKEN_NAME);

        /** @var PersonalAccessToken $token */
        $token = $new->accessToken;

        $token->forceFill([
            'is_primary' => true,
            'secret' => $new->plainTextToken,
        ])->save();

        return $token;
    }
}
