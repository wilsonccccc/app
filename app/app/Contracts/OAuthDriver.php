<?php

namespace App\Contracts;

interface OAuthDriver
{
    public function getAuthUrl(string $state): string;

    /**
     * @param  array<string, mixed>  $stateData
     * @return array{access_token: string, expires_in: int, refresh_token?: string}
     */
    public function exchange(string $code, array $stateData = []): array;

    /**
     * @return array{access_token: string, expires_in: int, refresh_token?: string}
     */
    public function refresh(array $session): array;

    /**
     * `username` is the handle: it identifies the account, is compared on a
     * reconnect, and becomes the profile-url slug. `display_name` is what the
     * product shows and is optional — a platform that has no name apart from
     * the handle omits it and the handle is shown instead.
     *
     * @return array{id: string, username: string, display_name?: string, avatar_url: string|null}
     */
    public function getUserProfile(string $accessToken): array;
}
