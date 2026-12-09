<?php

use App\Enums\Plan;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use Stripe\Checkout\Session;
use Stripe\Customer;
use Stripe\StripeClient;

beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
        // Pinned like the prices above. 14 is the shipped default, but the
        // payload advertises whatever the environment configured, and a
        // developer with STRIPE_TRIAL_DAYS in their .env should not fail this.
    ]);
});

/**
 * A local subscription row in whatever state a case needs. Named apart from
 * PlanBillingTest's `fakeSubscribe()` because Pest declares test helpers at
 * global scope: two files sharing a name collide the moment the suite runs both.
 *
 * Checkout tests bind a fake Stripe client before passing the controller's
 * guards, so they can inspect session options without making an API call.
 */
function subscriptionRow(User $user, array $overrides = []): void
{
    $user->subscriptions()->create(array_merge([
        'type' => 'default',
        'stripe_id' => 'sub_test_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => Plan::Pro->priceId(),
        'quantity' => 1,
    ], $overrides));
}

function captureCheckoutOptions(): object
{
    $sessions = new class
    {
        public array $options = [];

        public function create(array $options): Session
        {
            $this->options = $options;

            return Session::constructFrom([
                'object' => 'checkout.session',
                'id' => 'cs_test_123',
                'url' => 'https://checkout.stripe.test/session',
            ]);
        }
    };

    $client = new stdClass;
    $client->customers = new class
    {
        public function retrieve(string $id): Customer
        {
            return Customer::constructFrom(['object' => 'customer', 'id' => $id]);
        }
    };
    $client->checkout = new stdClass;
    $client->checkout->sessions = $sessions;

    app()->bind(StripeClient::class, fn () => $client);

    return $sessions;
}

it('returns subscription state for an unsubscribed user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/subscription')
        ->assertOk()
        ->assertJson([
            'subscribed' => false,
            'is_gifted' => false,
            'plan' => 'free',
            'on_grace_period' => false,
            'accounts_used' => 0,
            'max_connectable_accounts' => 2,
            'posts_used_this_month' => 0,
            'monthly_post_limit' => 15,
            'on_trial' => false,
            'trial_ends_at' => null,
            'has_payment_method' => false,
            'past_due' => false,
        ])
        // Deprecated, kept for API and SDK clients typed against them.
        ->assertJsonPath('trial_eligible', false)
        ->assertJsonPath('trial_days', 7)
        ->assertJsonStructure(['plans' => [['key', 'label', 'account_limit', 'monthly_price_cents']]]);
});

it('returns the matching plan for a subscribed user', function () {
    $user = User::factory()->create();
    subscriptionRow($user, ['stripe_price' => Plan::Business->priceId()]);

    $this->actingAs($user)
        ->getJson('/api/subscription')
        ->assertOk()
        ->assertJson([
            'subscribed' => true,
            'plan' => 'business',
            'max_connectable_accounts' => 100,
            'on_trial' => false,
            'past_due' => false,
        ]);
});

/**
 * A trial is a paid plan in every way this payload reports it: `onPaidPlan()`
 * resolves to `valid()`, which `onTrial()` satisfies on its own. The caps are
 * the point — a trialist connects accounts against the plan being tried, not
 * against Free.
 */
it('reports a trialing subscriber as being on their paid plan', function () {
    $user = User::factory()->create();
    subscriptionRow($user, [
        'stripe_status' => 'trialing',
        'trial_ends_at' => now()->addDays(14),
    ]);

    $response = $this->actingAs($user)
        ->getJson('/api/subscription')
        ->assertOk()
        ->assertJson([
            'subscribed' => true,
            'plan' => 'pro',
            'max_connectable_accounts' => 10,
            'monthly_post_limit' => null,
            'on_trial' => true,
            'past_due' => false,
        ]);

    expect($response->json('trial_ends_at'))->not->toBeNull();
});

/**
 * Decision 2, and the regression test for `Cashier::keepPastDueSubscriptionsActive()`:
 * a failed charge leaves the customer on their plan for the whole of Stripe's
 * retry window. `subscribed` staying true is what keeps the plan grid offering
 * "Switch to this plan" instead of three Subscribe buttons that would buy a
 * second live subscription — and `past_due` is then the only in-product sign
 * that anything is wrong at all.
 */
it('keeps a past due subscriber on their plan and flags the failed payment', function () {
    $user = User::factory()->create();
    subscriptionRow($user, [
        'stripe_status' => 'past_due',
        'stripe_price' => Plan::Business->priceId(),
        // The trial converted yesterday; the charge behind it is what failed.
        'trial_ends_at' => now()->subDay(),
    ]);

    $this->actingAs($user)
        ->getJson('/api/subscription')
        ->assertOk()
        ->assertJson([
            'subscribed' => true,
            'plan' => 'business',
            'max_connectable_accounts' => 100,
            'on_grace_period' => false,
            'on_trial' => false,
            'past_due' => true,
        ]);
});

/**
 * The free week is a trialing Pro subscription with no card, so `subscribed`
 * and `on_trial` are both true, and `has_payment_method` is what says it will
 * end in a pause rather than a charge.
 */
it('reports the cardless trial as a trialing Pro subscription with no card', function () {
    $user = User::factory()->withoutPlan()->onFreeTrial()->create();

    $response = $this->actingAs($user)
        ->getJson('/api/subscription')
        ->assertOk()
        ->assertJson([
            'subscribed' => true,
            'plan' => 'pro',
            'max_connectable_accounts' => 10,
            'monthly_post_limit' => null,
            'on_trial' => true,
            'has_payment_method' => false,
        ]);

    expect($response->json('trial_ends_at'))->not->toBeNull();
});

