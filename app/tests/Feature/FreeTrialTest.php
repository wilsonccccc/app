<?php

use App\Enums\OrganizationRole;
use App\Enums\Plan;
use App\Enums\ResendEvent;
use App\Jobs\SendResendEvent;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\AccountQuota;
use App\Services\FreeTrial;
use App\Services\PlanSwapper;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Cashier\Events\WebhookHandled;

beforeEach(function () {
    config(['stripe.prices.pro' => 'price_pro_test', 'stripe.prices.business' => 'price_business_test']);
});

function trialWebhook(string $type, array $object): void
{
    Event::dispatch(new WebhookHandled(['type' => $type, 'data' => ['object' => $object]]));
}

function resendEventsPushed(ResendEvent $event): int
{
    return Queue::pushed(SendResendEvent::class, fn (SendResendEvent $job) => $job->event === $event)->count();
}

it('is for owners who have never had a plan or a trial', function () {
    $trial = app(FreeTrial::class);

    expect($trial->eligible(User::factory()->withoutPlan()->create()))->toBeTrue()
        ->and($trial->eligible(User::factory()->withoutPlan()->unverified()->create()))->toBeTrue()
        ->and($trial->eligible(User::factory()->create()))->toBeFalse()
        ->and($trial->eligible(User::factory()->withoutPlan()->gifted()->create()))->toBeFalse()
        ->and($trial->eligible(User::factory()->withoutPlan()->trialEnded()->create()))->toBeFalse()
        ->and($trial->eligible(User::factory()->withoutPlan()->create(['trial_started_at' => now()->subYear()])))->toBeFalse();

    $churned = User::factory()->withoutPlan()->create();
    $churned->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_old', 'stripe_status' => 'canceled',
        'stripe_price' => 'price_pro_test', 'quantity' => 1, 'ends_at' => now()->subMonth(),
    ]);

    expect($trial->eligible($churned))->toBeFalse();
});

it('keeps a teammate of another organization out of the trial', function () {
    $owner = User::factory()->withoutPlan()->trialEnded()->create();
    $space = Space::factory()->for($owner)->create();
    $member = User::factory()->withoutPlan()->create();
    $space->organization->allMembers()->attach($member->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);

    expect(app(FreeTrial::class)->eligible($member))->toBeFalse();
});

it('starts a cardless seven-day Pro trial in Stripe, set to cancel without a card', function () {
    Queue::fake();
    $stripe = fakeStripeTrials();
    $user = User::factory()->withoutPlan()->create();

    expect(app(FreeTrial::class)->start($user))->toBeTrue();

    $params = $stripe->created[0];
    expect($params['items'][0]['price'])->toBe('price_pro_test')
        ->and($params['trial_settings'])->toBe(['end_behavior' => ['missing_payment_method' => 'cancel']])
        ->and(abs($params['trial_end'] - now()->addDays(7)->getTimestamp()))->toBeLessThan(5);

    $user->refresh();
    $subscription = $user->subscription('default');

    expect($subscription->stripe_status)->toBe('trialing')
        ->and($subscription->onTrial())->toBeTrue()
        ->and($user->hasUsedTrial())->toBeTrue()
        ->and(app(AccountQuota::class)->currentPlan($user))->toBe(Plan::Pro)
        ->and($user->spaces()->count())->toBe(1);

    Queue::assertPushed(SendResendEvent::class, fn (SendResendEvent $job) => $job->event === ResendEvent::TrialStarted
        && $job->payload['trial_ends_at'] === $subscription->trial_ends_at->toIso8601String());
});

it('asks Stripe for one trial however many requests race to it', function () {
    Queue::fake();
    $stripe = fakeStripeTrials();
    $user = User::factory()->withoutPlan()->create();
    $stale = User::query()->find($user->id);

    expect(app(FreeTrial::class)->start($user))->toBeTrue()
        ->and(app(FreeTrial::class)->start($stale))->toBeFalse()
        ->and($stripe->created)->toHaveCount(1);
});

it('hands the trial back when Stripe refuses, so it can be tried again', function () {
    Queue::fake();
    fakeStripeTrials(fail: true);
    $user = User::factory()->withoutPlan()->create();

    expect(fn () => app(FreeTrial::class)->start($user))->toThrow(Stripe\Exception\ApiConnectionException::class);

    expect($user->fresh()->trial_started_at)->toBeNull()
        ->and($user->subscriptions()->exists())->toBeFalse()
        ->and(app(FreeTrial::class)->eligible($user->fresh()))->toBeTrue();
    Queue::assertNothingPushed();
});

