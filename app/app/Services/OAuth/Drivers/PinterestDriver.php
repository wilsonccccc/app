<?php

namespace App\Services\OAuth\Drivers;

use App\Contracts\OAuthDriver;
use App\Exceptions\OAuthRefreshException;
use App\Services\OAuth\Concerns\VerifiesGrantedScopes;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class PinterestDriver implements OAuthDriver
{
    use VerifiesGrantedScopes;

    public function getAuthUrl(string $state): string
    {
        $params = http_build_query([
            'client_id' => config('services.pinterest.client_id'),
            'redirect_uri' => config('services.pinterest.redirect_uri'),
            'response_type' => 'code',
            'scope' => config('services.pinterest.scopes'),
            'state' => $state,
        ]);

        return "https://www.pinterest.com/oauth/?{$params}";
    }

    public function exchange(string $code, array $stateData = []): array
    {
        $response = Http::asForm()
            ->withHeaders([
                'Authorization' => 'Basic '.$this->basicToken(),
            ])
            ->post('https://api.pinterest.com/v5/oauth/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => config('services.pinterest.redirect_uri'),
            ])
            ->throw()
            ->json();

        $this->ensureScopesGranted('pinterest', $response['scope'] ?? null);

        return [
            'access_token' => $response['access_token'],
            'expires_in' => $response['expires_in'],
            'refresh_token' => $response['refresh_token'],
        ];
    }

    public function refresh(array $session): array
    {
        try {
            $response = Http::asForm()
                ->withHeaders([
                    'Authorization' => 'Basic '.$this->basicToken(),
                ])
                ->post('https://api.pinterest.com/v5/oauth/token', [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $session['refresh_token'],
                ])
                ->throw();
        } catch (RequestException $e) {
            throw $this->mapRefreshException($e);
        }

        $body = $response->json();

        return array_filter([
            'access_token' => $body['access_token'],
            'expires_in' => $body['expires_in'],
            'refresh_token' => $body['refresh_token'] ?? null,
        ]);
    }

    public function getUserProfile(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->get('https://api.pinterest.com/v5/user_account')
            ->throw()
            ->json();

        return [
            'id' => $response['username'],
            'username' => $response['username'],
            'avatar_url' => $response['profile_image'] ?? null,
        ];
    }

    private function basicToken(): string
    {
        return base64_encode(
            config('services.pinterest.client_id').':'.config('services.pinterest.client_secret')
        );
    }

    private function mapRefreshException(RequestException $e): OAuthRefreshException
    {
        $response = $e->response;
        $body = $response instanceof Response ? $response->json() : null;
        $rawBody = $response instanceof Response ? $response->body() : null;
        $status = $response?->status();

        $errorCode = null;
        $errorMessage = null;

        if (is_array($body)) {
            $errorCode = isset($body['code']) ? (string) $body['code'] : ($body['error'] ?? null);
            $errorMessage = $body['message'] ?? $body['error_description'] ?? null;
        }

        return new OAuthRefreshException(
            message: 'Pinterest token refresh failed: '.($errorMessage ?? 'http_'.($status ?? 'unknown')),
            requiresReconnect: in_array($status, [400, 401], true),
            errorCode: $errorCode,
            responseBody: $rawBody,
            previous: $e,
        );
    }
}
