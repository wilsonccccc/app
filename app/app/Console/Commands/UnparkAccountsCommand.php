<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountParker;
use Illuminate\Console\Command;

/**
 * Switches back on the accounts a plan lapse paused, wherever the owner's
 * limit now has room for them.
 *
 * A lapsed owner normally gets them back by subscribing again, which arrives
 * through Stripe. On an install whose billing was switched off (see Billing)
 * that road is closed while every limit is lifted, so the operator runs this
 * once instead. It is not scheduled on purpose: nothing pauses the accounts
 * again when billing comes back, so a Stripe key that goes missing for an
 * hour must not hand them out. Where billing is on it changes nothing a
 * subscription would not: AccountParker::unpark() only restores what the
 * owner's plan covers.
 */
class UnparkAccountsCommand extends Command
{
    protected $signature = 'accounts:unpark';

    protected $description = 'Switch plan-paused accounts back on where the owner has room for them';

    public function handle(AccountParker $parker): int
    {
        $restored = 0;

        User::query()
            ->whereHas('accounts', fn ($accounts) => $accounts->whereNotNull('accounts.quota_parked_at'))
            ->chunkById(100, function ($owners) use ($parker, &$restored): void {
                foreach ($owners as $owner) {
                    $restored += $parker->unpark($owner);
                }
            });

        $this->info("Switched {$restored} account(s) back on.");

        return self::SUCCESS;
    }
}