it('reports a card arriving mid-trial once, and nothing else', function () {
    Queue::fake();
    $user = User::factory()->withoutPlan()->onFreeTrial()->create(['stripe_id' => 'cus_trial']);

    trialWebhook('customer.updated', ['object' => 'customer', 'id' => 'cus_trial']);
    expect(resendEventsPushed(ResendEvent::TrialConverted))->toBe(0);

    $user->forceFill(['pm_type' => 'visa', 'pm_last_four' => '4242'])->save();
    trialWebhook('customer.updated', ['object' => 'customer', 'id' => 'cus_trial']);
    trialWebhook('customer.updated', ['object' => 'customer', 'id' => 'cus_trial']);

    expect(resendEventsPushed(ResendEvent::TrialConverted))->toBe(1);
});

it('treats a trial running out as a trial ending, not a missed payment', function () {
    Queue::fake();
    Mail::fake();
    $user = User::factory()->withoutPlan()->onFreeTrial()->create(['stripe_id' => 'cus_trial']);
    $account = Account::factory()->for(Space::factory()->for($user))->create();
    $subscription = $user->subscription('default');
    $subscription->skipTrial()->markAsCanceled();

    $object = [
        'id' => $subscription->stripe_id,
        'customer' => 'cus_trial',
        'status' => 'canceled',
        'trial_end' => now()->getTimestamp(),
        'ended_at' => now()->getTimestamp(),
        'cancellation_details' => ['reason' => 'payment_failed'],
    ];
    trialWebhook('customer.subscription.deleted', $object);
    trialWebhook('customer.subscription.deleted', $object);

    expect($account->fresh()->is_active)->toBeFalse()
        ->and(app(FreeTrial::class)->endedWithoutConverting($user->fresh()))->toBeTrue()
        ->and(resendEventsPushed(ResendEvent::TrialEnded))->toBe(1);
    Mail::assertNothingQueued();
    Mail::assertNothingSent();

    $this->actingAs($user->fresh())->get('/posts')->assertOk()
        ->assertInertia(fn ($page) => $page->where('plan_picker.required', true)->where('plan_picker.trial_ended', true));
});

it('does not call a paid plan lapsing a trial ending', function () {
    Queue::fake();
    $user = User::factory()->withoutPlan()->create(['stripe_id' => 'cus_paid', 'trial_started_at' => now()->subYear()]);
    $user->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_paid', 'stripe_status' => 'canceled',
        'stripe_price' => 'price_pro_test', 'quantity' => 1, 'ends_at' => now(),
    ]);

    trialWebhook('customer.subscription.deleted', [
        'id' => 'sub_paid', 'customer' => 'cus_paid', 'status' => 'canceled',
        'trial_end' => now()->subYear()->getTimestamp(), 'ended_at' => now()->getTimestamp(),
    ]);

    expect(resendEventsPushed(ResendEvent::TrialEnded))->toBe(0)
        ->and(app(FreeTrial::class)->endedWithoutConverting($user->fresh()))->toBeFalse();
});

it('refuses to leave Pro mid-trial without a card, since leaving charges at once', function () {
    $user = User::factory()->withoutPlan()->onFreeTrial()->create();

    expect(fn () => app(PlanSwapper::class)->swap($user, Plan::Business))
        ->toThrow(InvalidArgumentException::class, 'Add a payment method');
});

it('replays a trial end whose webhook never arrived', function () {
    Queue::fake();
    $stripe = fakeStripeTrials(retrieveStatus: 'canceled');
    $user = User::factory()->withoutPlan()->onFreeTrial()->create(['stripe_id' => 'cus_trial']);
    $account = Account::factory()->for(Space::factory()->for($user))->create();
    $user->subscription('default')->forceFill(['trial_ends_at' => now()->subDay()])->save();

    $fresh = User::factory()->withoutPlan()->onFreeTrial()->create();

    $this->artisan('trials:reconcile')->expectsOutputToContain('Reconciled 1 trial(s).')->assertSuccessful();

    expect($user->fresh()->onPaidPlan())->toBeFalse()
        ->and($account->fresh()->is_active)->toBeFalse()
        ->and(resendEventsPushed(ResendEvent::TrialEnded))->toBe(1)
        ->and($stripe->retrieved)->toBe([$user->subscription('default')->stripe_id])
        ->and($fresh->fresh()->onPaidPlan())->toBeTrue();
});

it('brings a converted trial up to date when its webhook never arrived', function () {
    fakeStripeTrials(retrieveStatus: 'active');
    $user = User::factory()->withoutPlan()->onFreeTrial()->create(['stripe_id' => 'cus_trial']);
    $user->subscription('default')->forceFill(['trial_ends_at' => now()->subDay()])->save();

    $this->artisan('trials:reconcile')->assertSuccessful();

    expect($user->fresh()->subscription('default')->stripe_status)->toBe('active')
        ->and($user->fresh()->onPaidPlan())->toBeTrue();
});

it('keeps the trial used when Stripe may have created it after all', function () {
    Queue::fake();
    fakeStripeTrials(fail: true, existsAfterFailure: true);
    $user = User::factory()->withoutPlan()->create();

    expect(fn () => app(FreeTrial::class)->start($user))->toThrow(Stripe\Exception\ApiConnectionException::class);

    expect($user->fresh()->hasUsedTrial())->toBeTrue();
});

