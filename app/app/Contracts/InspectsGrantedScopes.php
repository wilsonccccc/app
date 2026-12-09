<?php

namespace App\Contracts;

use App\Models\Account;

/**
 * An OAuth driver that can be asked, after the fact, what an existing token is
 * allowed to do.
 *
 * Optional on purpose: Threads implements nothing here because it cannot. Its
 * token exchange returns only access_token + user_id and it exposes no
 * permissions endpoint, so the only way to learn anything is to watch a call
 * fail — which DetectsScopeDenial handles instead.
 */
interface InspectsGrantedScopes
{
    /**
     * What this account's stored token can and cannot do.
     *
     * `granted` must be either a **complete** list or null. A partial list is
     * worse than none: AccountScopes reads a non-null list as exhaustive, so
     * every scope missing from it resolves to Denied. A driver that can only
     * answer about one scope reports that one under `denied` when it is
     * refused, and reports nothing when it is not — leaving the account
     * honestly Unknown.
     *
     * @return array{granted: list<string>|null, denied: list<string>}
     */
    public function inspectScopes(Account $account): array;
}
