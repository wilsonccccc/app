<?php

use App\Enums\OrganizationRole;
use App\Enums\Plan;
use App\Models\Space;
use App\Models\User;
use App\Services\AccountQuota;
use Illuminate\Support\Facades\Event;
use Laravel\Cashier\Events\WebhookHandled;
use Stripe\Checkout\Session;
use Stripe\StripeClient;

/**
 * The two writers of the once-ever trial latch, and the only two places a
 * converted checkout is mirrored locally: the browser's return trip through
 * CheckoutCompleteController, and Cashier's WebhookHandled event. They are
 * deliberately redundant — Stripe webhook delivery is best-effort and we run no
 * telemetry over it — so the file tests them together, including the crossover
 * case where both run and must agree on a single stamp.
 *
 * Nothing here talks to Stripe. The checkout session is built from a literal
 * payload and the client is swapped in the container, because Cashier resolves
 * it with app(StripeClient::class) rather than constructing it directly.
 */

/**
 * A Checkout session as the API returns one. Nested arrays carrying an `object`
 * key come back as the typed Stripe classes the controller checks against, so
 * `subscription` really is a Stripe\Subscription here and not a bag of values.
 */
function stripeCheckoutSession(array $subscription = [], array $overrides = []): Session
{
    return Session::constructFrom(array_merge([
        'object' => 'checkout.session',
        'id' => 'cs_test_123',
        'customer' => 'cus_test_123',
        'subscription' => array_merge([
            'object' => 'subscription',
            'id' => 'sub_test_123',
            'status' => 'trialing',
            'metadata' => ['type' => 'default'],
            'trial_start' => now()->getTimestamp(),
            'trial_end' => now()->addDays(14)->getTimestamp(),
            'cancel_at' => null,
            'canceled_at' => null,
            'items' => [
                'object' => 'list',
                'data' => [[
                    'object' => 'subscription_item',
                    'id' => 'si_test_123',
                    'quantity' => 1,
                    'price' => [
                        'object' => 'price',
                        'id' => 'price_pro_test',
                        'product' => 'prod_pro_test',
                    ],
                ]],
            ],
        ], $subscription),
    ], $overrides));
}

/**
 * Stand in for the Stripe client so `checkout->sessions->retrieve()` answers
 * from the fixture. A bare object is enough: the container binding is never
 * type-checked, and the controller touches exactly one method on the client.
 */
function fakeStripeCheckoutRetrieval(Session $session): void
{
    $sessions = new class($session)
    {
        public function __construct(private Session $session) {}

        public function retrieve(string $id, array $params = [], array $options = []): Session
        {
            return $this->session;
        }
    };

    $checkout = new stdClass;
    $checkout->sessions = $sessions;

    $client = new stdClass;
    $client->checkout = $checkout;

    app()->bind(StripeClient::class, fn () => $client);
}

/**
 * The webhook payload Cashier hands its listeners, trimmed to the keys the
 * latch reads.
 */
function dispatchStripeWebhook(array $object, string $type = 'customer.subscription.created'): void
{
    Event::dispatch(new WebhookHandled([
        'type' => $type,
        'data' => ['object' => $object],
    ]));
}

function checkoutReturn(User $user): Illuminate\Testing\TestResponse
{
    return test()->actingAs($user)->get('/subscription/complete?session_id=cs_test_123');
}

it('sends a guest to sign in', function () {
    $this->get('/subscription/complete?session_id=cs_test_123')
        ->assertRedirect('/signin');
});

/**
 * The security check. A session id rides back in a URL the customer can keep,
 * replay or hand to someone else, so a session belonging to another Stripe
 * customer must mirror nothing at all onto the account holding the cookie.
 */
it('mirrors nothing when the session belongs to another customer', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession(overrides: ['customer' => 'cus_someone_else']));

    checkoutReturn($user)->assertRedirect(route('settings.subscription').'?checkout=success');

    expect($user->subscriptions()->count())->toBe(0)
        ->and($user->refresh()->trial_started_at)->toBeNull();
});

/**
 * The items are the whole reason this sync exists rather than leaving the row
 * to the webhook: Cashier's handler skips its entire body once a row with the
 * subscription's stripe_id exists, so a parent written here without items would
 * stay without them, and currentPeriodEnd() returns null on an empty item set —
 * which cancel() then writes straight into ends_at.
 */
