<?php

namespace App\Services\OAuth\Drivers;

use App\Contracts\OAuthDriver;
use App\Exceptions\OAuthRefreshException;
use App\Services\OAuth\Concerns\VerifiesGrantedScopes;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class TikTokDriver implements OAuthDriver
{
    use VerifiesGrantedScopes;

    public function getAuthUrl(string $state): string
    {
        $params = http_build_query([
            'client_key' => config('services.tiktok.client_key'),
            'redirect_uri' => config('services.tiktok.redirect_uri'),
            'scope' => config('services.tiktok.scopes'),
            'response_type' => 'code',
            'state' => $state,
        ]);

        return "https://www.tiktok.com/v2/auth/authorize/?{$params}";
    }

    public function exchange(string $code, array $stateData = []): array
    {
        $response = Http::asForm()->post('https://open.tiktokapis.com/v2/oauth/token/', [
            'client_key' => config('services.tiktok.client_key'),
            'client_secret' => config('services.tiktok.client_secret'),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => config('services.tiktok.redirect_uri'),
        ])->throw()->json();

        if (! isset($response['access_token'])) {
            throw new \RuntimeException('TikTok token exchange failed: '.($response['error'] ?? 'missing access_token'));
        }

        $this->ensureScopesGranted('tiktok', $response['scope'] ?? null);

        return [
            'access_token' => $response['access_token'],
            'expires_in' => $response['expires_in'],
            'refresh_token' => $response['refresh_token'],
        ];
    }

    public function refresh(array $session): array
    {
        try {
            $response = Http::asForm()->post('https://open.tiktokapis.com/v2/oauth/token/', [
                'client_key' => config('services.tiktok.client_key'),
                'client_secret' => config('services.tiktok.client_secret'),
                'grant_type' => 'refresh_token',
                'refresh_token' => $session['refresh_token'],
            ])->throw();
        } catch (RequestException $e) {
            throw $this->mapRefreshException($e);
        }

        $body = $response->json();

        // TikTok can answer 200 with an error body instead of a 4xx.
        if (! isset($body['access_token'])) {
            $errorCode = is_array($body) ? ($body['error'] ?? null) : null;

            throw new OAuthRefreshException(
                message: 'TikTok token refresh failed: '.($errorCode ?? 'missing access_token'),
                requiresReconnect: in_array($errorCode, ['invalid_grant', 'invalid_request'], true),
                errorCode: $errorCode,
                responseBody: $response->body(),
            );
        }

        return array_filter([
            'access_token' => $body['access_token'],
            'expires_in' => $body['expires_in'],
            'refresh_token' => $body['refresh_token'] ?? null,
        ]);
    }

    public function getUserProfile(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->get('https://open.tiktokapis.com/v2/user/info/', [
                'fields' => 'open_id,display_name,avatar_url,username',
            ])->throw()->json();

        $user = $response['data']['user'];

        return [
            'id' => $user['open_id'],
            'username' => $user['username'] ?? $user['display_name'],
            'avatar_url' => $user['avatar_url'] ?? null,
        ];
    }

    private function mapRefreshException(RequestException $e): OAuthRefreshException
    {
        $response = $e->response;
        $body = $response instanceof Response ? $response->json() : null;
        $errorCode = is_array($body) ? ($body['error'] ?? null) : null;
        $rawBody = $response instanceof Response ? $response->body() : null;
        $status = $response?->status();

        $requiresReconnect = $status === 400
            && in_array($errorCode, ['invalid_grant', 'invalid_request'], true);

        return new OAuthRefreshException(
            message: 'TikTok token refresh failed: '.($errorCode ?? 'http_'.($status ?? 'unknown')),
            requiresReconnect: $requiresReconnect,
            errorCode: $errorCode,
            responseBody: $rawBody,
            previous: $e,
        );
    }
}
