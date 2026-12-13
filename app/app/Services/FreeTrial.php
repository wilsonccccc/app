<?php

namespace App\Services;

use App\Actions\EnsurePersonalSpace;
use App\Enums\Plan;
use App\Enums\ResendEvent;
use App\Jobs\SendResendEvent;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * The free Pro week every new owner can start from the paywall, no card.
 *
 * It is a real Stripe subscription from the first second: Pro, trialing for
 * DAYS days, with Stripe told to cancel it at the end if no payment method has
 * been added by then. So everything downstream is the ordinary subscription
 * lifecycle: `subscribed('default')` is true while it runs, a card added at any
 * point is charged when the trial ends, and an expiry arrives as the same
 * `customer.subscription.deleted` that parks a lapsed plan's accounts.
 *
 * What this class adds on top is the trial's own bookkeeping: who may start
 * one, retiring it when the trialist upgrades through checkout, and the two
 * moments the reminder emails hang on (the trial converting, the trial running
 * out), reported to Resend.
 */
class FreeTrial
{
    public const DAYS = 7;

    public function __construct(private EnsurePersonalSpace $personalSpace) {}

    /**
     * Whether this user may start the trial: an owner who has never had a plan.
     *
     * - Gifted users and the legacy Free plan already have access of their own,
     *   and so does everyone on an install that does not bill.
     * - `trial_started_at` is the once-ever stamp, shared with the retired
     *   card-up-front checkout trial, so whoever trialled either way is done.
     * - Any subscription row means a customer, past or present: churned
     *   customers come back through checkout, not through a free week.
     * - A teammate in someone else's organization runs on that owner's plan.
     *   They reach the paywall when the owner lapses and their membership is
     *   suspended, and a trial then would only burn theirs on a workspace
     *   they cannot open. Once they leave, they are an owner like any other.
     *
     * Email verification is a separate gate (awaitsVerification()), not a
     * condition here: an unverified user is still eligible, they just have to
     * confirm first.
     */
    public function eligible(User $user): bool
    {
        return Billing::enabled() && $this->neverHadAccess($user);
    }

    /**
     * An owner no plan, gift, trial or team has ever let in: the conditions
     * above, whether or not this install bills.
     */
    private function neverHadAccess(User $user): bool
    {
        return ! $user->hasGiftedPlan()
            && ! $user->hasLegacyFreePlan()
            && ! $user->hasUsedTrial()
            && ! $user->subscriptions()->exists()
            && ! $this->belongsToAnotherOrganization($user);
    }

    /**
     * Start the trial, at most once however many requests race to it.
     *
     * The stamp is claimed first, with a write that only succeeds where none
     * exists, so a double click or a second tab asks Stripe for one trial,
     * not two live subscriptions. If the call fails, the stamp is handed back
     * so the user can try again, but only once Stripe confirms it holds no
     * subscription for them: a timeout can hide a create that succeeded, and
     * a retry then would leave two trials that both charge once a card is
     * added. When that cannot be confirmed the stamp stays used, and the
     * webhook brings in the subscription if there is one.
     *
     * Cashier's create() writes the local row itself, trialing and with its
     * end date, so access is immediate rather than waiting on the webhook.
     *
     * Returns whether this call started it.
     *
     * @throws \Stripe\Exception\ApiErrorException when Stripe refuses
     */
    public function start(User $user): bool
    {
        $priceId = Plan::Pro->priceId() ?? throw new RuntimeException('Stripe price for Pro is not configured.');

        $claimed = User::query()
            ->whereKey($user->id)
            ->whereNull('trial_started_at')
            ->update(['trial_started_at' => now()]) === 1;

        if (! $claimed) {
            $user->refresh();

            return false;
        }

        try {
            $subscription = $user->newSubscription('default', $priceId)
                ->trialDays(self::DAYS)
                ->create(subscriptionOptions: [
                    'trial_settings' => ['end_behavior' => ['missing_payment_method' => 'cancel']],
                ]);
        } catch (Throwable $e) {
            if (! $this->subscriptionMayExist($user)) {
                User::query()->whereKey($user->id)->update(['trial_started_at' => null]);
            }

            throw $e;
        }

        $user->refresh();
        $this->personalSpace->handle($user);

        SendResendEvent::dispatch($user, ResendEvent::TrialStarted, [
            'trial_ends_at' => $subscription->trial_ends_at->toIso8601String(),
        ]);

        return true;
    }

    /**
     * A trialist just put a card on file, so the trial will convert by itself
     * and the reminder flow can stop. Called on every `customer.updated`, so
     * it reports each subscription once and ignores everything else.
     */
    public function reportConversion(User $user): void
    {
        $subscription = $user->subscription('default');

        /** A trial cancelled on the way ends whatever is on file, so it is not converting. */
        if (! $subscription?->onTrial() || $subscription->onGracePeriod() || ! $user->hasDefaultPaymentMethod()) {
            return;
        }

        if (Cache::add("trial-converted:{$subscription->stripe_id}", true, now()->addDays(30))) {
            SendResendEvent::dispatch($user, ResendEvent::TrialConverted);
        }
    }