it('reports an expired trial as no plan', function () {
    $user = User::factory()->withoutPlan()->trialEnded()->create();

    $this->actingAs($user)
        ->getJson('/api/subscription')
        ->assertOk()
        ->assertJson(['plan' => 'none', 'subscribed' => false, 'on_trial' => false]);
});

it('attaches no trial to any checkout', function (Plan $plan) {
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    $sessions = captureCheckoutOptions();

    $this->actingAs($user)
        ->postJson('/api/subscription/checkout', ['plan' => $plan->value])
        ->assertOk()
        ->assertJsonPath('checkout_url', 'https://checkout.stripe.test/session');

    expect($sessions->options['line_items'][0]['price'])->toBe($plan->priceId())
        ->and($sessions->options['subscription_data']['trial_period_days'] ?? null)->toBeNull();
})->with([
    'Pro' => [Plan::Pro],
    'Business' => [Plan::Business],
    'Scale' => [Plan::Scale],
]);

/**
 * Posts a plan the validator accepts. This case used to post 'free', which
 * `Rule::in(['pro','business','scale'])` rejected first — so the 422 it
 * asserted was a validation error and the account-cap guard behind it had no
 * coverage at all.
 */
it('rejects checkout when over the destination plan account limit', function () {
    $space = Space::factory()->create();
    Account::factory()->count(11)->for($space)->create();

    $response = $this->actingAs($space->user)
        ->postJson('/api/subscription/checkout', ['plan' => 'pro'])
        ->assertUnprocessable();

    expect($response->json('message'))->toContain('Disconnect 1 account');
});

/**
 * Guard ORDER, not just presence. Both of these users are over Pro's cap, so if
 * the account-cap guard ran first they would be told to disconnect accounts —
 * advice that is wrong for a gifted user (they are uncapped and entitled to
 * every one) and wrong for an existing subscriber (their answer is to swap
 * plans). Neither assertion fails if the guards merely exist; they fail if the
 * cap guard is ever moved back above them.
 */
it('answers an over-cap user with the real reason, not the account cap', function (callable $arrange, string $expected) {
    $space = Space::factory()->create();
    Account::factory()->count(11)->for($space)->create();
    $arrange($space->user);

    $response = $this->actingAs($space->user)
        ->postJson('/api/subscription/checkout', ['plan' => 'pro'])
        ->assertUnprocessable();

    expect($response->json('message'))
        ->toContain($expected)
        ->not->toContain('Disconnect');
})->with([
    'gifted' => [fn (User $user) => $user->forceFill(['is_gifted' => true])->save(), 'Gifted'],
    'already subscribed' => [fn (User $user) => subscriptionRow($user, []), 'already have a subscription'],
]);

/**
 * An API-only hole: the plan grid is hidden for gifted users, so calling this
 * route directly is the one way they could pay for a plan they already hold.
 */
it('rejects checkout for a gifted user', function () {
    $user = User::factory()->gifted()->create();

    $response = $this->actingAs($user)
        ->postJson('/api/subscription/checkout', ['plan' => 'pro'])
        ->assertUnprocessable();

    expect($response->json('message'))->toContain('Gifted');
});

/**
 * `SubscriptionBuilder::checkout()` verifies nothing and, unlike `create()`,
 * writes no local row — so without this guard a second POST buys a second live
 * Stripe subscription on the same customer, and with a trial attached that is
 * a fresh free fortnight on demand. The grace-period row is the same guard
 * doing its second job: a cancelled-but-unexpired customer belongs on Resume.
 */
it('rejects checkout when a valid subscription already exists', function (array $overrides) {
    $user = User::factory()->create();
    subscriptionRow($user, $overrides);

    $response = $this->actingAs($user)
        ->postJson('/api/subscription/checkout', ['plan' => 'business'])
        ->assertUnprocessable();

    expect($response->json('message'))->toContain('already have a subscription');
})->with([
    'active' => [[]],
    'past due' => [['stripe_status' => 'past_due']],
    'grace period' => [['stripe_status' => 'canceled', 'ends_at' => '+10 days']],
]);

/** Upgrading from the trial is a checkout: the paid plan starts beside it and retires it. */
it('lets a trialist check out to upgrade, with no trial attached', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    subscriptionRow($user, ['stripe_status' => 'trialing', 'trial_ends_at' => now()->addDays(5)]);
    $sessions = captureCheckoutOptions();

    $this->actingAs($user)
        ->postJson('/api/subscription/checkout', ['plan' => 'business'])
        ->assertOk();

    expect($sessions->options['line_items'][0]['price'])->toBe(Plan::Business->priceId())
        ->and($sessions->options['subscription_data']['trial_period_days'] ?? null)->toBeNull();
});

it('rejects checkout for an unknown plan key', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/subscription/checkout', ['plan' => 'enterprise'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('plan');
});

it('returns 422 when the Stripe price for a plan is not configured', function () {
    config(['stripe.prices.scale' => null]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/subscription/checkout', ['plan' => 'scale'])
        ->assertUnprocessable();
});

it('returns 400 when cancelling without a subscription', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/subscription/cancel')
        ->assertBadRequest();
});

it('returns 400 when resuming without a subscription', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/subscription/resume')
        ->assertBadRequest();
});

it('requires auth for subscription endpoints', function () {
    $this->getJson('/api/subscription')->assertUnauthorized();
    $this->postJson('/api/subscription/checkout')->assertUnauthorized();
    $this->postJson('/api/subscription/swap')->assertUnauthorized();
    $this->postJson('/api/subscription/portal')->assertUnauthorized();
    $this->postJson('/api/subscription/cancel')->assertUnauthorized();
    $this->postJson('/api/subscription/resume')->assertUnauthorized();
});
