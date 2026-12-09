<?php

namespace App\Services\OAuth;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The encrypted `state` that rides the provider round trip. It names exactly
 * one actor: the signed-in member who started the connect (`user_id`), or the
 * client connect link it was started from (`link_id`).
 */
class OAuthState
{
    public static function encode(
        string $social,
        int $spaceId,
        int $userId,
        ?string $redirectTo = null,
        ?string $codeVerifier = null,
        ?string $reconnectSid = null,
    ): string {
        return self::seal([
            'social' => $social,
            'space_id' => $spaceId,
            'user_id' => $userId,
            'redirect_to' => $redirectTo,
            'code_verifier' => $codeVerifier,
            'reconnect_sid' => $reconnectSid,
        ]);
    }

    public static function encodeForLink(string $social, int $spaceId, int $linkId): string
    {
        return self::seal([
            'social' => $social,
            'space_id' => $spaceId,
            'link_id' => $linkId,
        ]);
    }

    /**
     * @return array{social: string, space_id: int, user_id: int|null, link_id: int|null, redirect_to: string|null, code_verifier: string|null, reconnect_sid: string|null}
     */
    public static function decode(string $state): array
    {
        try {
            $decrypted = Crypt::decryptString($state);
        } catch (DecryptException) {
            throw new \InvalidArgumentException('Invalid OAuth state.');
        }

        $data = json_decode($decrypted, true);

        if (! is_array($data) || ! isset($data['social'], $data['space_id'])) {
            throw new \InvalidArgumentException('Invalid OAuth state payload.');
        }

        if (isset($data['user_id']) === isset($data['link_id'])) {
            throw new \InvalidArgumentException('OAuth state must name exactly one actor.');
        }

        return [
            'social' => $data['social'],
            'space_id' => (int) $data['space_id'],
            'user_id' => isset($data['user_id']) ? (int) $data['user_id'] : null,
            'link_id' => isset($data['link_id']) ? (int) $data['link_id'] : null,
            'redirect_to' => $data['redirect_to'] ?? null,
            'code_verifier' => $data['code_verifier'] ?? null,
            'reconnect_sid' => $data['reconnect_sid'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function seal(array $payload): string
    {
        return Crypt::encryptString(json_encode(array_filter($payload, fn ($value) => $value !== null)));
    }
}
