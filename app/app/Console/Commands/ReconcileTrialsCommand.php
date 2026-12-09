<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookHandled;
use Stripe\Exception\ApiErrorException;
use Stripe\Subscription as StripeSubscription;

/**
 * Catches trials whose end Stripe already acted on but whose webhook never
 * arrived.
 *
 * Every free trial ends by webhook: converted (`customer.subscription.updated`
 * to active) or cancelled (`customer.subscription.deleted`). A local row still
 * `trialing` well past its trial end missed that delivery, and Cashier keeps
 * counting a trialing row as active whatever its dates say, so without this it
 * would stay on Pro for good. Stripe retries deliveries for days; this is the
 * backstop for the ones that still never land.
 *
 * The fix replays the missed event: the row is brought in line the way
 * Cashier's own handler would have, then WebhookHandled is dispatched with
 * Stripe's current object, so parking, team suspension and the trial emails
 * run through the one listener that handles the real deliveries.
 */
class ReconcileTrialsCommand extends Command
{
    protected $signature = 'trials:reconcile';

    protected $description = 'Replay the Stripe outcome of trials whose end webhook never arrived';

    /** Stripe statuses that mean the subscription is over. */
    private const ENDED = [StripeSubscription::STATUS_CANCELED, StripeSubscription::STATUS_INCOMPLETE_EXPIRED];

    public function handle(): int
    {
        $fixed = 0;

        Cashier::$subscriptionModel::query()
            ->where('stripe_status', StripeSubscription::STATUS_TRIALING)
            ->where('trial_ends_at', '<', now()->subHours(6))
            ->chunkById(100, function ($subscriptions) use (&$fixed): void {
                foreach ($subscriptions as $subscription) {
                    try {
                        $stripe = $subscription->asStripeSubscription();
                    } catch (ApiErrorException $e) {
                        report($e);

                        continue;
                    }

                    /** Still trialing: the end moved (extended in the dashboard, say). Take the new date. */
                    if ($stripe->status === StripeSubscription::STATUS_TRIALING) {
                        $subscription->forceFill([
                            'trial_ends_at' => $stripe->trial_end ? Carbon::createFromTimestamp($stripe->trial_end) : null,
                        ])->save();

                        continue;
                    }

                    if (in_array($stripe->status, self::ENDED, true)) {
                        $subscription->skipTrial()->markAsCanceled();
                        $type = 'customer.subscription.deleted';
                    } else {
                        $subscription->forceFill([
                            'stripe_status' => $stripe->status,
                            'trial_ends_at' => $stripe->trial_end ? Carbon::createFromTimestamp($stripe->trial_end) : null,
                        ])->save();
                        $type = 'customer.subscription.updated';
                    }

                    event(new WebhookHandled(['type' => $type, 'data' => ['object' => $stripe->toArray()]]));
                    $fixed++;
                }
            });

        $this->info("Reconciled {$fixed} trial(s).");

        return self::SUCCESS;
    }
}
