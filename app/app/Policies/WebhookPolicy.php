<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Webhook;

class WebhookPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Webhook $webhook): bool
    {
        return $webhook->space->canManageSettingsBy($user);
    }

    public function update(User $user, Webhook $webhook): bool
    {
        return $webhook->space->canManageSettingsBy($user);
    }

    public function delete(User $user, Webhook $webhook): bool
    {
        return $webhook->space->canManageSettingsBy($user);
    }
}