it('writes the subscription and its items', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession());

    checkoutReturn($user)->assertRedirect(route('settings.subscription').'?checkout=success');

    $local = $user->subscriptions()->sole();

    expect($local->type)->toBe('default')
        ->and($local->stripe_id)->toBe('sub_test_123')
        ->and($local->stripe_status)->toBe('trialing')
        ->and($local->stripe_price)->toBe('price_pro_test')
        ->and($local->quantity)->toBe(1)
        ->and($local->trial_ends_at)->not->toBeNull()
        ->and($local->ends_at)->toBeNull();

    $this->assertDatabaseHas('subscription_items', [
        'subscription_id' => $local->id,
        'stripe_id' => 'si_test_123',
        'stripe_product' => 'prod_pro_test',
        'stripe_price' => 'price_pro_test',
        'quantity' => 1,
    ]);
});

it('consumes rollout grandfathering when checkout activates paid access', function () {
    config(['stripe.prices.pro' => 'price_pro_test']);

    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    $space = Space::factory()->for($user)->create();
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, [
        'joined_at' => now(),
        'free_plan_grandfathered_at' => now(),
    ]);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession());

    checkoutReturn($user)->assertRedirect(route('settings.subscription').'?checkout=success');

    $membership = $space->organization->allMembers()->firstOrFail()->pivot;
    expect($membership->free_plan_grandfathered_at)->toBeNull()
        ->and($membership->quota_suspended_at)->toBeNull();
});

it('retires legacy Free on checkout even when no live webhook arrives', function (string $status) {
    config(['stripe.prices.pro' => 'price_pro_test']);
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession([
        'status' => $status,
        'trial_end' => $status === 'trialing' ? now()->addDays(14)->getTimestamp() : null,
    ]));

    checkoutReturn($user);

    expect($user->fresh()->hasLegacyFreePlan())->toBeFalse();

    $user->subscriptions()->sole()->update([
        'stripe_status' => 'canceled',
        'trial_ends_at' => null,
        'ends_at' => now()->subSecond(),
    ]);

    expect(app(AccountQuota::class)->currentPlan($user->fresh()))->toBe(Plan::None);
})->with(['active', 'trialing']);

it('gives a former team member a usable owned workspace after checkout', function (bool $suspended) {
    config(['stripe.prices.pro' => 'price_pro_test']);
    $owner = User::factory()->gifted()->create();
    $shared = Space::factory()->for($owner)->create();
    $user = User::factory()->withoutPlan()->trialEnded()->create(['stripe_id' => 'cus_test_123']);
    $shared->organization->allMembers()->attach($user->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
        'quota_suspended_at' => $suspended ? now() : null,
    ]);
    if (! $suspended) {
        $shared->organization->allMembers()->detach($user->id);
    }
    $organization = $user->currentOrganization();
    $organization->update(['name' => 'My Business', 'timezone' => 'Europe/Malta']);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession());

    $this->actingAs($user)->get('/paywall')->assertRedirect(route('posts', ['upgrade' => 'pro']));
    $this->get('/subscription/complete?source=paywall&session_id=cs_test_123')
        ->assertRedirect(route('posts'));

    $this->app['auth']->forgetGuards();
    $this->actingAs($user->fresh())->get('/posts')->assertOk();

    checkoutReturn($user->fresh());
    dispatchStripeWebhook(['customer' => 'cus_test_123']);
    dispatchStripeWebhook(['customer' => 'cus_test_123'], 'customer.subscription.updated');

    $personal = $user->spaces()->sole();
    expect($personal->name)->toBe('Personal Space')
        ->and($personal->organization_id)->toBe($organization->id)
        ->and($organization->fresh()->name)->toBe('My Business')
        ->and($organization->fresh()->timezone)->toBe('Europe/Malta')
        ->and($user->organizations()->count())->toBe(1);

    if ($suspended) {
        expect($shared->organization->allMembers()->sole()->pivot->quota_suspended_at)->not->toBeNull();
    }
})->with(['removed' => false, 'suspended' => true]);

it('does not grant paid activation for an unusable checkout subscription', function (string $status) {
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession([
        'status' => $status,
        'trial_start' => null,
        'trial_end' => null,
        'canceled_at' => $status === 'canceled' ? now()->subDay()->getTimestamp() : null,
    ]));

    checkoutReturn($user);

    expect($user->fresh()->hasLegacyFreePlan())->toBeTrue()
        ->and($user->spaces()->count())->toBe(0)
        ->and($user->organizations()->count())->toBe(0);
})->with(['incomplete', 'unpaid', 'canceled']);

