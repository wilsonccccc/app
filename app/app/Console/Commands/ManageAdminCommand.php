<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class ManageAdminCommand extends Command
{
    protected $signature = 'app:admin {user : The ID of an existing user} {--revoke : Revoke administrator access}';

    protected $description = 'Grant or revoke administrator and app-owner access for an existing user';

    public function handle(): int
    {
        $id = filter_var($this->argument('user'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($id === false) {
            $this->error('User ID must be a positive integer.');

            return self::FAILURE;
        }

        $user = User::find($id);

        if ($user === null) {
            $this->error("User with ID [{$id}] not found.");

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');
        $user->forceFill(['is_admin' => $grant])->save();

        $action = $grant ? 'granted' : 'revoked';
        $this->info("Administrator access {$action} for user [{$user->id}] ({$user->email}).");

        return self::SUCCESS;
    }
}
