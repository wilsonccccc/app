<?php

namespace App\Services\OAuth\Drivers;

use App\Contracts\InspectsGrantedScopes;
use App\Contracts\OAuthDriver;
use App\Exceptions\OAuthConnectRefusedException;
use App\Exceptions\OAuthRefreshException;
use App\Models\Account;
use App\Services\OAuth\Concerns\DetectsScopeDenial;
use App\Services\OAuth\Concerns\VerifiesGrantedScopes;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class InstagramDriver implements InspectsGrantedScopes, OAuthDriver
{
    use DetectsScopeDenial;
    use VerifiesGrantedScopes;

    /**
     * Instagram reports its grants once, in the token exchange, and offers no
     * permissions endpoint to ask again — so an existing token can only be
     * inspected by *using* it. This probes the comments edge, which is exactly
     * the call the first-comment feature makes, and reads a refusal as proof
     * the scope is absent.
     *
     * It never reports anything as granted. A successful probe proves one
     * scope, and a partial `granted` list would be read as exhaustive and mark
     * every other scope denied — so success deliberately records nothing and
     * leaves the account Unknown, which is permissive.
     */
    public function inspectScopes(Account $account): array
    {
        $unknown = ['granted' => null, 'denied' => []];

        $session = json_decode($account->session, true);
        $token = $session['access_token'] ?? null;

        if (! is_string($token)) {
            return $unknown;
        }

        try {
            $media = Http::get("https://graph.instagram.com/v22.0/{$account->sid}/media", [
                'fields' => 'id',
                'limit' => 1,
                'access_token' => $token,
            ])->throw()->json();
        } catch (\Throwable) {
            return $unknown;
        }

        $mediaId = $media['data'][0]['id'] ?? null;

        // Nothing published yet, so nothing to read comments on. Silence is the
        // right answer — there is no evidence either way.
        if (! is_string($mediaId)) {
            return $unknown;
        }

        try {
            Http::get("https://graph.instagram.com/v22.0/{$mediaId}/comments", [
                'fields' => 'id',
                'limit' => 1,
                'access_token' => $token,
            ])->throw();
        } catch (RequestException $e) {
            return $this->isScopeDenied($e)
                ? ['granted' => null, 'denied' => ['instagram_business_manage_comments']]
                : $unknown;
        } catch (\Throwable) {
            return $unknown;
        }

        return $unknown;
    }

    public function getAuthUrl(string $state): string
    {
        $params = http_build_query([
            'client_id' => config('services.instagram.client_id'),
            'redirect_uri' => config('services.instagram.redirect_uri'),
            'scope' => config('services.instagram.scopes'),
            'response_type' => 'code',
            'state' => $state,
        ]);

        return "https://www.instagram.com/oauth/authorize?{$params}";
    }

    public function exchange(string $code, array $stateData = []): array
    {
        $shortLived = Http::asForm()->post('https://api.instagram.com/oauth/access_token', [
            'client_id' => config('services.instagram.client_id'),
            'client_secret' => config('services.instagram.client_secret'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => config('services.instagram.redirect_uri'),
            'code' => $code,
        ])->throw()->json();

        $granted = $this->ensureScopesGranted(
            'instagram',
            $shortLived['permissions'] ?? $shortLived['data'][0]['permissions'] ?? null,
        );

        $longLived = Http::get('https://graph.instagram.com/access_token', [
            'grant_type' => 'ig_exchange_token',
            'client_secret' => config('services.instagram.client_secret'),
            'access_token' => $shortLived['access_token'],
        ])->throw()->json();

        return [
            'access_token' => $longLived['access_token'],
            'expires_in' => $longLived['expires_in'],
            'granted_scopes' => $granted,
        ];
    }

    public function refresh(array $session): array
    {
        try {
            $response = Http::get('https://graph.instagram.com/refresh_access_token', [
                'grant_type' => 'ig_refresh_token',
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
        try {
            $response = Http::get('https://graph.instagram.com/v22.0/me', [
                'fields' => 'id,username,profile_picture_url',
                'access_token' => $accessToken,
            ])->throw()->json();
        } catch (RequestException $e) {
            $message = $e->response->json('error.message');

            if ($e->response->forbidden()
                && is_string($message)
                && str_contains(strtolower($message), 'instagram account type is not business or creator')) {
                throw new OAuthConnectRefusedException(
                    'Instagram requires a Business or Creator account. Switch your account type in Instagram, then connect it again.',
                    previous: $e,
                );
            }

            throw $e;
        }

        return [
            'id' => $response['id'],
            'username' => $response['username'],
            'avatar_url' => $response['profile_picture_url'] ?? null,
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
            message: 'Instagram token refresh failed: '.($errorMessage ?? 'http_'.($status ?? 'unknown')),
            requiresReconnect: $status === 400,
            errorCode: $errorCode !== '' ? $errorCode : null,
            responseBody: $rawBody,
            previous: $e,
        );
    }
}
