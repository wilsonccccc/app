<?php

namespace App\Http\Controllers\Web;

use App\Actions\CaptureProductEvent;
use App\Enums\Plan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StartPaywallCheckoutRequest;
use App\Models\User;
use App\Services\AccountQuota;
use App\Services\Billing;
use App\Services\FreeTrial;
use App\Services\SubscriptionCheckout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

/**
 * The way into a plan, which lives in the app as dialogs rather than here.
 *
 * GET /paywall is now only an address, for the links that point at it (the
 * trial emails, the 402 the API returns): it sends the browser into the app,
 * where HandleInertiaRequests decides which dialog shows. A new owner gets the
 * trial offer, which posts to trial() below. That is the only place the trial
 * starts, which is what keeps invited teammates out of it: their membership
 * already gets them past EnsurePlanAccess, so they never qualify. Anyone else
 * without a plan, and a trialist upgrading, gets the plan picker, whose card
 * form opens its Checkout Session through session() below.
 *
 * Payment runs on Stripe Checkout with `ui_mode: custom`: the card form mounts
 * as Elements while the session keeps doing what hosted Checkout did — 3DS,
 * the subscription itself. Stripe then returns the browser to
 * CheckoutCompleteController like the hosted flow does.
 */
class PaywallController extends Controller
{
    public function show(Request $request, AccountQuota $quota, FreeTrial $trial): RedirectResponse
    {
        $user = $request->user();
        /** With billing off there is nothing to upgrade to, whatever subscription is left over. */
        $upgrading = Billing::enabled() && ($user->subscription('default')?->onTrial() ?? false);

        /**
         * First, because with billing off an unconfirmed user already has
         * access and would otherwise be sent on. With billing on it reorders
         * nothing: whoever must confirm for the trial has no access yet.
         */
        if ($trial->mustVerifyEmail($user)) {
            $this->sendVerificationOnce($user);

            return redirect()->route('verification.notice');
        }

        /**
         * intended() so that an account created from an OAuth consent screen
         * goes back to it once it has a plan; the auth guard stored that URL
         * before sending the visitor to sign up.
         */
        if ($quota->mayUseApp($user) && ! $upgrading) {
            return redirect()->intended(route('posts'));
        }

        /**
         * Not intended(): that URL is kept for after a plan is in place, so an
         * account created from an OAuth consent screen only goes back to it
         * with one. `upgrade` opens the plan picker, preselected when a plan
         * was asked for; the other dialogs ignore it.
         */
        $requested = Plan::tryFrom((string) $request->query('plan'));

        return redirect()->route('posts', ['upgrade' => $requested?->isPaid() ? $requested->value : 'pro']);
    }

    /**
     * Start the free trial from the in-app offer, then carry on to wherever
     * the user was headed. The browser's timezone rides along, so a brand-new
     * workspace starts on local time without anyone having to set it.
     *
     * The way on is a full page visit (Inertia::location) rather than an
     * Inertia redirect: the destination can be a page outside the app, such
     * as the OAuth or CLI consent screen, which an Inertia request cannot
     * render, and inside the app a fresh load is what clears the offer.
     */
    public function trial(Request $request, AccountQuota $quota, FreeTrial $trial, CaptureProductEvent $events): SymfonyResponse
    {
        $user = $request->user();

        if ($quota->mayUseApp($user)) {
            return $this->onward();
        }

        if (! $trial->offerable($user)) {
            return redirect()->route('paywall');
        }

        $user->currentOrganization()->adoptDetectedTimezone(
            is_string($request->input('timezone')) ? $request->input('timezone') : null,
        );

        try {
            $started = $trial->start($user);
        } catch (ApiErrorException $e) {
            report($e);

            return back()->with('error', "We couldn't start your trial just now. Please try again in a moment.");
        }

        if ($started) {
            $events->handle($request, 'trial_started', ['days' => FreeTrial::DAYS]);
        }

        return $this->onward();
    }

    private function onward(): SymfonyResponse
    {
        return Inertia::location(redirect()->intended(route('posts'))->getTargetUrl());
    }

    /**
     * Open a Checkout Session for the plan the user picked and hand its client
     * secret to Stripe.js. Called again on every plan switch: a session's price
     * is fixed once it exists.
     */
    public function session(StartPaywallCheckoutRequest $request, SubscriptionCheckout $checkouts): JsonResponse
    {
        $user = $request->user();

        $user->currentOrganization()->adoptDetectedTimezone($request->validated('timezone'));

        $checkout = $checkouts->start($user, Plan::from($request->validated('plan')), [
            'ui_mode' => 'custom',
            'return_url' => route('subscription.complete').'?source=paywall&session_id={CHECKOUT_SESSION_ID}',
        ]);

        return response()->json([
            'client_secret' => $checkout->asStripeCheckoutSession()->client_secret,
        ]);
    }

    /**
     * Mail the confirmation link the first time an unverified owner is sent to
     * confirm, which covers a fresh signup and an account from before
     * verification existed alike. The hour keeps reloads of the notice from
     * mailing again; asking for another copy is the notice page's resend.
     */
    private function sendVerificationOnce(User $user): void
    {
        $key = "email-verification-sent:{$user->id}";

        if (! Cache::add($key, true, now()->addHour())) {
            return;
        }

        /**
         * The mail is queued, so this only catches a failure to queue it: the
         * next visit tries again. A send that fails in the worker is left to
         * the notice page's resend.
         */
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $e) {
            Cache::forget($key);

            throw $e;
        }
    }
}
