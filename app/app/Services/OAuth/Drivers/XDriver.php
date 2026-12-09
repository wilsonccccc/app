<?php

namespace App\Services\OAuth\Drivers;

use App\Contracts\OAuthDriver;
use App\Exceptions\OAuthRefreshException;
use App\Services\OAuth\Concerns\VerifiesGrantedScopes;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class XDriver implements OAuthDriver
{
    use VerifiesGrantedScopes;

    /**
     * X caps the authorize endpoint's `state` at 500 characters and answers
     * an over-long one with its own "Something went wrong" page, before the
     * user ever sees a consent screen. An encrypted state carrying the
     * 86-character PKCE verifier lands at 456 characters on a bare connect,
     * so anything extra — a reconnect sid, a redirect_to — pushed it to 512
     * and broke the flow. The verifier is therefore parked server-side under
     * the state it belongs to, and the state itself goes out untouched.
     */
    public function getAuthUrl(string $state): string
    {
        $verifier = $this->generateCodeVerifier();

        Cache::put($this->verifierKey($state), $verifier, now()->addMinutes(15));

        $params = http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.x.client_id'),
            'redirect_uri' => config('services.x.redirect_uri'),
            'scope' => config('services.x.scopes'),
            'state' => $state,
            'code_challenge' => $this->codeChallenge($verifier),
            'code_challenge_method' => 'S256',
        ]);

        return "https://x.com/i/oauth2/authorize?{$params}";
    }

    public function exchange(string $code, array $stateData = []): array
    {
        $verifier = $this->resolveCodeVerifier($stateData);

        if (! $verifier) {
            throw new RuntimeException('Missing PKCE code_verifier for the X OAuth flow.');
        }

        $response = Http::asForm()
            ->connectTimeout(5)
            ->timeout(30)
            ->withHeaders(['Authorization' => 'Basic '.$this->basicToken()])
            ->post('https://api.x.com/2/oauth2/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => config('services.x.redirect_uri'),
                'code_verifier' => $verifier,
            ])
            ->throw()
            ->json();

        $this->ensureScopesGranted('x', $response['scope'] ?? null);

        return array_filter([
            'access_token' => $response['access_token'],
            'expires_in' => $response['expires_in'],
            'refresh_token' => $response['refresh_token'] ?? null,
        ], fn ($value) => $value !== null);
    }

    public function refresh(array $session): array
    {
        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(30)
                ->withHeaders(['Authorization' => 'Basic '.$this->basicToken()])
                ->post('https://api.x.com/2/oauth2/token', [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $session['refresh_token'] ?? '',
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
        ], fn ($value) => $value !== null);
    }

    public function getUserProfile(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->get('https://api.x.com/2/users/me', [
                'user.fields' => 'profile_image_url',
            ])
            ->throw()
            ->json();

        $data = $response['data'] ?? [];

        return [
            'id' => $data['id'],
            'username' => $data['username'],
            'avatar_url' => $data['profile_image_url'] ?? null,
        ];
    }

    /**
     * `code_verifier` in the state is the pre-cache format: a flow that was
     * already mid-authorize when this shipped still comes back carrying one,
     * and honouring it keeps those from dying at the callback.
     *
     * @param  array<string, mixed>  $stateData
     */
    private function resolveCodeVerifier(array $stateData): ?string
    {
        $rawState = $stateData['state'] ?? null;

        if (is_string($rawState) && $rawState !== '') {
            $cached = Cache::pull($this->verifierKey($rawState));

            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $inState = $stateData['code_verifier'] ?? null;

        return is_string($inState) && $inState !== '' ? $inState : null;
    }

    private function verifierKey(string $state): string
    {
        return 'oauth:x:pkce:'.hash('sha256', $state);
    }

    private function generateCodeVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
    }

    private function codeChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    private function basicToken(): string
    {
        return base64_encode(
            config('services.x.client_id').':'.config('services.x.client_secret')
        );
    }

    private function mapRefreshException(RequestException $e): OAuthRefreshException
    {
        $response = $e->response;
        $body = $response instanceof Response ? $response->json() : null;
        $errorCode = is_array($body) ? ($body['error'] ?? null) : null;
        $rawBody = $response instanceof Response ? $response->body() : null;
        $status = $response?->status();

        $requiresReconnect = $status === 400
            && in_array($errorCode, ['invalid_grant', 'invalid_request', 'invalid_token'], true);

        return new OAuthRefreshException(
            message: 'X token refresh failed: '.($errorCode ?? 'http_'.($status ?? 'unknown')),
            requiresReconnect: $requiresReconnect,
            errorCode: $errorCode,
            responseBody: $rawBody,
            previous: $e,
        );
    }
}
