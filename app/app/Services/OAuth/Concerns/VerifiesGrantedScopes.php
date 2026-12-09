<?php

namespace App\Services\OAuth\Concerns;

use App\Exceptions\OAuthScopeDeniedException;

trait VerifiesGrantedScopes
{
    /**
     * Reject a connection whose token is missing scopes we asked for.
     *
     * Consent screens (TikTok, Meta) let users deselect individual scopes and
     * remember the choice, and the resulting token only fails much later —
     * user/info 401s, publish errors, empty analytics — with nothing pointing
     * at the cause. An empty granted list means the platform gave us no
     * signal, never that everything was declined.
     *
     * Only the configured scopes are required: scopes appended at authorize
     * time for the app owner (pending App Review) must never block a connect.
     *
     * Returns the normalized granted list so the caller can persist it — a
     * scope withheld today is a capability missing months from now, and
     * `AccountScopes` is what turns that into an explanation instead of a
     * silent failure. Null means the platform gave us nothing to record.
     *
     * @param  string|array<int, string>|null  $granted
     * @return list<string>|null
     */
    protected function ensureScopesGranted(string $social, string|array|null $granted): ?array
    {
        $grantedScopes = $this->normalizeScopes($granted);

        if ($grantedScopes === []) {
            return null;
        }

        $missing = array_values(array_diff(
            $this->normalizeScopes(config("services.{$social}.scopes")),
            $grantedScopes,
        ));

        if ($missing !== []) {
            throw new OAuthScopeDeniedException($missing);
        }

        return $grantedScopes;
    }

    /**
     * Scope lists arrive comma-separated (TikTok, Meta, Pinterest) or
     * space-separated (X, LinkedIn), and sometimes already as an array.
     *
     * @param  string|array<int, string>|null  $scopes
     * @return list<string>
     */
    protected function normalizeScopes(string|array|null $scopes): array
    {
        $values = is_array($scopes)
            ? $scopes
            : preg_split('/[\s,]+/', (string) $scopes, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter(
            array_map(trim(...), $values ?: []),
            fn (string $scope): bool => $scope !== '',
        )));
    }
}
