<?php

namespace App\Services;

use App\Enums\Plan;
use App\Models\Account;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Support\Collection;

class AccountQuota
{
    /**
     * Every account row counts, including soft-disconnected ones — a
     * disconnected account still occupies a plan slot by design.
     */
    public function accountsUsed(User $user): int
    {
        return $user->accounts()->count();
    }

    /**
     * Accounts used per owner, counted for a whole page of owners in one query —
     * the backoffice organizations list would otherwise run this per row.
     *
     * The join stands in for the `hasManyThrough` above, including the
     * soft-delete filter that relation adds for its through model, so both
     * readers agree on what a deleted space's accounts cost.
     *
     * @param  array<int, int>  $userIds
     * @return Collection<int, int>
     */
    public function accountsUsedFor(array $userIds): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        return Account::query()
            ->join('spaces', 'spaces.id', '=', 'accounts.space_id')
            ->whereNull('spaces.deleted_at')
            ->whereIn('spaces.user_id', $userIds)
            ->groupBy('spaces.user_id')
            ->selectRaw('spaces.user_id, count(*) as total')
            ->pluck('total', 'user_id')
            ->map(fn ($total) => (int) $total);
    }

    public function currentPlan(User $user): Plan
    {
        /** With billing off, a subscription left from when it was on is no plan. */
        if (! Billing::enabled() || ! $user->onPaidPlan()) {
            return $user->hasLegacyFreePlan() ? Plan::Free : Plan::None;
        }

        return Plan::fromStripePrice($user->subscription('default')?->stripe_price);
    }

    /**
     * Whether the user may use the app as an owner: a paid plan, a gift, or the
     * legacy Free plan. Everyone else is sent to billing by EnsurePlanAccess.
     * On an install that does not bill (see Billing), that is every user.
     */
    public function hasPlanAccess(User $user): bool
    {
        return $user->hasUnlimitedPlan() || $this->currentPlan($user) !== Plan::None;
    }

    /**
     * Whether the user gets past the paywall: a plan of their own, or an active
     * membership in a workspace whose owner has one. Members never pay.
     */
    public function mayUseApp(User $user): bool
    {
        return $this->hasPlanAccess($user) || $this->reachesOwnerWithPlanAccess($user);
    }

    public function reachesOwnerWithPlanAccess(User $user): bool
    {
        $organizationIds = OrganizationMember::query()
            ->where('user_id', $user->id)
            ->whereNull('quota_suspended_at')
            ->select('organization_id');

        return User::query()
            ->whereKeyNot($user->id)
            ->whereIn('id', Organization::query()->whereIn('id', $organizationIds)->select('user_id'))
            ->with('subscriptions')
            ->get()
            ->contains(fn (User $owner): bool => $this->hasPlanAccess($owner));
    }

    /**
     * Client connect links are a paid feature: any subscription or a gift, and
     * everyone on an install that does not bill.
     * The legacy Free plan does not qualify. Judged against the space owner,
     * whose plan the space runs on.
     */
    public function allowsConnectLinks(User $owner): bool
    {
        return $owner->hasUnlimitedPlan() || $owner->onPaidPlan();
    }

    public function maxConnectableAccounts(User $user): ?int
    {
        if ($user->hasUnlimitedPlan()) {
            return null;
        }

        return $this->currentPlan($user)->accountLimit();
    }

    /**
     * Plan slots still free, or null when the plan is unlimited.
     */
    public function remainingConnectableAccounts(User $user): ?int
    {
        $max = $this->maxConnectableAccounts($user);

        return $max === null ? null : max(0, $max - $this->accountsUsed($user));
    }

    public function canConnectAccount(User $user): bool
    {
        $max = $this->maxConnectableAccounts($user);

        return $max === null || $this->accountsUsed($user) < $max;
    }

    public function requiresUpgradeToConnect(User $user): bool
    {
        if ($user->hasUnlimitedPlan()) {
            return false;
        }

        $max = $this->maxConnectableAccounts($user);

        return $max !== null && $this->accountsUsed($user) >= $max;
    }
}
