<?php

namespace App\Services;

/**
 * Whether this install charges for plans at all.
 *
 * Billing runs on Stripe, so an install without a Stripe secret key cannot
 * charge anyone. Rather than leave such an install stuck behind a paywall
 * nobody can pay, billing is switched off as a whole: every user is treated as
 * uncapped (User::hasUnlimitedPlan()), the billing routes answer 404
 * (EnsureBillingEnabled) and the billing screens are hidden.
 */
class Billing
{
    public static function enabled(): bool
    {
        return filled(config('cashier.secret'));
    }
}
