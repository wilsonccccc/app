<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;

class TeamMemberQuota
{
    public function __construct(private AccountQuota $accountQuota) {}

    /** The total active team size, including the owner; null means unlimited. */
    public function memberLimit(User $owner): ?int
    {
        if ($owner->hasUnlimitedPlan()) {
            return null;
        }

        return $this->accountQuota->currentPlan($owner)->teamMemberLimit();
    }

    public function hasPaidAccess(User $owner): bool
    {
        return $this->memberLimit($owner) === null;
    }

    /**
     * Invitations always follow the organization's owner, never the manager
     * currently pressing the button or the person holding the invitation.
     */
    public function canInviteMembers(Organization $organization): bool
    {
        return $organization->user !== null && $this->hasPaidAccess($organization->user);
    }

    /** Keep the owner entitlement stable until the invitation write commits. */
    public function canInviteMembersForUpdate(Organization $organization): bool
    {
        return $this->ownerHasPaidAccessForUpdate($organization);
    }

    /**
     * Perform the final entitlement check while holding the same owner-row lock
     * used by membership activation and suspension.
     *
     * The caller must already be inside the transaction that will create the
     * membership so the lock remains held until that insert commits.
     */
    public function canAcceptInvitationForUpdate(Organization $organization): bool
    {
        return $this->ownerHasPaidAccessForUpdate($organization);
    }

    private function ownerHasPaidAccessForUpdate(Organization $organization): bool
    {
        $owner = User::query()
            ->whereKey($organization->user_id)
            ->lockForUpdate()
            ->first();

        return $owner !== null && $this->hasPaidAccess($owner);
    }
}