it('still reads a trial end processed days late as a trial ending', function () {
    $user = User::factory()->withoutPlan()->create(['trial_started_at' => now()->subDays(10)]);
    $user->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_late', 'stripe_status' => 'canceled',
        'stripe_price' => 'price_pro_test', 'quantity' => 1, 'ends_at' => now(),
    ]);

    expect(app(FreeTrial::class)->endedWithoutConverting($user))->toBeTrue();
});

it('stops counting down, and reporting a card, once the trial is cancelled', function () {
    Queue::fake();
    $user = User::factory()->withoutPlan()->onFreeTrial()->create(['stripe_id' => 'cus_trial']);
    $space = Space::factory()->for($user)->create();
    $subscription = $user->subscription('default');
    $subscription->forceFill(['ends_at' => $subscription->trial_ends_at])->save();

    $this->actingAs($user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertInertia(fn ($page) => $page->where('quota.on_trial', true)->where('quota.trial_ends_at', null));

    $user->forceFill(['pm_type' => 'visa', 'pm_last_four' => '4242'])->save();
    trialWebhook('customer.updated', ['object' => 'customer', 'id' => 'cus_trial']);

    expect(resendEventsPushed(ResendEvent::TrialConverted))->toBe(0);
});

it('takes a moved trial end from Stripe when the trial is still running', function () {
    fakeStripeTrials(retrieveStatus: 'trialing');
    $user = User::factory()->withoutPlan()->onFreeTrial()->create(['stripe_id' => 'cus_trial']);
    $user->subscription('default')->forceFill(['trial_ends_at' => now()->subDay()])->save();

    $this->artisan('trials:reconcile')->assertSuccessful();

    expect($user->fresh()->subscription('default')->trial_ends_at->isFuture())->toBeTrue();
});

it('retires the trial once a paid plan bought through checkout is live', function () {
    Queue::fake();
    Mail::fake();
    $stripe = fakeStripeTrials();
    $user = User::factory()->withoutPlan()->onFreeTrial()->create(['stripe_id' => 'cus_trial']);
    $account = Account::factory()->for(Space::factory()->for($user))->create();
    $trial = $user->subscription('default');
    $user->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_paid', 'stripe_status' => 'active',
        'stripe_price' => 'price_business_test', 'quantity' => 1,
    ]);

    app(App\Actions\ActivateSubscriptionAccess::class)->handle($user->fresh());

    expect($stripe->cancelled)->toBe([$trial->stripe_id])
        ->and($trial->fresh()->stripe_status)->toBe('canceled')
        ->and(app(AccountQuota::class)->currentPlan($user->fresh()))->toBe(Plan::Business)
        ->and(resendEventsPushed(ResendEvent::TrialConverted))->toBe(1);

    // Its deletion webhook finds a paid plan in place: nothing paused, no trial-ended mail.
    trialWebhook('customer.subscription.deleted', [
        'id' => $trial->stripe_id, 'customer' => 'cus_trial', 'status' => 'canceled',
        'trial_end' => now()->addDays(5)->getTimestamp(), 'ended_at' => now()->getTimestamp(),
    ]);

    expect($account->fresh()->is_active)->toBeTrue()
        ->and(resendEventsPushed(ResendEvent::TrialEnded))->toBe(0);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

it('does not call a trial retired in its last hour a trial ending', function () {
    Queue::fake();
    Mail::fake();
    $stripe = fakeStripeTrials();
    $user = User::factory()->withoutPlan()->onFreeTrial()->create(['stripe_id' => 'cus_trial']);
    $trial = $user->subscription('default');
    $user->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_paid', 'stripe_status' => 'active',
        'stripe_price' => 'price_pro_test', 'quantity' => 1,
    ]);

    app(App\Actions\ActivateSubscriptionAccess::class)->handle($user->fresh());

    trialWebhook('customer.subscription.deleted', [
        'id' => $trial->stripe_id, 'customer' => 'cus_trial', 'status' => 'canceled',
        'trial_end' => now()->addMinutes(30)->getTimestamp(), 'ended_at' => now()->getTimestamp(),
    ]);

    expect($stripe->cancelled)->toBe([$trial->stripe_id])
        ->and(resendEventsPushed(ResendEvent::TrialConverted))->toBe(1)
        ->and(resendEventsPushed(ResendEvent::TrialEnded))->toBe(0);
});

it('leaves the trial alone while the paid plan is not live yet', function () {
    $stripe = fakeStripeTrials();
    $user = User::factory()->withoutPlan()->onFreeTrial()->create(['stripe_id' => 'cus_trial']);
    $user->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_incomplete', 'stripe_status' => 'incomplete',
        'stripe_price' => 'price_business_test', 'quantity' => 1,
    ]);

    app(FreeTrial::class)->retireReplacedTrials($user->fresh());

    expect($stripe->cancelled)->toBe([]);
});
