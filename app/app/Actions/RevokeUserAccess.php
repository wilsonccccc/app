<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

/**
 * Cut off every credential an account holds: password, remember-me cookie,
 * sessions, API tokens and MCP OAuth grants.
 *
 * Used when someone proves ownership of an email that an unverified account
 * already claimed. Whoever made that account picked its password without ever
 * proving the address was theirs, so nothing they hold can carry over.
 */
class RevokeUserAccess
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $user->forceFill([
                'password' => null,
                'remember_token' => Str::random(60),
            ])->save();

            $user->tokens()->delete();

            $accessTokenIds = Passport::token()->newQuery()
                ->where('user_id', $user->getKey())
                ->pluck('id');

            Passport::token()->newQuery()
                ->whereIn('id', $accessTokenIds)
                ->update(['revoked' => true]);

            Passport::refreshToken()->newQuery()
                ->whereIn('access_token_id', $accessTokenIds)
                ->update(['revoked' => true]);

            Passport::authCode()->newQuery()
                ->where('user_id', $user->getKey())
                ->update(['revoked' => true]);
        });

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->delete();
        }

        // The account keeps having a key; just not the one the old holder saw.
        $user->ensurePrimaryApiToken();
    }
}
