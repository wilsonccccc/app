<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TeamMembershipManager;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GiftPlanCommand extends Command
{
    protected $signature = 'plan:gift {email : The user email address} {--revoke : Revoke the gifted plan}';

    protected $description = 'Gift unlimited plan access to a user, or revoke it';

    public function __construct(private TeamMembershipManager $teamMemberships)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $user = User::where('email', Str::lower((string) $this->argument('email')))->first();

        if (! $user) {
            $this->error("User with email [{$this->argument('email')}] not found.");

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $user->forceFill(['is_gifted' => false])->save();
            $this->teamMemberships->suspend($user);
            $this->info("Gifted plan revoked for {$user->email}.");

            return self::SUCCESS;
        }

        $user->forceFill(['is_gifted' => true])->save();
        $this->teamMemberships->activate($user);
        $this->info("Gifted unlimited plan access to {$user->email}.");

        return self::SUCCESS;
    }
}
