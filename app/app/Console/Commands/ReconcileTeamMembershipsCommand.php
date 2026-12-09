<?php

namespace App\Console\Commands;

use App\Services\TeamMembershipManager;
use Illuminate\Console\Command;

class ReconcileTeamMembershipsCommand extends Command
{
    protected $signature = 'team-memberships:reconcile';

    protected $description = 'Reconcile team access with each organization owner entitlement';

    public function __construct(private TeamMembershipManager $teamMemberships)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $updated = $this->teamMemberships->reconcileAll();

        $this->info("Reconciled {$updated} team membership(s).");

        return self::SUCCESS;
    }
}
