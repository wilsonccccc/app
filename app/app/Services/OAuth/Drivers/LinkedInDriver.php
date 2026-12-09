<?php

namespace App\Services\OAuth\Drivers;

use App\Contracts\OAuthDriver;
use App\Exceptions\OAuthRefreshException;
use App\Services\OAuth\Concerns\VerifiesGrantedScopes;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class LinkedInDriver implements OAuthDriver
{
    use VerifiesGrantedScopes;

    public function getAuthUrl(string $state): string
    {
        $params = http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.linkedin.client_id'),
            'redirect_uri' => config('services.linkedin.redirect_uri'),
            'scope' => config('services.linkedin.scopes'),
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return "https://www.linkedin.com/oauth/v2/authorization?{$params}";
    }

    public function exchange(string $code, array $stateData = []): array
    {
        $tokens = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => config('services.linkedin.client_id'),
            'client_secret' => config('services.linkedin.client_secret'),
            'redirect_uri' => config('services.linkedin.redirect_uri'),
        ])->throw()->json();

        $this->ensureScopesGranted('linkedin', $tokens['scope'] ?? null);

        $accessToken = $tokens['access_token'];
        $expiresIn = $tokens['expires_in'];
        $refreshToken = $tokens['refresh_token'] ?? null;

        $profile = $this->fetchProfile($accessToken);
        $orgPages = $this->fetchOrganizationPages($accessToken);

        $pages = [
            [
                'id' => 'urn:li:person:'.$profile['id'],
                'name' => $profile['name'],
                'picture' => $profile['picture'],
                'access_token' => $accessToken,
                'expires_in' => $expiresIn,
                'refresh_token' => $refreshToken,
            ],
            ...$orgPages,
        ];

        return [
            'access_token' => $accessToken,
            'expires_in' => $expiresIn,
            'refresh_token' => $refreshToken,
            'pages' => array_map(fn (array $page) => [
                ...$page,
                'access_token' => $accessToken,
                'expires_in' => $expiresIn,
                'refresh_token' => $refreshToken,
            ], $pages),
        ];
    }

    public function refresh(array $session): array
    {
        try {
            $response = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $session['refresh_token'] ?? '',
                'client_id' => config('services.linkedin.client_id'),
                'client_secret' => config('services.linkedin.client_secret'),
            ])->throw();
        } catch (RequestException $e) {
            throw $this->mapRefreshException($e);
        }

        $body = $response->json();

        return [
            'access_token' => $body['access_token'],
            'expires_in' => $body['expires_in'],
            'refresh_token' => $body['refresh_token'] ?? $session['refresh_token'] ?? null,
        ];
    }

    public function getUserProfile(string $accessToken): array
    {
        $profile = $this->fetchProfile($accessToken);

        return [
            'id' => 'urn:li:person:'.$profile['id'],
            'username' => $profile['name'],
            'avatar_url' => $profile['picture'],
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
            message: 'LinkedIn token refresh failed: '.($errorCode ?? 'http_'.($status ?? 'unknown')),
            requiresReconnect: $requiresReconnect,
            errorCode: $errorCode,
            responseBody: $rawBody,
            previous: $e,
        );
    }

    /**
     * @return array{id: string, name: string, picture: string|null}
     */
    private function fetchProfile(string $accessToken): array
    {
        try {
            $response = Http::withToken($accessToken)
                ->get('https://api.linkedin.com/v2/userinfo')
                ->json();

            if (is_array($response) && isset($response['sub'])) {
                return [
                    'id' => $response['sub'],
                    'name' => $response['name'] ?? 'LinkedIn Member',
                    'picture' => $response['picture'] ?? null,
                ];
            }
        } catch (\Throwable) {
            // Fall through to legacy /v2/me below.
        }

        $response = Http::withToken($accessToken)
            ->get('https://api.linkedin.com/v2/me', [
                'projection' => '(id,localizedFirstName,localizedLastName,profilePicture(displayImage~:playableStreams))',
            ])
            ->throw()
            ->json();

        $name = trim(($response['localizedFirstName'] ?? '').' '.($response['localizedLastName'] ?? ''));

        return [
            'id' => $response['id'],
            'name' => $name !== '' ? $name : 'LinkedIn Member',
            'picture' => $this->extractProfilePicture($response),
        ];
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    private function extractProfilePicture(array $profile): ?string
    {
        return $this->extractLargestImage($profile['profilePicture']['displayImage~']['elements'] ?? []);
    }

    /**
     * Picks the highest-resolution rendition out of a decorated LinkedIn image,
     * whose payload has the same shape for a member photo and a page logo.
     *
     * @param  array<int, array<string, mixed>>  $elements
     */
    private function extractLargestImage(array $elements): ?string
    {
        $largest = collect($elements)
            ->sortByDesc(fn (array $el) => ($el['data']['com.linkedin.digitalmedia.mediaartifact.StillImage']['storageSize']['width'] ?? 0))
            ->first();

        return $largest['identifiers'][0]['identifier'] ?? null;
    }

    /**
     * @return list<array{id: string, name: string, picture: string|null}>
     */
    private function fetchOrganizationPages(string $accessToken): array
    {
        try {
            $response = Http::withToken($accessToken)
                ->get('https://api.linkedin.com/v2/organizationAcls', [
                    'q' => 'roleAssignee',
                    'role' => 'ADMINISTRATOR',
                    'state' => 'APPROVED',
                ])
                ->throw()
                ->json();
        } catch (\Throwable) {
            // App lacks rw_organization_admin scope — skip org page enumeration.
            return [];
        }

        $orgUrns = collect($response['elements'] ?? [])
            ->pluck('organization')
            ->filter()
            ->unique()
            ->values();

        return $orgUrns
            ->map(fn (string $urn) => $this->fetchOrganization($accessToken, $urn))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array{id: string, name: string, picture: string|null}|null
     */
    private function fetchOrganization(string $accessToken, string $urn): ?array
    {
        $id = (int) str_replace('urn:li:organization:', '', $urn);

        if ($id <= 0) {
            return null;
        }

        $org = $this->requestOrganization($accessToken, $id, withLogo: true)
            ?? $this->requestOrganization($accessToken, $id, withLogo: false);

        if (! is_array($org)) {
            return null;
        }

        return [
            'id' => $urn,
            'name' => $org['localizedName'] ?? $org['vanityName'] ?? "Organization {$id}",
            'picture' => $this->extractLargestImage($org['logoV2']['original~']['elements'] ?? []),
        ];
    }

    /**
     * A page logo is only returned when the projection asks for it, and that
     * decoration is the one part of the call LinkedIn can reject on its own —
     * an app allowed to read the organization is not necessarily allowed to
     * resolve its logo asset. The undecorated retry keeps such a page
     * importable, just without an avatar.
     *
     * @return array<string, mixed>|null
     */
    private function requestOrganization(string $accessToken, int $id, bool $withLogo): ?array
    {
        $query = $withLogo
            ? ['projection' => '(id,localizedName,vanityName,logoV2(original~:playableStreams))']
            : [];

        try {
            $org = Http::withToken($accessToken)
                ->get("https://api.linkedin.com/v2/organizations/{$id}", $query)
                ->throw()
                ->json();
        } catch (\Throwable) {
            return null;
        }

        return is_array($org) ? $org : null;
    }
}
