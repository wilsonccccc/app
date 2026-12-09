<?php

use App\Enums\Plan;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\AccountQuota;
use App\Services\PlanSwapper;
use App\Services\PostQuota;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Stripe\Exception\CardException;
use Stripe\StripeClient;
use Stripe\Subscription as StripeSubscription;

beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
    ]);
});

/**
 * Create N distinct (space, social) accounts. Multi-page rows on the same social
 * count as one connection, so tests must use distinct socials to grow the count.
 */
function distinctAccounts(Space $space, int $count): void
{
    $socials = ['threads', 'x', 'instagram', 'tiktok', 'facebook', 'linkedin', 'pinterest'];
    Account::factory()
        ->count($count)
        ->for($space)
        ->state(new Sequence(...array_slice(
            array_map(fn ($s) => ['social' => $s], $socials),
            0,
            $count
        )))
        ->create();
}

function fakeSubscribe(User $user, Plan $plan): void
{
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => $plan->priceId(),
        'quantity' => 1,
    ]);
}

/**
 * The row a converted trial checkout leaves behind, as Stripe's
 * `customer.subscription.created` writes it. The future `trial_ends_at` is the
 * load-bearing part: `Subscription::onTrial()` reads only that date, never the
 * status, so a trialing row with a past date is not on trial at all.
 */
function fakeTrial(User $user, Plan $plan): void
{
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_'.uniqid(),
        'stripe_status' => 'trialing',
        'stripe_price' => $plan->priceId(),
        'trial_ends_at' => now()->addDays(14),
        'quantity' => 1,
    ]);
}

it('counts account rows across all spaces', function () {
    $user = User::factory()->create();
    $spaceA = Space::factory()->for($user)->create();
    $spaceB = Space::factory()->for($user)->create();
    distinctAccounts($spaceA, 2);
    distinctAccounts($spaceB, 3);

    expect(app(AccountQuota::class)->accountsUsed($user))->toBe(5);
});

it('counts each page on the same social as its own account', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    Account::factory()->count(3)->for($space)->state(['social' => 'linkedin'])->create();

    expect(app(AccountQuota::class)->accountsUsed($user))->toBe(3);
});

it('counts disconnected accounts toward the limit', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    distinctAccounts($space, 2);
    $space->accounts()->update(['disconnected_at' => now()]);

    expect(app(AccountQuota::class)->accountsUsed($user))->toBe(2)
        ->and(app(AccountQuota::class)->requiresUpgradeToConnect($user))->toBeTrue();
});

it('returns the Free plan for unsubscribed users', function () {
    $user = User::factory()->create();

    $quota = app(AccountQuota::class);
    expect($quota->currentPlan($user))->toBe(Plan::Free);
    expect($quota->maxConnectableAccounts($user))->toBe(2);
});

it('publishes one owner on Free and unlimited members on paid plans', function () {
    expect(Plan::Free->teamMemberLimit())->toBe(1)
        ->and(Plan::Pro->teamMemberLimit())->toBeNull()
        ->and(Plan::Business->teamMemberLimit())->toBeNull()
        ->and(Plan::Scale->teamMemberLimit())->toBeNull()
        ->and(collect(Plan::catalog())->pluck('team_member_limit', 'key')->all())->toBe([
            'free' => 1,
            'pro' => null,
            'business' => null,
            'scale' => null,
        ]);
});

it('returns the matching plan for subscribed users', function () {
    $user = User::factory()->create();
    fakeSubscribe($user, Plan::Business);

    $quota = app(AccountQuota::class);
    expect($quota->currentPlan($user))->toBe(Plan::Business);
    expect($quota->maxConnectableAccounts($user))->toBe(100);
});

it('returns null capacity for gifted users', function () {
    $user = User::factory()->gifted()->create();

    expect(app(AccountQuota::class)->maxConnectableAccounts($user))->toBeNull();
});

/**
 * The whole feature rests on this: a trial is a paid plan. `onPaidPlan()`
 * resolves to Cashier's `valid()`, which counts a trialing subscription, so
 * every cap downstream of it follows without a single trial-aware branch.
 */
it('gives a trialing subscription the full plan caps', function () {
    $user = User::factory()->create();
    fakeTrial($user, Plan::Business);
    $space = Space::factory()->for($user)->create();
    distinctAccounts($space, 5);

    $quota = app(AccountQuota::class);

    expect($user->onPaidPlan())->toBeTrue()
        ->and($quota->currentPlan($user))->toBe(Plan::Business)
        ->and($quota->maxConnectableAccounts($user))->toBe(100)
        ->and($quota->canConnectAccount($user))->toBeTrue()
        ->and(app(PostQuota::class)->monthlyLimit($user))->toBeNull();
});

/**
 * `Cashier::keepPastDueSubscriptionsActive()` is what buys the customer their
 * plan for the whole of Stripe's retry window, which is the only reason it is
 * safe to leave them with no in-product symptom beyond the banner. Drop that
 * call and a single failed renewal silently cuts a paying customer down to two
 * accounts and fifteen posts.
 */