    /**
     * Cancel the trial a paid subscription has just replaced.
     *
     * Upgrading from the trial is an ordinary checkout, which starts a new,
     * paid subscription beside the trialing one rather than converting it, so
     * that walking away from checkout leaves the trial untouched. Once the paid
     * one is live (it is the latest, so it is the one the app reads), the
     * trial is cancelled outright and counts as converted for the reminder
     * flow. Its deletion webhook then finds a paid plan in place: nothing is
     * parked, nobody is suspended, and it is not a trial running out.
     *
     * Runs on every activation, so it is a no-op unless a live, non-trialing
     * subscription sits on top of a trialing one.
     */
    public function retireReplacedTrials(User $user): void
    {
        $current = $user->subscription('default');

        if (! $current?->valid() || $current->onTrial()) {
            return;
        }

        $user->subscriptions()
            ->where('type', 'default')
            ->whereKeyNot($current->getKey())
            ->where('stripe_status', 'trialing')
            ->get()
            ->each(function ($trial) use ($user): void {
                $trial->cancelNow();

                if (Cache::add("trial-converted:{$trial->stripe_id}", true, now()->addDays(30))) {
                    SendResendEvent::dispatch($user, ResendEvent::TrialConverted);
                }
            });
    }

    /**
     * Whether a subscription that just ended was a trial running out: no card
     * by the end, or a trial cancelled on the way. Either way Stripe ends it
     * at the trial's end. Reported to Resend once per subscription.
     *
     * Not when a paid plan has taken over: retireReplacedTrials() cancels the
     * trial on upgrade, and an upgrade in the trial's last hour lands inside
     * the window below.
     *
     * @param  array<string, mixed>  $stripeSubscription  the `data.object` of a customer.subscription.deleted event
     */
    public function reportEnd(User $user, array $stripeSubscription): bool
    {
        if ($user->onPaidPlan()) {
            return false;
        }

        $trialEnd = $stripeSubscription['trial_end'] ?? null;
        $endedAt = $stripeSubscription['ended_at'] ?? null;

        if (! $trialEnd || ! $endedAt || abs($endedAt - $trialEnd) > 3600) {
            return false;
        }

        if (! $user->hasGiftedPlan() && Cache::add("trial-ended:{$stripeSubscription['id']}", true, now()->addDays(30))) {
            SendResendEvent::dispatch($user, ResendEvent::TrialEnded);
        }

        return true;
    }

    /**
     * The free week ran out (or was cancelled) and no plan has followed. Read
     * off the latest subscription ending soon after the trial started, because
     * Cashier nulls a subscription's own trial date when it cancels it.
     *
     * Soon means within two weeks of the trial's end, not a day: `ends_at` is
     * stamped when the app processes the cancellation, which a retried webhook
     * or the daily reconcile can put more than a day late. Nothing paid ends
     * that early, since a converted trial runs at least a billing month.
     */
    public function endedWithoutConverting(User $user): bool
    {
        if (! $user->hasUsedTrial() || $user->onPaidPlan()) {
            return false;
        }

        $endsAt = $user->subscriptions()->where('type', 'default')->latest()->first()?->ends_at;

        return $endsAt !== null
            && $endsAt->lte($user->trial_started_at->copy()->addDays(self::DAYS + 14));
    }

    /**
     * Whether the trial is this user's to start right now: eligible, and past
     * email verification. Such an owner is let into the app, where the trial
     * offer sits over it until they start it.
     */
    public function offerable(User $user): bool
    {
        return $this->eligible($user) && ! $this->awaitsVerification($user);
    }

    /**
     * Whoever is sent to confirm their email rather than into the app: an
     * owner the trial is waiting for. An install that does not bill (see
     * Billing) has no trial to hold back, so there it is the app itself that
     * waits, for the same people. Whoever already had access some other way
     * (a gift, the legacy Free plan, a past subscription, a team) is never
     * asked, so nobody who was using the app is locked out of it.
     */
    public function mustVerifyEmail(User $user): bool
    {
        /** The cheap check first: neverHadAccess() queries, and this runs on every request with billing off. */
        return $this->awaitsVerification($user) && $this->neverHadAccess($user);
    }

    /**
     * Whether this user still has to confirm their email before the trial is
     * theirs to start or, with billing off, before they may use the app. Off
     * only where config says so (AUTH_VERIFY_EMAIL).
     */
    public function awaitsVerification(User $user): bool
    {
        return config('auth.verify_email') && ! $user->hasVerifiedEmail();
    }

    /**
     * Whether a failed create might still have produced a subscription: one
     * is on file locally, or Stripe lists one for the customer, or Stripe
     * cannot be asked, in which case the safe answer is yes.
     */
    private function subscriptionMayExist(User $user): bool
    {
        if ($user->subscriptions()->exists()) {
            return true;
        }

        if (! $user->hasStripeId()) {
            return false;
        }

        try {
            return $user->stripe()->subscriptions->all([
                'customer' => $user->stripe_id,
                'status' => 'all',
                'limit' => 1,
            ])->data !== [];
        } catch (Throwable) {
            return true;
        }
    }

    private function belongsToAnotherOrganization(User $user): bool
    {
        return OrganizationMember::query()
            ->where('user_id', $user->id)
            ->whereHas('organization', fn ($organization) => $organization->where('user_id', '!=', $user->id))
            ->exists();
    }
}
