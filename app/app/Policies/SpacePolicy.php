<?php

namespace App\Policies;

use App\Enums\SpacePermission;
use App\Models\Space;
use App\Models\User;

class SpacePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Space $space): bool
    {
        return $space->isAccessibleBy($user);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Space $space): bool
    {
        return $space->canManageSettingsBy($user);
    }

    public function delete(User $user, Space $space): bool
    {
        return $space->isAccessibleBy($user)
            && $space->isOwnedBy($user)
            && $user->spaces()->count() > 1;
    }

    public function createPosts(User $user, Space $space): bool
    {
        return $space->hasPermission($user, SpacePermission::CreatePosts);
    }

    public function editPosts(User $user, Space $space): bool
    {
        return $space->hasPermission($user, SpacePermission::EditPosts);
    }

    public function manageAccounts(User $user, Space $space): bool
    {
        return $space->hasPermission($user, SpacePermission::ManageAccounts);
    }

    public function manageSettings(User $user, Space $space): bool
    {
        return $space->canManageSettingsBy($user);
    }

    public function publishPosts(User $user, Space $space): bool
    {
        return $space->hasPermission($user, SpacePermission::PublishPosts);
    }

    public function approvePosts(User $user, Space $space): bool
    {
        return $space->hasPermission($user, SpacePermission::ApprovePosts);
    }

    public function deletePosts(User $user, Space $space): bool
    {
        return $space->hasPermission($user, SpacePermission::DeletePosts);
    }
}
