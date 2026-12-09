<?php

namespace App\Services;

use App\Models\Account;
use App\Models\User;

/**
 * Brings a lapsed owner's connected accounts back inside their plan's cap, and
 * hands them back when the plan returns.
 *
 * AccountQuota gates connecting a *new* account and nothing else, so a plan
 * that lapses leaves every account it was paying for switched on forever.
 * Parking is the enforcement: `is_active = false` already removes an account
 * from the composer picker and the bio page, and it costs nothing to undo —
 * no disconnection, no token revocation, no data lost. Posts, analytics and
 * the stored session all survive a park untouched.
 *
 * Parking deliberately does NOT change what the account costs. AccountQuota
 * counts every row an owner has, parked and disconnected included, because a
 * slot is occupied by the connection rather than by its use — and a parked
 * account that freed its own slot would let the owner connect a replacement,
 * which is the cap meaning nothing.
 */
class AccountParker
{
    public function __construct(private AccountQuota $quota) {}

    /**
     * Switch off everything the owner's plan no longer covers, keeping the
     * oldest accounts, and report how many were parked.
     *
     * Oldest-first is the whole promise: the accounts held longest are the ones
     * the workspace is actually built on, and a burst connected late — during a
     * trial, say — is the speculative part. It also makes the choice
     * predictable, which matters for something that happens while nobody is
     * watching. Enforcement runs off the subscription lifecycle rather than off
     * a prompt at next sign-in precisely so it cannot be dodged by never
     * signing in again.
     *
     * Ownership is read through User::accounts(), the same path
     * AccountQuota::accountsUsed() counts through, so the count that decides
     * how many are too many and the set this parks can never disagree.
     */
    public function park(User $owner): int
    {
        $max = $this->quota->maxConnectableAccounts($owner);

        // Gifted owners are uncapped, so there is no excess to define.
        if ($max === null) {
            return 0;
        }

        /**
         * Only currently-active rows are candidates, which is what makes this
         * idempotent: a second run sees just the N that were kept and finds
         * nothing beyond the cap. Disconnected accounts are not sorted to the
         * front to be sacrificed first — they still hold a slot, so parking one
         * frees nothing, and the oldest-first rule stays the only rule.
         */
        $excess = $owner->accounts()
            ->where('accounts.is_active', true)
            ->orderBy('accounts.created_at')
            ->orderBy('accounts.id')
            ->pluck('accounts.id')
            ->slice($max)
            ->all();

        if ($excess === []) {
            return 0;
        }

        return Account::query()->whereIn('id', $excess)->update([
            'is_active' => false,
            'quota_parked_at' => now(),
        ]);
    }

    /**
     * Give back as many system-parked accounts as the owner's plan now has room
     * for, oldest first, and report how many were restored.
     *
     * Only rows carrying the stamp are touched. An account the owner switched
     * off themselves in the roster is `is_active = false` with no
     * `quota_parked_at`, and resubscribing must not quietly switch it back on —
     * telling those two states apart is the entire reason the column exists.
     *
     * Restoring oldest-first mirrors park(), so a lapse and a resubscribe with
     * an unchanged plan hand back exactly the accounts they took.
     */
    public function unpark(User $owner): int
    {
        $parked = $owner->accounts()
            ->where('accounts.is_active', false)
            ->whereNotNull('accounts.quota_parked_at')
            ->orderBy('accounts.created_at')
            ->orderBy('accounts.id')
            ->pluck('accounts.id');

        if ($parked->isEmpty()) {
            return 0;
        }

        $max = $this->quota->maxConnectableAccounts($owner);

        /**
         * A null cap (gifted) restores everything that was parked. Otherwise
         * the room is what the cap has left over the accounts already switched
         * on — the owner's own choices included, since those occupy the plan
         * just as much. Resubscribing to a smaller plan than the one that
         * lapsed therefore hands back only part of what it took.
         */
        if ($max !== null) {
            $active = $owner->accounts()->where('accounts.is_active', true)->count();

            $parked = $parked->take(max(0, $max - $active));
        }

        if ($parked->isEmpty()) {
            return 0;
        }

        return Account::query()->whereIn('id', $parked->all())->update([
            'is_active' => true,
            'quota_parked_at' => null,
        ]);
    }
}
