<?php

namespace App\Policies;

use App\Enums\SpacePermission;
use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function view(User $user, Organization $organization): bool
    {
        return $organization->isAccessibleBy($user);
    }

    public function viewMembers(User $user, Organization $organization): bool
    {
        return $this->manageTeam($user, $organization);
    }

    public function update(User $user, Organization $organization): bool
    {
        return $organization->isOwnedBy($user);
    }

    public function manageTeam(User $user, Organization $organization): bool
    {
        return $organization->hasPermission($user, SpacePermission::ManageTeam);
    }

    public function leave(User $user, Organization $organization): bool
    {
        return ! $organization->isOwnedBy($user) && $organization->isMemberedBy($user);
    }
}
