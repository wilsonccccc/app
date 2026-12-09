<?php

namespace App\Http\Controllers\Web;

use App\Actions\ActivateSubscriptionAccess;
use App\Actions\AdoptSubscriptionPaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;
use Stripe\Subscription as StripeSubscription;
use Throwable;

/**
 * Where Stripe Checkout returns the browser once a subscription is paid for.
 *
 * Billing-page checkouts land back on billing. Paywall checkouts carry
 * `source=paywall` and continue into the app, or to the URL the auth guard
 * stored before signup, such as an OAuth consent screen.
 *
 * It exists because SubscriptionBuilder::checkout() writes nothing locally: the
 * subscriptions row arrives only with the customer.subscription.created
 * webhook, which races this redirect with no ordering guarantee. That gap is a
 * correctness problem rather than a cosmetic one, because
 * Subscription::getSwapOptions() sends trial_end => 'now' whenever the local
 * trial_ends_at is null or stale — so a customer who lands back mid-trial and
 * immediately switches plans would have the trial terminated and their card
 * charged on the spot.
 *
 * Nothing here is authoritative. It writes the same rows Cashier's webhook
 * writes, keyed the same way, so whichever arrives second is a no-op; every
 * failure path simply redirects and leaves the webhook to land.
 */
class CheckoutCompleteController extends Controller
{
    public function __construct(
        private ActivateSubscriptionAccess $access,
        private AdoptSubscriptionPaymentMethod $paymentMethod,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $destination = $request->query('source') === 'paywall'
            ? redirect()->intended(route('posts'))->getTargetUrl()
            : route('settings.subscription').'?checkout=success';

        $user = $request->user();
        $sessionId = $request->query('session_id');

        if (! is_string($sessionId) || $sessionId === '' || ! $user->hasStripeId()) {
            return redirect()->to($destination);
        }

        try {
            $session = Cashier::stripe()->checkout->sessions->retrieve($sessionId, [
                'expand' => ['subscription.items.data.price'],
            ]);
        } catch (ApiErrorException $e) {
            report($e);

            return redirect()->to($destination);
        }

        $subscription = $session->subscription;

        /**
         * The session id travels in a URL the customer can keep, replay or
         * pass on, so it is treated as a claim rather than a credential: a
         * session belonging to another Stripe customer mirrors nothing.
         */
        if (! $subscription instanceof StripeSubscription || $session->customer !== $user->stripe_id) {
            return redirect()->to($destination);
        }

        try {
            $this->sync($user, $subscription);
            $this->access->handle($user);
            $this->paymentMethod->handle($user, $subscription->default_payment_method);
        } catch (Throwable $e) {
            /**
             * Broad on purpose. The card has already been charged by the time
             * the browser gets here, so nothing this action does may turn the
             * return trip into an error page — and the one failure worth
             * expecting is a lost race with the webhook writing the same
             * unique stripe_id, which needs no repair at all.
             */
            report($e);
        }

        return redirect()->to($destination);
    }

    /**
     * Mirror WebhookController::handleCustomerSubscriptionCreated, items and all.
     *
     * The items are not optional extra credit. That handler skips its entire
     * body — the item loop with it — once a row carrying the subscription's
     * stripe_id exists, so a parent written here without items would stay
     * without them forever, and Subscription::currentPeriodEnd() returns null
     * on an empty item set, which cancel() then writes straight into ends_at.
     *
     * The one departure from the vendor handler is ends_at, which it hardcodes
     * to null because it only ever runs on a subscription it has not seen
     * before. This runs on whatever Stripe reports right now, including a
     * subscription already cancelled at period end, so the cancellation is read
     * off the payload the way handleCustomerSubscriptionUpdated reads it.
     */
    private function sync(User $user, StripeSubscription $subscription): void
    {
        $items = $subscription->items->data;
        $firstItem = $items[0] ?? null;

        if (! $firstItem) {
            return;
        }

        $isSinglePrice = count($items) === 1;
        $endsAt = $subscription->cancel_at ?? $subscription->canceled_at;

        $local = $user->subscriptions()->updateOrCreate([
            'stripe_id' => $subscription->id,
        ], [
            'type' => $subscription->metadata->type ?? $subscription->metadata->name ?? 'default',
            'stripe_status' => $subscription->status,
            'stripe_price' => $isSinglePrice ? $firstItem->price->id : null,
            'quantity' => $isSinglePrice ? ($firstItem->quantity ?? null) : null,
            'trial_ends_at' => $subscription->trial_end ? Carbon::createFromTimestamp($subscription->trial_end) : null,
            'ends_at' => $endsAt ? Carbon::createFromTimestamp($endsAt) : null,
        ]);

        /**
         * Latch the once-ever trial here as well as in the WebhookHandled
         * listener, because neither writer is guaranteed to run. Stripe webhook
         * delivery is best-effort and unmonitored on our side — there is no
         * InboundWebhookEvent telemetry for Stripe the way there is for Meta —
         * and a customer whose customer.subscription.created never lands would
         * trial, churn and come back eligible for a second free fortnight, with
         * no support reset to take it away again. hasUsedTrial() makes the two
         * writers idempotent in either order, and forceFill is mandatory:
         * trial_started_at is deliberately absent from $fillable.
         */
        if ($subscription->trial_end && ! $user->hasUsedTrial()) {
            $user->forceFill([
                'trial_started_at' => Carbon::createFromTimestamp($subscription->trial_start ?? $subscription->trial_end),
            ])->save();
        }

        foreach ($items as $item) {
            $local->items()->updateOrCreate([
                'stripe_id' => $item->id,
            ], [
                'stripe_product' => $item->price->product,
                'stripe_price' => $item->price->id,
                'quantity' => $item->quantity ?? null,
            ]);
        }
    }
}