it('keeps the plan caps while a subscription is past due', function () {
    $user = User::factory()->create();
    fakeSubscribe($user, Plan::Pro);
    $user->subscription('default')->update(['stripe_status' => 'past_due']);

    $quota = app(AccountQuota::class);

    expect($user->onPaidPlan())->toBeTrue()
        ->and($quota->currentPlan($user))->toBe(Plan::Pro)
        ->and($quota->maxConnectableAccounts($user))->toBe(10)
        ->and(app(PostQuota::class)->monthlyLimit($user))->toBeNull();
});

/**
 * The past `ends_at` is what ends the plan, not the status — `active()` never
 * looks at `canceled`, it asks whether the period already paid for has run out.
 * A cancelled subscription still inside that period is on grace and keeps
 * everything, which the swap tests below cover.
 */
it('drops an ended subscription back to the Free caps', function () {
    $user = User::factory()->create();
    fakeSubscribe($user, Plan::Business);
    $user->subscription('default')->update([
        'stripe_status' => 'canceled',
        'ends_at' => now()->subDay(),
    ]);

    $quota = app(AccountQuota::class);

    expect($user->onPaidPlan())->toBeFalse()
        ->and($quota->currentPlan($user))->toBe(Plan::Free)
        ->and($quota->maxConnectableAccounts($user))->toBe(2)
        ->and(app(PostQuota::class)->monthlyLimit($user))->toBe(15);
});

it('blocks new connects when at the plan account limit', function () {
    $user = User::factory()->create();
    fakeSubscribe($user, Plan::Pro);
    $space = Space::factory()->for($user)->create();
    distinctAccounts($space, 7);
    $spaceB = Space::factory()->for($user)->create();
    distinctAccounts($spaceB, 3);

    $quota = app(AccountQuota::class);
    expect($quota->canConnectAccount($user))->toBeFalse();
    expect($quota->requiresUpgradeToConnect($user))->toBeTrue();
});

it('blocks oauth redirect when at the free quota', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    distinctAccounts($space, 2);

    $this->actingAs($user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=threads')
        ->assertRedirect(route('settings.subscription'));
});

it('blocks oauth redirect when at a paid plan capacity', function () {
    $user = User::factory()->create();
    fakeSubscribe($user, Plan::Pro);
    $space = Space::factory()->for($user)->create();
    distinctAccounts($space, 7);
    $spaceB = Space::factory()->for($user)->create();
    distinctAccounts($spaceB, 3);

    $this->actingAs($user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=facebook')
        ->assertRedirect(route('settings.subscription'));
});

it('allows oauth redirect when under capacity', function () {
    $user = User::factory()->create();
    fakeSubscribe($user, Plan::Pro);
    $space = Space::factory()->for($user)->create();
    distinctAccounts($space, 2);

    $response = $this->actingAs($user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=threads');

    $response->assertRedirect();
    expect($response->headers->get('Location'))
        ->not->toBe(route('settings.subscription'));
});

it('swap endpoint requires authentication', function () {
    $this->postJson('/api/subscription/swap', ['plan' => 'pro'])->assertUnauthorized();
});

it('swap endpoint validates plan key', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/subscription/swap', ['plan' => 'enterprise'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('plan');
});

it('swap endpoint rejects when not subscribed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/subscription/swap', ['plan' => 'pro'])
        ->assertUnprocessable();
});

it('swap endpoint rejects switching during grace period', function () {
    $user = User::factory()->create();
    fakeSubscribe($user, Plan::Pro);
    $user->subscription('default')->update(['ends_at' => now()->addDays(15)]);

    $response = $this->actingAs($user)
        ->postJson('/api/subscription/swap', ['plan' => 'business'])
        ->assertUnprocessable();

    expect($response->json('message'))->toContain('Resume');
});

