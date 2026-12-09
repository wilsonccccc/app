<?php

namespace App\Services\OAuth\Drivers;

use App\Contracts\InspectsGrantedScopes;
use App\Contracts\OAuthDriver;
use App\Exceptions\OAuthNoPagesGrantedException;
use App\Models\Account;
use App\Services\OAuth\Concerns\VerifiesGrantedScopes;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FacebookDriver implements InspectsGrantedScopes, OAuthDriver
{
    use VerifiesGrantedScopes;

    /**
     * Page tokens can be inspected directly: debug_token reports both the
     * scopes on the token and the granular per-Page grants, which is exactly
     * the pair needed to tell "this Page was never shared this permission"
     * from "this token never had it at all".
     */
    public function inspectScopes(Account $account): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'] ?? null;

        if (! is_string($token)) {
            return ['granted' => null, 'denied' => []];
        }

        try {
            $response = Http::get('https://graph.facebook.com/v22.0/debug_token', [
                'input_token' => $token,
                'access_token' => config('services.facebook.client_id').'|'.config('services.facebook.client_secret'),
            ])->throw()->json();
        } catch (\Throwable $e) {
            Log::warning('Facebook scope inspection failed', [
                'account_id' => $account->id,
                'message' => $e->getMessage(),
            ]);

            return ['granted' => null, 'denied' => []];
        }

        $scopes = $response['data']['scopes'] ?? null;

        if (! is_array($scopes)) {
            return ['granted' => null, 'denied' => []];
        }

        return [
            'granted' => array_values(array_filter($scopes, is_string(...))),
            'denied' => $this->missingPageScopes(
                $this->parseGranularScopes($response['data']['granular_scopes'] ?? null),
                ['id' => $account->sid, 'name' => $account->display_name],
            ),
        ];
    }

    public function getAuthUrl(string $state): string
    {
        $scopes = config('services.facebook.scopes');

        // read_insights (post reach and clicks) is still in App Review, so only
        // request it for the app owner who can use it as a developer/tester
        // while it's unapproved.
        //
        // It is appended here rather than added to config('services.facebook.scopes')
        // on purpose: ensureScopesGranted() diffs the granted list against that
        // config and throws on anything missing, so listing an unapproved scope
        // there would make it mandatory at connect for every customer and break
        // connecting outright.
        if (auth()->user()?->isAppOwner()) {
            $scopes .= ',read_insights';
        }

        $params = http_build_query([
            'client_id' => config('services.facebook.client_id'),
            'redirect_uri' => config('services.facebook.redirect_uri'),
            'scope' => $scopes,
            'response_type' => 'code',
            'state' => $state,
            'auth_type' => 'rerequest',
        ]);

        return "https://www.facebook.com/v22.0/dialog/oauth?{$params}";
    }

    public function exchange(string $code, array $stateData = []): array
    {
        $shortLived = Http::get('https://graph.facebook.com/v22.0/oauth/access_token', [
            'client_id' => config('services.facebook.client_id'),
            'client_secret' => config('services.facebook.client_secret'),
            'redirect_uri' => config('services.facebook.redirect_uri'),
            'code' => $code,
        ])->throw()->json();

        $longLived = Http::get('https://graph.facebook.com/v22.0/oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('services.facebook.client_id'),
            'client_secret' => config('services.facebook.client_secret'),
            'fb_exchange_token' => $shortLived['access_token'],
        ])->throw()->json();

        $accessToken = $longLived['access_token'];

        $granted = $this->ensureScopesGranted('facebook', $this->fetchGrantedPermissions($accessToken));

        $response = Http::get('https://graph.facebook.com/v22.0/me/accounts', [
            'fields' => 'id,name,access_token,picture',
            'limit' => 100,
            'access_token' => $accessToken,
        ])->throw()->json();

        $pages = $response['data'];

        while (isset($response['paging']['next'])) {
            $response = Http::get($response['paging']['next'])->throw()->json();
            $pages = array_merge($pages, $response['data']);
        }

        if ($pages === []) {
            throw new OAuthNoPagesGrantedException('facebook');
        }

        $granularScopes = $this->fetchGranularScopes($accessToken);

        return [
            'access_token' => $accessToken,
            'expires_in' => $longLived['expires_in'] ?? 5184000,
            'pages' => collect($pages)->map(fn (array $page) => [
                'id' => $page['id'],
                'name' => $page['name'],
                'access_token' => $page['access_token'],
                'picture' => $page['picture']['data']['url'] ?? null,
                'missing_scopes' => $this->missingPageScopes($granularScopes, $page),
                // Carried per page rather than alongside them: the import flow
                // parks this array in the cache and hands it to ImportOAuthPages
                // page by page, so anything the account needs has to travel
                // with the page it belongs to.
                'granted_scopes' => $granted,
            ])->all(),
        ];
    }

    public function refresh(array $session): array
    {
        return [
            'access_token' => $session['access_token'],
            'expires_in' => 0,
        ];
    }

    public function getUserProfile(string $accessToken): array
    {
        $response = Http::get('https://graph.facebook.com/v22.0/me', [
            'fields' => 'id,name',
            'access_token' => $accessToken,
        ])->throw()->json();

        return [
            'id' => $response['id'],
            'username' => $response['name'],
            'avatar_url' => null,
        ];
    }

    /**
     * Facebook returns no scope in the token response, so the granted set has
     * to be read back — a declined permission is otherwise invisible until a
     * Graph call 400s weeks later.
     *
     * @return list<string>|null null when the check itself could not run
     */
    private function fetchGrantedPermissions(string $accessToken): ?array
    {
        try {
            $response = Http::get('https://graph.facebook.com/v22.0/me/permissions', [
                'access_token' => $accessToken,
            ])->throw()->json();
        } catch (\Throwable $e) {
            Log::warning('Facebook permission check failed', ['message' => $e->getMessage()]);

            return null;
        }

        if (! is_array($response['data'] ?? null)) {
            return null;
        }

        return collect($response['data'])
            ->filter(fn ($row): bool => is_array($row) && ($row['status'] ?? null) === 'granted')
            ->pluck('permission')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Page-level grants: the consent screen lets users share a Page while
     * withholding a permission for it, so a Page can be importable but unable
     * to publish. Maps scope => granted page ids (null = every page).
     *
     * @return array<string, list<string>|null>|null null when unavailable
     */
    private function fetchGranularScopes(string $accessToken): ?array
    {
        try {
            $response = Http::get('https://graph.facebook.com/v22.0/debug_token', [
                'input_token' => $accessToken,
                'access_token' => config('services.facebook.client_id').'|'.config('services.facebook.client_secret'),
            ])->throw()->json();
        } catch (\Throwable $e) {
            Log::warning('Facebook granular scope check failed', ['message' => $e->getMessage()]);

            return null;
        }

        return $this->parseGranularScopes($response['data']['granular_scopes'] ?? null);
    }

    /**
     * @param  mixed  $granularScopes
     * @return array<string, list<string>|null>|null
     */
    private function parseGranularScopes($granularScopes): ?array
    {
        if (! is_array($granularScopes)) {
            return null;
        }

        return collect($granularScopes)
            ->filter(fn ($entry): bool => is_array($entry) && str_starts_with((string) ($entry['scope'] ?? ''), 'pages_'))
            ->mapWithKeys(fn (array $entry): array => [
                $entry['scope'] => isset($entry['target_ids'])
                    ? array_map(strval(...), $entry['target_ids'])
                    : null,
            ])
            ->all();
    }

    /**
     * @param  array<string, list<string>|null>|null  $granularScopes
     * @param  array<string, mixed>  $page
     * @return list<string>
     */
    private function missingPageScopes(?array $granularScopes, array $page): array
    {
        if ($granularScopes === null) {
            return [];
        }

        $missing = [];

        foreach ($granularScopes as $scope => $targetIds) {
            if ($targetIds !== null && ! in_array((string) $page['id'], $targetIds, true)) {
                $missing[] = $scope;
            }
        }

        if ($missing !== []) {
            Log::warning('Facebook page missing granted scopes', [
                'page_id' => $page['id'],
                'page_name' => $page['name'] ?? null,
                'missing' => $missing,
            ]);
        }

        return $missing;
    }
}
