<?php

namespace App\Services\OAuth\Drivers;

use App\Contracts\OAuthDriver;
use App\Exceptions\OAuthRefreshException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ThreadsDriver implements OAuthDriver
{
    public function getAuthUrl(string $state): string
    {
        $params = http_build_query([
            'client_id' => config('services.threads.client_id'),
            'redirect_uri' => config('services.threads.redirect_uri'),
            'scope' => config('services.threads.scopes'),
            'response_type' => 'code',
            'state' => $state,
        ]);

        return "https://www.threads.net/oauth/authorize?{$params}";
    }

    /**
     * Unlike every other driver, granted scopes cannot be verified here: the
     * Threads token exchange returns only access_token + user_id, and Threads
     * exposes no /me/permissions equivalent. A partially-granted token is only
     * detectable when a later call fails.
     */
    public function exchange(string $code, array $stateData = []): array
    {
        $shortLived = Http::asForm()->post('https://graph.threads.net/oauth/access_token', [
            'client_id' => config('services.threads.client_id'),
            'client_secret' => config('services.threads.client_secret'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => config('services.threads.redirect_uri'),
            'code' => $code,
        ])->throw()->json();

        $longLived = Http::get('https://graph.threads.net/access_token', [
            'grant_type' => 'th_exchange_token',
            'client_secret' => config('services.threads.client_secret'),
            'access_token' => $shortLived['access_token'],
        ])->throw()->json();

        return [
            'access_token' => $longLived['access_token'],
            'expires_in' => $longLived['expires_in'],
        ];
    }

    public function refresh(array $session): array
    {
        try {
            $response = Http::get('https://graph.threads.net/refresh_access_token', [
                'grant_type' => 'th_refresh_token',
                'access_token' => $session['access_token'],
            ])->throw();
        } catch (RequestException $e) {
            throw $this->mapRefreshException($e);
        }

        $body = $response->json();

        return [
            'access_token' => $body['access_token'],
            'expires_in' => $body['expires_in'],
        ];
    }

    public function getUserProfile(string $accessToken): array
    {
        $response = Http::get('https://graph.threads.net/v1.0/me', [
            'fields' => 'id,username,threads_profile_picture_url',
            'access_token' => $accessToken,
        ])->throw()->json();

        return [
            'id' => $response['id'],
            'username' => $response['username'],
            'avatar_url' => $response['threads_profile_picture_url'] ?? null,
        ];
    }

    private function mapRefreshException(RequestException $e): OAuthRefreshException
    {
        $response = $e->response;
        $body = $response instanceof Response ? $response->json() : null;
        $error = is_array($body) ? ($body['error'] ?? null) : null;
        $errorCode = is_array($error) ? (string) ($error['code'] ?? '') : null;
        $errorMessage = is_array($error) ? ($error['message'] ?? null) : null;
        $rawBody = $response instanceof Response ? $response->body() : null;
        $status = $response?->status();

        return new OAuthRefreshException(
            message: 'Threads token refresh failed: '.($errorMessage ?? 'http_'.($status ?? 'unknown')),
            requiresReconnect: $status === 400,
            errorCode: $errorCode !== '' ? $errorCode : null,
            responseBody: $rawBody,
            previous: $e,
        );
    }
}
