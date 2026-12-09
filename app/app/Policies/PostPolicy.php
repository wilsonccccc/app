<?php

namespace App\Policies;

use App\Enums\SpacePermission;
use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, Post $post): bool
    {
        $space = $post->account?->space;

        return $space !== null && $space->isAccessibleBy($user);
    }

    public function update(User $user, Post $post): bool
    {
        return $this->hasPostPermission($user, $post, SpacePermission::EditPosts);
    }

    public function delete(User $user, Post $post): bool
    {
        return $this->hasPostPermission($user, $post, SpacePermission::DeletePosts);
    }

    public function publish(User $user, Post $post): bool
    {
        return $this->hasPostPermission($user, $post, SpacePermission::PublishPosts);
    }

    public function submitForApproval(User $user, Post $post): bool
    {
        return $this->hasPostPermission($user, $post, SpacePermission::CreatePosts);
    }

    public function approve(User $user, Post $post): bool
    {
        return $this->hasPostPermission($user, $post, SpacePermission::ApprovePosts);
    }

    private function hasPostPermission(User $user, Post $post, SpacePermission $permission): bool
    {
        $space = $post->account?->space;

        return $space !== null && $space->hasPermission($user, $permission);
    }
}