it('preserves an existing owned workspace on checkout activation', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    $space = Space::factory()->for($user)->create(['name' => 'Existing Brand']);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession());

    checkoutReturn($user);
    checkoutReturn($user->fresh());

    expect($user->spaces()->sole()->id)->toBe($space->id)
        ->and($space->fresh()->name)->toBe('Existing Brand');
});

/** Nothing is authoritative here, so a second landing must change nothing. */
it('is idempotent across repeated landings', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession());

    checkoutReturn($user);
    checkoutReturn($user);

    expect($user->subscriptions()->count())->toBe(1)
        ->and($user->subscriptions()->sole()->items()->count())->toBe(1);
});

/**
 * Decision 3's latch, written here as well as in the listener below. If the
 * customer.subscription.created webhook never arrives — an empty
 * STRIPE_WEBHOOK_SECRET is enough, and no telemetry would tell us — this is the
 * only record that the customer ever had their one trial.
 */
it('stamps the once-ever trial latch', function () {
    $trialStart = now()->subMinutes(5);
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession(['trial_start' => $trialStart->getTimestamp()]));

    checkoutReturn($user);

    expect($user->refresh()->trial_started_at?->getTimestamp())->toBe($trialStart->getTimestamp());
});

it('stamps nothing when the checkout carried no trial', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession([
        'status' => 'active',
        'trial_start' => null,
        'trial_end' => null,
    ]));

    checkoutReturn($user);

    expect($user->subscriptions()->sole()->trial_ends_at)->toBeNull()
        ->and($user->refresh()->trial_started_at)->toBeNull();
});

it('leaves an older trial stamp where it is', function () {
    $stamped = now()->subYear()->startOfSecond();
    $user = User::factory()->create(['stripe_id' => 'cus_test_123', 'trial_started_at' => $stamped]);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession());

    checkoutReturn($user);

    expect($user->refresh()->trial_started_at->getTimestamp())->toBe($stamped->getTimestamp());
});

it('latches the trial when the subscription webhook lands', function () {
    $trialStart = now()->subMinutes(5);
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);

    dispatchStripeWebhook([
        'id' => 'sub_test_123',
        'customer' => 'cus_test_123',
        'trial_start' => $trialStart->getTimestamp(),
        'trial_end' => now()->addDays(14)->getTimestamp(),
    ]);

    expect($user->refresh()->trial_started_at?->getTimestamp())->toBe($trialStart->getTimestamp());
});

/**
 * Every paying customer's subscription arrives through the same event, and most
 * of them never trialled — a payload without trial_end has to leave the latch
 * alone or the next upgrade path would be quoted at full price for no reason.
 */
it('latches nothing for a subscription without a trial', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);

    dispatchStripeWebhook([
        'id' => 'sub_test_123',
        'customer' => 'cus_test_123',
    ]);

    expect($user->refresh()->trial_started_at)->toBeNull();
});

/**
 * Stripe redelivers, and customer.subscription.updated fires for the rest of
 * the trial's life. The stamp records when the trial started, so the first
 * write is the only one that may land.
 */
it('does not move a stamp a later webhook disagrees with', function () {
    $trialStart = now()->subDays(3);
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);

    dispatchStripeWebhook([
        'id' => 'sub_test_123',
        'customer' => 'cus_test_123',
        'trial_start' => $trialStart->getTimestamp(),
        'trial_end' => now()->addDays(11)->getTimestamp(),
    ]);

    dispatchStripeWebhook([
        'id' => 'sub_test_123',
        'customer' => 'cus_test_123',
        'trial_start' => now()->getTimestamp(),
        'trial_end' => now()->addDays(14)->getTimestamp(),
    ], 'customer.subscription.updated');

    expect($user->refresh()->trial_started_at->getTimestamp())->toBe($trialStart->getTimestamp());
});

/**
 * The crossover the redundancy is for: both writers run, in whichever order the
 * race resolves, and the customer ends up with exactly one stamp.
 */
it('agrees with the webhook when both writers run', function () {
    $trialStart = now()->subMinutes(5);
    $user = User::factory()->create(['stripe_id' => 'cus_test_123']);
    fakeStripeCheckoutRetrieval(stripeCheckoutSession(['trial_start' => $trialStart->getTimestamp()]));

    checkoutReturn($user);

    dispatchStripeWebhook([
        'id' => 'sub_test_123',
        'customer' => 'cus_test_123',
        'trial_start' => now()->getTimestamp(),
        'trial_end' => now()->addDays(14)->getTimestamp(),
    ]);

    expect($user->refresh()->trial_started_at->getTimestamp())->toBe($trialStart->getTimestamp());
});
