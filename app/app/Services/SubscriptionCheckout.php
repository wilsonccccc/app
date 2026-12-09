<?php

namespace App\Services;

use App\Enums\Plan;
use App\Models\User;
use Laravel\Cashier\Checkout;

/**
 * Opens a Stripe Checkout Session for a new subscription.
 *
 * Shared by the hosted redirect on the billing page and the paywall, which
 * embeds the same session with `ui_mode: custom`. Only where the browser goes
 * differs between the two, so the caller supplies those options and everything
 * that decides whether this user may buy this plan, and on what terms, lives
 * here once.
 */
class SubscriptionCheckout
{
    public function __construct(private AccountQuota $quota) {}

    /**
     * @param  array<string, mixed>  $sessionOptions  Return/redirect options for the session.
     */
    public function start(User $user, Plan $plan, array $sessionOptions): Checkout
    {
        $priceId = $plan->priceId();

        if (! $priceId) {
            abort(422, "Stripe price for {$plan->label()} is not configured.");
        }

        /** A gifted plan is already uncapped, so there is nothing here to buy. Matches PlanSwapper. */
        if ($user->hasGiftedPlan()) {
            abort(422, 'Gifted users do not need a paid plan.');
        }

        /**
         * SubscriptionBuilder::checkout() checks nothing and, unlike create(),
         * writes no local row — so a second POST to this route buys a second
         * live Stripe subscription on the same customer, and subscription()
         * then answers with whichever row happens to be newest. The UI hides
         * the button, but this route is public API. valid() covers the grace
         * period too, which is deliberate: a cancelled-but-not-yet-ended
         * customer belongs on Resume, not at a fresh checkout.
         */
        $current = $user->subscription('default');

        /**
         * A trialist is the exception: upgrading from the trial is exactly
         * this checkout. The paid subscription starts beside the trial and
         * FreeTrial::retireReplacedTrials() cancels the trial once it is live,
         * so an abandoned checkout leaves the trial running.
         */
        if ($current?->valid() && ! $current->onTrial()) {
            abort(422, 'You already have a subscription. Switch plans or resume from the billing page.');
        }

        /**
         * Last of the three, because it is the only guard about the *target*
         * plan rather than about the customer. Above it, a gifted user (who is
         * uncapped) or an existing subscriber on a larger plan would be told to
         * disconnect accounts they are entitled to keep — advice that is both
         * wrong and destructive if followed, when the real answer is "you do
         * not need this" or "switch plans".
         */
        $used = $this->quota->accountsUsed($user);

        if ($used > $plan->accountLimit()) {
            $excess = $used - $plan->accountLimit();
            $accounts = $excess === 1 ? 'account' : 'accounts';
            abort(422, "Disconnect {$excess} {$accounts} before subscribing to {$plan->label()}.");
        }

        /**
         * No trial is ever attached: the free week is its own subscription,
         * started from the in-app offer (FreeTrial), so whoever reaches
         * checkout pays from today, a trialist upgrading included.
         */
        return $user->newSubscription('default', $priceId)->checkout($sessionOptions);
    }
}
