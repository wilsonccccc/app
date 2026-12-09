<?php

namespace App\Actions;

use App\Models\User;
use Stripe\StripeObject;

/**
 * Make the card a subscription pays with the customer's default too.
 *
 * Stripe Checkout keeps the card it collects on the subscription
 * (`default_payment_method`), not on the customer, while Cashier mirrors only
 * the customer's default into `pm_type`, which is all hasDefaultPaymentMethod()
 * reads. Left alone, every Checkout payer reads as having no card: the trial
 * banner asks them to add one, and PlanSwapper refuses a plan change it would
 * in fact be able to charge.
 *
 * Only ever fills a gap: a customer who already has a default keeps it.
 */
class AdoptSubscriptionPaymentMethod
{
    /**
     * @param  string|array<string, mixed>|StripeObject|null  $paymentMethod  the subscription's `default_payment_method`, expanded or not
     */
    public function handle(User $user, string|array|StripeObject|null $paymentMethod): void
    {
        $id = is_string($paymentMethod) ? $paymentMethod : ($paymentMethod['id'] ?? null);

        if (! is_string($id) || $id === '' || ! $user->hasStripeId() || $user->hasDefaultPaymentMethod()) {
            return;
        }

        $user->updateDefaultPaymentMethod($id);
    }
}
