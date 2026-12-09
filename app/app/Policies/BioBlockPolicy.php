<?php

namespace App\Policies;

use App\Enums\SpacePermission;
use App\Models\BioBlock;
use App\Models\User;

class BioBlockPolicy
{
    public function update(User $user, BioBlock $block): bool
    {
        return $block->bioPage->space->hasPermission($user, SpacePermission::EditPosts);
    }

    public function delete(User $user, BioBlock $block): bool
    {
        return $block->bioPage->space->hasPermission($user, SpacePermission::EditPosts);
    }
}
