<?php

namespace App\Policies;

use App\Enums\SpacePermission;
use App\Models\Account;
use App\Models\User;

class AccountPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Account $account): bool
    {
        return $account->space->isAccessibleBy($user);
    }

    public function update(User $user, Account $account): bool
    {
        return $account->space->hasPermission($user, SpacePermission::ManageAccounts);
    }

    public function delete(User $user, Account $account): bool
    {
        return $account->space->hasPermission($user, SpacePermission::ManageAccounts);
    }
}
