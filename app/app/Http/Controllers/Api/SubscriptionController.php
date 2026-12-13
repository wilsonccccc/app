<?php

namespace App\Http\Controllers\Api;

use App\Enums\Plan;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountQuota;
use App\Services\Billing;
use App\Services\FreeTrial;
use App\Services\PlanSwapper;
use App\Services\PostQuota;
use App\Services\SubscriptionCheckout;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Stripe\Exception\CardException;

class SubscriptionController extends Controller
{
    /**
     * Get subscription details.
     *
     * Returns the user's current plan, account usage, plan catalog, billing
     * state and trial status. When `billing_enabled` is false the server has
     * no payment provider set up: plans cannot be bought and the limits are
     * `null`, which means unlimited.
     */
    public function show(Request $request, AccountQuota $quota, PostQuota $postQuota): JsonResponse
    {
        return response()->json($this->payload($request->user(), $quota, $postQuota));
    }

    /**
     * Build the shared subscription payload consumed by API and Inertia.
     *
     * `past_due` reads pastDue() rather than the broader hasIncompletePayment()
     * so the flag means exactly one state — the only one the payment-failed
     * banner describes truthfully. Under keepPastDueSubscriptionsActive() a
     * `past_due` subscription still passes valid(), so the customer really does
     * keep their plan while Stripe retries the card. That flag changes what
     * active() answers, not what pastDue() answers, so this stays readable.
     *
     * Two neighbouring broken-payment states are deliberately not covered:
     *
     * - `incomplete` — an SCA/3DS first charge that never completed. Cashier's
     *   $deactivateIncomplete is still true, so the plan is already gone;
     *   that is a confirm-your-payment flow, which this app does not have,
     *   not dunning. Telling that customer their plan keeps working is a lie.
     * - `unpaid` — only reachable if Stripe's dunning end-action is set to
     *   "mark unpaid" instead of cancel. Decision 9 settled on cancel; if that
     *   dashboard setting ever changes, this flag goes blind and the customer
     *   loses their plan with no banner.
     *
     * @return array<string, mixed>
     */
    public function payload(User $user, AccountQuota $quota, PostQuota $postQuota): array
    {
        /** With billing off, a subscription left from when it was on reports no trial or payment state. */
        $subscription = Billing::enabled() ? $user->subscription() : null;
        $plan = $quota->currentPlan($user);
        $accountsUsed = $quota->accountsUsed($user);

        return [
            /** False when this install has no Stripe key: plans cannot be bought and every limit is lifted. */
            'billing_enabled' => Billing::enabled(),
            'subscribed' => Billing::enabled() && $user->onPaidPlan(),
            'is_gifted' => $user->hasGiftedPlan(),
            'plan' => $plan->value,
            'plans' => Plan::catalog(),
            'on_grace_period' => $subscription?->onGracePeriod() ?? false,
            'ends_at' => $subscription?->ends_at,
            'accounts_used' => $accountsUsed,
            'max_connectable_accounts' => $quota->maxConnectableAccounts($user),
            'posts_used_this_month' => $postQuota->postsUsedThisMonth($user),
            'monthly_post_limit' => $postQuota->monthlyLimit($user),
            'on_trial' => $subscription?->onTrial() ?? false,
            'trial_ends_at' => $subscription?->trial_ends_at,
            /** A trial with a card on file converts by itself when it ends. */
            'has_payment_method' => Billing::enabled() && $user->hasDefaultPaymentMethod(),
            /**
             * @deprecated Kept for API and SDK clients typed against them.
             * Checkout no longer carries a trial, so nobody is eligible there;
             * the free week starts from the paywall and `trial_days` is its
             * length.
             */
            'trial_eligible' => false,
            'trial_days' => FreeTrial::DAYS,
            'past_due' => $subscription?->pastDue() ?? false,
        ];
    }

    #[ExcludeRouteFromDocs]
    public function checkout(Request $request, SubscriptionCheckout $checkouts): JsonResponse
    {
        $validated = $request->validate([
            'plan' => ['required', Rule::in(['pro', 'business', 'scale'])],
        ]);

        /**
         * Stripe substitutes {CHECKOUT_SESSION_ID} itself, so the placeholder is
         * concatenated after route() rather than handed to it — anything that
         * percent-encodes the braces leaves it in the URL verbatim.
         */
        $checkout = $checkouts->start($request->user(), Plan::from($validated['plan']), [
            'success_url' => route('subscription.complete').'?checkout=success&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('settings.subscription').'?checkout=cancel',
        ]);

        return response()->json([
            'checkout_url' => $checkout->url,
        ]);
    }

    #[ExcludeRouteFromDocs]
    public function swap(Request $request, PlanSwapper $swapper, AccountQuota $quota, PostQuota $postQuota): JsonResponse
    {
        $validated = $request->validate([
            'plan' => ['required', Rule::in(['pro', 'business', 'scale'])],
        ]);

        try {
            $swapper->swap($request->user(), Plan::from($validated['plan']));
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        } catch (CardException) {
            abort(422, 'Payment could not be completed. Update your payment method in the billing portal and try again.');
        }

        return response()->json($this->payload($request->user()->fresh(), $quota, $postQuota));
    }

    #[ExcludeRouteFromDocs]
    public function portal(Request $request): JsonResponse
    {
        $url = $request->user()->billingPortalUrl(url('/posts'));

        return response()->json([
            'portal_url' => $url,
        ]);
    }

    #[ExcludeRouteFromDocs]
    public function cancel(Request $request): JsonResponse
    {
        $subscription = $request->user()->subscription();

        if (! $subscription || $subscription->canceled()) {
            abort(400, 'No active subscription to cancel.');
        }

        $subscription->cancel();

        return response()->json([
            'message' => 'Subscription cancelled.',
            'ends_at' => $subscription->ends_at,
        ]);
    }

    #[ExcludeRouteFromDocs]
    public function resume(Request $request): JsonResponse
    {
        $subscription = $request->user()->subscription();

        if (! $subscription || ! $subscription->onGracePeriod()) {
            abort(400, 'No subscription to resume.');
        }

        $subscription->resume();

        return response()->json([
            'message' => 'Subscription resumed.',
        ]);
    }
}
