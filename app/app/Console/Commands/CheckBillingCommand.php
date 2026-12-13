<?php

namespace App\Console\Commands;

use App\Services\Billing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;

/**
 * Says so when billing is off on an install that still has subscriptions
 * Stripe may bill.
 *
 * Billing follows the Stripe key alone (see Billing), so a key lost from a
 * deployment that does bill lifts every limit without a sound. Live
 * subscriptions are the sign that this is what happened, or that the key was
 * removed before they were cancelled; either way the operator should hear it.
 */
class CheckBillingCommand extends Command
{
    protected $signature = 'billing:check';

    protected $description = 'Warn when billing is off while subscriptions are still live';

    public function handle(): int
    {
        if (Billing::enabled()) {
            return self::SUCCESS;
        }

        $live = Cashier::$subscriptionModel::query()
            ->whereNotIn('stripe_status', ['canceled', 'incomplete_expired'])
            ->where(fn ($subscription) => $subscription->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->count();

        if ($live > 0) {
            $message = "Billing is off because STRIPE_SECRET is empty, but {$live} subscription(s) are still live. Every plan limit is lifted. Set the key again, or cancel the subscriptions in Stripe.";

            Log::warning($message);
            $this->components->warn($message);
        }

        return self::SUCCESS;
    }
}
