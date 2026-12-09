<?php

namespace App\Policies;

use App\Models\Media;
use App\Models\User;

class MediaPolicy
{
    public function view(User $user, Media $media): bool
    {
        if ($media->user_id === $user->id) {
            return true;
        }

        if ($media->space !== null && $media->space->isAccessibleBy($user)) {
            return true;
        }

        $space = $media->post?->account?->space;

        return $space !== null && $space->isAccessibleBy($user);
    }

    public function delete(User $user, Media $media): bool
    {
        if ($media->user_id === $user->id) {
            return true;
        }

        return $media->space !== null && $media->space->canManageContentBy($user);
    }
}
