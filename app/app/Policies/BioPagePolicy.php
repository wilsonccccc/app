<?php

namespace App\Policies;

use App\Enums\SpacePermission;
use App\Models\BioPage;
use App\Models\Space;
use App\Models\User;

class BioPagePolicy
{
    public function view(User $user, BioPage $bioPage): bool
    {
        return $bioPage->space->hasPermission($user, SpacePermission::EditPosts);
    }

    public function create(User $user, Space $space): bool
    {
        return $space->hasPermission($user, SpacePermission::EditPosts);
    }

    public function update(User $user, BioPage $bioPage): bool
    {
        return $bioPage->space->hasPermission($user, SpacePermission::EditPosts);
    }

    public function delete(User $user, BioPage $bioPage): bool
    {
        return $bioPage->space->hasPermission($user, SpacePermission::EditPosts);
    }
}