it('ends a trial when switching to a plan without one', function (Plan $target) {
    // A card on file: without one, PlanSwapper refuses before Stripe is asked.
    $user = User::factory()->create(['pm_type' => 'visa', 'pm_last_four' => '4242']);
    fakeTrial($user, Plan::Pro);

    $subscriptions = new class($target)
    {
        public array $updateOptions = [];

        public bool $rejectPayment = false;

        public function __construct(private Plan $target) {}

        public function retrieve(string $id): StripeSubscription
        {
            return $this->stripeSubscription($id, Plan::Pro, 'trialing');
        }

        public function update(string $id, array $options): StripeSubscription
        {
            $this->updateOptions = $options;

            if ($this->rejectPayment) {
                throw CardException::factory('Your card was declined.', 402);
            }

            return $this->stripeSubscription($id, $this->target, 'active');
        }

        private function stripeSubscription(string $id, Plan $plan, string $status): StripeSubscription
        {
            return StripeSubscription::constructFrom([
                'object' => 'subscription',
                'id' => $id,
                'status' => $status,
                'items' => [
                    'object' => 'list',
                    'data' => [[
                        'object' => 'subscription_item',
                        'id' => 'si_test_123',
                        'quantity' => 1,
                        'price' => [
                            'object' => 'price',
                            'id' => $plan->priceId(),
                            'product' => 'prod_test_123',
                            'recurring' => ['usage_type' => 'licensed'],
                        ],
                    ]],
                ],
            ]);
        }
    };

    $client = new stdClass;
    $client->subscriptions = $subscriptions;
    app()->bind(StripeClient::class, fn () => $client);

    $this->actingAs($user)
        ->postJson('/api/subscription/swap', ['plan' => $target->value])
        ->assertOk()
        ->assertJsonPath('plan', $target->value)
        ->assertJsonPath('on_trial', false);

    expect($subscriptions->updateOptions['trial_end'])->toBe('now')
        ->and($subscriptions->updateOptions['payment_behavior'])->toBe('error_if_incomplete')
        ->and($user->subscription('default')->fresh()->trial_ends_at)->toBeNull();

    $userWithDeclinedCard = User::factory()->create(['pm_type' => 'visa', 'pm_last_four' => '0002']);
    fakeTrial($userWithDeclinedCard, Plan::Pro);
    $subscriptions->rejectPayment = true;

    $this->actingAs($userWithDeclinedCard)
        ->postJson('/api/subscription/swap', ['plan' => $target->value])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Payment could not be completed. Update your payment method in the billing portal and try again.');

    $unchangedSubscription = $userWithDeclinedCard->subscription('default')->fresh();
    expect($unchangedSubscription->stripe_price)->toBe(Plan::Pro->priceId())
        ->and($unchangedSubscription->onTrial())->toBeTrue();
})->with([
    'Business' => Plan::Business,
    'Scale' => Plan::Scale,
]);

it('inertia shared quota reflects the plan-based shape', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    distinctAccounts($space, 2);

    $this->actingAs($user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('quota.subscribed', false)
            ->where('quota.is_gifted', false)
            ->where('quota.plan', 'free')
            ->where('quota.plan_label', 'Free')
            ->where('quota.accounts_used', 2)
            ->where('quota.max_connectable_accounts', 2)
            ->where('quota.posts_used_this_month', 0)
            ->where('quota.monthly_post_limit', 15)
            ->where('quota.on_trial', false)
            ->where('quota.trial_ends_at', null)
            ->where('quota.has_payment_method', false)
            ->where('quota.past_due', false)
            ->missing('quota.trial_eligible')
        );
});

/**
 * The free week is a trialing Pro subscription with no card on file, so it
 * has Pro's caps like any subscriber, and the shared quota carries what the
 * countdown banner needs: when it ends, and that no card will carry it on.
 */
it('gives the cardless trial Pro caps and shares what the banner needs', function () {
    $user = User::factory()->withoutPlan()->onFreeTrial()->create();
    $space = Space::factory()->for($user)->create();
    $endsAt = $user->subscription('default')->trial_ends_at->toIso8601String();

    $this->actingAs($user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('quota.subscribed', true)
            ->where('quota.plan', 'pro')
            ->where('quota.max_connectable_accounts', Plan::Pro->accountLimit())
            ->where('quota.monthly_post_limit', null)
            ->where('quota.on_trial', true)
            ->where('quota.trial_ends_at', $endsAt)
            ->where('quota.has_payment_method', false)
        );
});

it('PlanSwapper rejects swapping to Free', function () {
    $user = User::factory()->create();
    fakeSubscribe($user, Plan::Pro);

    expect(fn () => app(PlanSwapper::class)->swap($user, Plan::Free))
        ->toThrow(InvalidArgumentException::class);
});

it('PlanSwapper rejects when downgrade would leave accounts over cap', function () {
    $user = User::factory()->create();
    fakeSubscribe($user, Plan::Business);
    $spaceA = Space::factory()->for($user)->create();
    distinctAccounts($spaceA, 7);
    $spaceB = Space::factory()->for($user)->create();
    distinctAccounts($spaceB, 7);

    expect(fn () => app(PlanSwapper::class)->swap($user, Plan::Pro))
        ->toThrow(InvalidArgumentException::class, 'Disconnect');
});

it('PlanSwapper rejects gifted users', function () {
    $user = User::factory()->gifted()->create();

    expect(fn () => app(PlanSwapper::class)->swap($user, Plan::Pro))
        ->toThrow(InvalidArgumentException::class, 'Gifted');
});

it('PlanSwapper rejects when no active subscription exists', function () {
    $user = User::factory()->create();

    expect(fn () => app(PlanSwapper::class)->swap($user, Plan::Pro))
        ->toThrow(InvalidArgumentException::class, 'No active subscription');
});

it('PlanSwapper returns silently when target price matches current price', function () {
    $user = User::factory()->create();
    fakeSubscribe($user, Plan::Pro);

    expect(fn () => app(PlanSwapper::class)->swap($user, Plan::Pro))->not->toThrow(Exception::class);
    expect($user->subscription('default')->stripe_price)->toBe(Plan::Pro->priceId());
});
