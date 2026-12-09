<?php

namespace App\Services;

use Laravel\Cashier\Cashier;

/**
 * Why a subscription that just ended ended: did the customer stop paying?
 *
 * Two roads lead to a non-payment cancellation and both must answer yes:
 *
 * - Stripe's dunning gives up after its last Smart Retry and cancels on its
 *   own. Stripe stamps `cancellation_details.reason = payment_failed`.
 * - Someone cancels a past-due subscription by hand in the dashboard, rather
 *   than wait out the retries. Stripe records that as
 *   `cancellation_requested`, exactly as it would a customer leaving
 *   voluntarily, so the reason alone cannot tell the two apart. What does is
 *   the money: the subscription's latest invoice is still unpaid.
 *
 * A customer who cancelled and then ran out their paid-up grace period ends
 * with a paid latest invoice, and answers no.
 */
class SubscriptionLapse
{
    /** Stripe's own reasons that already mean the money never arrived. */
    private const NON_PAYMENT_REASONS = ['payment_failed', 'payment_disputed'];

    /** Invoice states that mean it was never paid: still collecting, or written off. */
    private const UNPAID_INVOICE_STATUSES = ['open', 'uncollectible'];

    /**
     * @param  array<string, mixed>  $subscription  the `data.object` of a customer.subscription.deleted event
     */
    public function endedForNonPayment(array $subscription): bool
    {
        $reason = $subscription['cancellation_details']['reason'] ?? null;

        if (in_array($reason, self::NON_PAYMENT_REASONS, true)) {
            return true;
        }

        $invoice = $subscription['latest_invoice'] ?? null;

        if ($invoice === null) {
            return false;
        }

        /**
         * Webhook payloads carry the invoice as an id; it is only an object
         * when something expanded it. The lookup throwing is fine: the
         * listener runs inline, so it fails the delivery and Stripe retries,
         * and everything that ran before this point is idempotent.
         */
        $status = is_array($invoice)
            ? ($invoice['status'] ?? null)
            : $this->invoiceStatus($invoice);

        return in_array($status, self::UNPAID_INVOICE_STATUSES, true);
    }

    protected function invoiceStatus(string $invoiceId): ?string
    {
        return Cashier::stripe()->invoices->retrieve($invoiceId)->status;
    }
}
