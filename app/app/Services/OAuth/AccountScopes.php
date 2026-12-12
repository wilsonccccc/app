<?php

namespace App\Services\OAuth;

use App\Enums\AccountCapability;
use App\Enums\ScopeGrant;
use App\Models\Account;

/**
 * What we know about the OAuth scopes behind an account's token, and what that
 * means for the features built on them.
 *
 * The knowledge arrives from two directions and neither alone is enough.
 * Platforms that report their grants (Instagram, Facebook) let us know before
 * anything breaks; platforms that do not (Threads returns only access_token +
 * user_id, with no /me/permissions equivalent) can only teach us by refusing a
 * live call. So `granted` is written at connect and by the backfill command,
 * `denied` is written by drivers the moment a call comes back refused, and
 * everything else is honestly Unknown.
 *
 * Unknown is the state that matters. It covers every account connected before
 * this was built and every Threads account forever, and it must resolve as
 * "let them try" — gating on it would break follow-up comments for exactly the
 * users they already work for.
 */
class AccountScopes
{
    /**
     * The recorded state of one scope for this account.
     */
    public function state(Account $account, string $scope): ScopeGrant
    {
        $stored = $account->scope_state ?? [];

        if (in_array($scope, $this->list($stored, 'denied'), true)) {
            return ScopeGrant::Denied;
        }

        $granted = $stored['granted'] ?? null;

        if (! is_array($granted)) {
            return ScopeGrant::Unknown;
        }

        return in_array($scope, $this->list($stored, 'granted'), true)
            ? ScopeGrant::Granted
            : ScopeGrant::Denied;
    }

    /**
     * Whether a capability is known to be unusable on this account.
     *
     * False for Unknown by design — see the class docblock.
     */
    public function lacks(Account $account, AccountCapability $capability): bool
    {
        foreach ($this->scopesFor($account->social, $capability) as $scope) {
            if ($this->state($account, $scope)->blocksUse()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every capability this account is known to have lost that is worth naming
     * in a reconnect prompt.
     *
     * This used to take the viewer, because the inbox was once closed to
     * customers and naming it to one pointed at a page they could not open. Every
     * nameable capability is now reachable by anyone who can see the account,
     * so the answer no longer depends on who is asking.
     *
     * @return list<AccountCapability>
     */
    public function unavailableCapabilities(Account $account): array
    {
        return array_values(array_filter(
            AccountCapability::cases(),
            fn (AccountCapability $capability): bool => $capability->isNameable()
                && $this->lacks($account, $capability),
        ));
    }

    /**
     * Store the affirmative list a platform reported at connect or backfill.
     *
     * A null list means the check could not run (Threads always, Facebook when
     * /me/permissions fails). That must leave the account Unknown rather than
     * writing an empty granted list, which would read as "everything denied"
     * and flag a healthy connection.
     *
     * @param  list<string>|null  $granted
     * @param  list<string>  $denied  Scopes withheld for this specific account —
     *                                Facebook's per-page granular grants, where
     *                                the user shared a Page but held a
     *                                permission back on it.
     */
    public function recordGranted(Account $account, ?array $granted, array $denied = []): void
    {
        if ($granted === null && $denied === []) {
            return;
        }

        $state = array_filter([
            'granted' => $granted === null ? null : array_values(array_unique($granted)),
            'denied' => array_values(array_unique($denied)),
            'checked_at' => now()->toIso8601String(),
        ], fn ($value): bool => $value !== null);

        $account->forceFill(['scope_state' => $state])->save();
    }

    /**
     * Record that a live call was refused for want of this scope.
     *
     * Additive: it never touches `granted`, because a platform saying it
     * granted a scope and then refusing the call is a real state — the grant
     * was revoked out of band — and the refusal is the more recent truth.
     */
    public function recordDenied(Account $account, string $scope): void
    {
        $stored = $account->scope_state ?? [];
        $denied = $this->list($stored, 'denied');

        if (in_array($scope, $denied, true)) {
            return;
        }

        $denied[] = $scope;

        $account->forceFill([
            'scope_state' => array_merge($stored, [
                'denied' => $denied,
                'checked_at' => now()->toIso8601String(),
            ]),
        ])->save();
    }

    /**
     * Record the denial covering a capability, when the driver knows which
     * capability failed but shouldn't have to name the platform's scope.
     */
    public function recordCapabilityDenied(Account $account, AccountCapability $capability): void
    {
        foreach ($this->scopesFor($account->social, $capability) as $scope) {
            $this->recordDenied($account, $scope);
        }
    }

    /**
     * Drop everything we knew. Called when an account reconnects: the token
     * that earned those refusals no longer exists, and the fresh connect
     * writes its own `granted` moments later.
     */
    public function reset(Account $account): void
    {
        if ($account->scope_state === null) {
            return;
        }

        $account->forceFill(['scope_state' => null])->save();
    }

    /**
     * The scopes one capability needs on one platform.
     *
     * @return list<string>
     */
    public function scopesFor(string $social, AccountCapability $capability): array
    {
        $scopes = config("oauth.capability_scopes.{$social}.{$capability->value}", []);

        return is_array($scopes) ? array_values(array_filter($scopes, is_string(...))) : [];
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return list<string>
     */
    private function list(array $stored, string $key): array
    {
        $values = $stored[$key] ?? [];

        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }
}
