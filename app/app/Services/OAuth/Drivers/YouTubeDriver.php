<?php

namespace App\Services\OAuth\Drivers;

use App\Contracts\DeclaresRefreshWindow;
use App\Contracts\InspectsGrantedScopes;
use App\Contracts\OAuthDriver;
use App\Exceptions\OAuthConnectRefusedException;
use App\Exceptions\OAuthRefreshException;
use App\Models\Account;
use App\Services\OAuth\Concerns\VerifiesGrantedScopes;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YouTubeDriver implements DeclaresRefreshWindow, InspectsGrantedScopes, OAuthDriver
{
    use VerifiesGrantedScopes;

    /**
     * Google's access token lives 3599 seconds, so the manager's default
     * one-hour margin would renew it on every single use. Fifteen minutes
     * still clears PublishPost's 600-second job budget by a wide margin, so a
     * token that survives the check cannot expire mid-upload.
     */
    public function refreshWindowSeconds(): int
    {
        return 900;
    }

    /**
     * Google hands back a complete scope string for a live token, which is
     * exactly what InspectsGrantedScopes requires before a non-null `granted`
     * list is legal — a partial list would be read as exhaustive and mark
     * every scope missing from it as denied.
     *
     * Anything short of a clean 200 leaves the account honestly Unknown: a
     * network blip is not evidence that a permission was withdrawn.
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
            $body = Http::get('https://oauth2.googleapis.com/tokeninfo', [
                'access_token' => $token,
            ])->throw()->json();
        } catch (\Throwable $e) {
            /**
             * Logged for the reason FacebookDriver logs the same failure: a
             * tokeninfo call that keeps failing leaves every YouTube account
             * permanently Unknown, and without a line here nothing explains why
             * no grant is ever recorded.
             */
            Log::warning('YouTube scope inspection failed', [
                'account_id' => $account->id,
                'message' => $e->getMessage(),
            ]);

            return $unknown;
        }

        $scopes = $this->normalizeScopes($body['scope'] ?? null);

        if ($scopes === []) {
            return $unknown;
        }

        return ['granted' => $scopes, 'denied' => []];
    }

    /**
     * access_type=offline and prompt=consent are both mandatory, not
     * belt-and-braces.
     *
     * Google issues a refresh_token only under access_type=offline, and on a
     * *re*-consent it omits the refresh_token entirely unless prompt=consent
     * forces the consent screen again. Drop either one and the connect still
     * looks perfectly healthy — right up until the access token expires about
     * an hour later and OAuthManager::ensureFreshToken has nothing to renew
     * with, at which point the channel is dead with no user-visible cause.
     *
     * Unlike FacebookDriver there is no owner-only scope to append here: both
     * YouTube scopes are approved and both are always requested.
     */
    public function getAuthUrl(string $state): string
    {
        $params = http_build_query([
            'client_id' => config('services.youtube.client_id'),
            'redirect_uri' => config('services.youtube.redirect_uri'),
            'response_type' => 'code',
            'scope' => config('services.youtube.scopes'),
            'state' => $state,
            'access_type' => 'offline',
            'prompt' => 'consent',
        ]);

        return "https://accounts.google.com/o/oauth2/v2/auth?{$params}";
    }

    /**
     * A connect with no refresh_token is refused outright rather than stored.
     *
     * OAuthController filters a null refresh_token out of the session before
     * writing it, so a reconnect that returned none would silently overwrite
     * and destroy the working refresh token already on the account — invisible
     * until the next hour boundary. prompt=consent means this should never
     * fire; if it does, failing the connect loudly is the only honest outcome.
     *
     * The refusals written for the user to read are OAuthConnectRefusedException
     * rather than plain RuntimeExceptions, because the callback's catch-all
     * turns anything else into "Failed to connect account."
     *
     * The granted list is returned so the connect can persist it: a scope
     * withheld today is a capability missing months from now, and only the
     * drivers that return `granted_scopes` give AccountScopes anything to
     * explain that with.
     */
    public function exchange(string $code, array $stateData = []): array
    {
        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.youtube.client_id'),
            'client_secret' => config('services.youtube.client_secret'),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => config('services.youtube.redirect_uri'),
        ])->throw()->json();

        if (! isset($response['access_token'])) {
            throw new \RuntimeException('YouTube token exchange failed: '.($response['error'] ?? 'missing access_token'));
        }

        if (! isset($response['refresh_token'])) {
            throw new OAuthConnectRefusedException('YouTube did not return a refresh token. Reconnect and approve the Google consent screen again.');
        }

        /**
         * The same guard refresh() carries, for the same reason: OAuthController
         * puts this value straight into `now()->addSeconds(...)`, where an
         * absent one is a TypeError inside the callback that the catch-all
         * reports as "Failed to connect account." with no cause on it.
         */
        if (blank($response['expires_in'] ?? null)) {
            throw new OAuthConnectRefusedException('YouTube returned a token with no expiry. Try connecting the account again.');
        }

        $granted = $this->ensureScopesGranted('youtube', $response['scope'] ?? null);

        return [
            'access_token' => $response['access_token'],
            'expires_in' => $response['expires_in'],
            'refresh_token' => $response['refresh_token'],
            'granted_scopes' => $granted,
        ];
    }

    /**
     * Google does not rotate refresh tokens — a renewal response carries no
     * refresh_token at all — so a null one is dropped and OAuthManager falls
     * back to the one already stored. A revoked or expired refresh token comes
     * back as HTTP 400 invalid_grant, which is the only case a reconnect can
     * actually fix.
     *
     * That key, and only that key. A callback-less `array_filter` over the whole
     * bag drops every falsy value, which undoes the guard below it: `expires_in:
     * 0` is not blank, passes the guard, and is then stripped — putting an
     * undefined key into OAuthManager's `now()->addSeconds(...)` inside the
     * refresh lock and past every `catch (OAuthRefreshException)` the callers
     * wrote, which is the exact failure the guard exists to prevent.
     */
    public function refresh(array $session): array
    {
        try {
            $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('services.youtube.client_id'),
                'client_secret' => config('services.youtube.client_secret'),
                'refresh_token' => $session['refresh_token'],
                'grant_type' => 'refresh_token',
            ])->throw();
        } catch (RequestException $e) {
            throw $this->mapRefreshException($e);
        }

        $body = $response->json();

        /**
         * A 200 that is missing either field is not a token, whatever it says.
         * Reading them unguarded put an undefined key straight into
         * OAuthManager's `now()->addSeconds(...)`, inside the refresh lock and
         * past every `catch (OAuthRefreshException)` the callers wrote — so the
         * account would be neither renewed nor marked disconnected.
         */
        if (blank($body['access_token'] ?? null) || blank($body['expires_in'] ?? null)) {
            throw new OAuthRefreshException(
                message: 'YouTube token refresh failed: malformed response',
                requiresReconnect: false,
                responseBody: $response->body(),
            );
        }

        $tokens = [
            'access_token' => $body['access_token'],
            'expires_in' => $body['expires_in'],
        ];

        if (($body['refresh_token'] ?? null) !== null) {
            $tokens['refresh_token'] = $body['refresh_token'];
        }

        return $tokens;
    }

    /**
     * The username is the channel's customUrl handle with its leading '@'
     * stripped, never snippet.title: the handle doubles as the profile-url
     * slug and Account::handleProfileUrl rejects anything outside
     * [A-Za-z0-9._-], so a display name like 'Acme Kitchen' would resolve to
     * no profile link at all. A channel that never claimed a handle has no
     * customUrl, and falls back to its channel id — decided by comparing the
     * stripped handle against '', because `?:` would send the channel handled
     * '@0' down that fallback too.
     *
     * That reasoning binds the handle and nothing else, which is what
     * `display_name` is for: it carries snippet.title, so an unhandled channel
     * is shown by its name instead of as UCxxxxxxxxxxxxxxxxxxxxxx everywhere
     * the product prints an account.
     *
     * Only items[0] is read. A Google account with no YouTube channel returns
     * an empty items array, which is a connect that cannot work and is refused
     * here with a sentence that says why.
     */
    public function getUserProfile(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->get('https://www.googleapis.com/youtube/v3/channels', [
                'part' => 'snippet',
                'mine' => 'true',
            ])->throw()->json();

        $channel = $response['items'][0] ?? throw new OAuthConnectRefusedException('This Google account has no YouTube channel. Create one on YouTube, then connect it here.');

        $handle = ltrim((string) ($channel['snippet']['customUrl'] ?? ''), '@');
        $username = $handle === '' ? $channel['id'] : $handle;
        $title = trim((string) ($channel['snippet']['title'] ?? ''));

        return [
            'id' => $channel['id'],
            'username' => $username,
            'display_name' => $title === '' ? $username : $title,
            'avatar_url' => $channel['snippet']['thumbnails']['default']['url'] ?? null,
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
            message: 'YouTube token refresh failed: '.($errorCode ?? 'http_'.($status ?? 'unknown')),
            requiresReconnect: $requiresReconnect,
            errorCode: $errorCode,
            responseBody: $rawBody,
            previous: $e,
        );
    }
}
