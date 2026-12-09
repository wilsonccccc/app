<?php

namespace App\Services;

use App\Enums\Plan;
use App\Models\User;
use InvalidArgumentException;

class PlanSwapper
{
    public function __construct(private AccountQuota $quota) {}

    public function swap(User $user, Plan $target): void
    {
        if (! $target->isPaid()) {
            throw new InvalidArgumentException("The {$target->label()} plan cannot be chosen.");
        }

        if ($user->hasGiftedPlan()) {
            throw new InvalidArgumentException('Gifted users do not need a paid plan.');
        }

        $subscription = $user->subscription('default');

        if (! $subscription || ! $subscription->valid()) {
            throw new InvalidArgumentException('No active subscription. Subscribe first via checkout.');
        }

        if ($subscription->onGracePeriod()) {
            throw new InvalidArgumentException('Resume your subscription before switching plans.');
        }

        $used = $this->quota->accountsUsed($user);

        if ($used > $target->accountLimit()) {
            $excess = $used - $target->accountLimit();
            $accounts = $excess === 1 ? 'account' : 'accounts';
            throw new InvalidArgumentException(
                "Disconnect {$excess} {$accounts} before downgrading to {$target->label()}."
            );
        }

        $priceId = $target->priceId();

        if (! $priceId) {
            throw new InvalidArgumentException("Stripe price for {$target->label()} is not configured.");
        }

        if ($subscription->stripe_price === $priceId) {
            return;
        }

        /**
         * Leaving Pro ends the trial and charges on the spot, which a free
         * trial started without a card cannot pay. Said plainly here rather
         * than left to come back from Stripe as a payment error.
         */
        if ($subscription->onTrial() && ! $target->offersTrial() && ! $user->hasDefaultPaymentMethod()) {
            throw new InvalidArgumentException("Add a payment method in the billing portal before switching to {$target->label()}.");
        }

        if ($subscription->onTrial() && ! $target->offersTrial()) {
            $subscription->skipTrial()->errorIfPaymentFails();
        }

        $subscription->swap($priceId);
    }
}
