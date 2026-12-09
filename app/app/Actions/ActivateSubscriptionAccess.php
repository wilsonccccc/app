<?php

namespace App\Actions;

use App\Models\User;
use App\Services\AccountParker;
use App\Services\FreeTrial;
use App\Services\TeamMembershipManager;
use Illuminate\Support\Facades\DB;

class ActivateSubscriptionAccess
{
    public function __construct(
        private EnsurePersonalSpace $personalSpace,
        private AccountParker $accounts,
        private TeamMembershipManager $memberships,
        private FreeTrial $trial,
    ) {}

    /** Both checkout returns and webhooks must grant the same paid access. */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $owner->onPaidPlan()) {
                return;
            }

            $owner->forfeitLegacyFreePlan();
            $this->personalSpace->handle($owner);
            $this->accounts->unpark($owner);
            $this->memberships->activate($owner);
        });

        /**
         * After the transaction, since it calls Stripe: a paid subscription
         * that replaced a trial (an upgrade through checkout) retires it.
         */
        $this->trial->retireReplacedTrials(User::query()->findOrFail($user->id));
    }
}
