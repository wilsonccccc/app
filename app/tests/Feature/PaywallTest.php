<?php

use App\Enums\OrganizationRole;
use App\Enums\Plan;
use App\Enums\ResendEvent;
use App\Jobs\SendResendEvent;
use App\Mail\Account\VerifyEmailAddress;
use App\Models\Space;
use App\Models\User;
use App\Services\FreeTrial;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Stripe\Checkout\Session;
use Stripe\Customer;
use Stripe\StripeClient;

beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
        'cashier.key' => 'pk_test_paywall',
    ]);
});

/** Someone whose free week is behind them, so the paywall shows plans. */
function paywallUser(array $attributes = []): User
{
    $user = User::factory()->withoutPlan()->trialEnded()->create(['stripe_id' => 'cus_paywall', ...$attributes]);
    Space::factory()->for($user)->create();

    return $user;
}

/**
 * Bind a Stripe client that records the session options instead of calling
 * Stripe. Named apart from SubscriptionTest's helper: Pest declares helpers
 * globally, so two files sharing a name collide.
 */
function paywallSessions(): object
{
    $sessions = new class
    {
        public array $options = [];

        public function create(array $options): Session
        {
            $this->options = $options;

            return Session::constructFrom([
                'object' => 'checkout.session',
                'id' => 'cs_test_paywall',
                'client_secret' => 'cs_test_paywall_secret_abc',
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

it('sends a new signup to the paywall', function () {
    $this->post('/signup', [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'password' => 'password123',
    ])->assertRedirect('/paywall');

    $user = User::query()->where('email', 'ada@example.com')->sole();

    expect($user->onboarded_at)->not->toBeNull()
        ->and($user->currentOrganization()->name)->toBe("Ada Lovelace's Organization");
});

it('lets a verified new owner into the app, with the trial offer over it', function () {
    $user = User::factory()->withoutPlan()->create();
    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/paywall')->assertRedirect(route('posts', ['upgrade' => 'pro']));

    $this->actingAs($user)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('trial_offer.days', FreeTrial::DAYS)
            ->where('trial_offer.plan.key', 'pro')
        );

    expect($user->fresh()->hasUsedTrial())->toBeFalse();
});

it('keeps API calls refused until the trial has started', function () {
    $user = User::factory()->withoutPlan()->create();
    Space::factory()->for($user)->create();
    Laravel\Sanctum\Sanctum::actingAs($user);

    $this->getJson('/api/spaces')->assertStatus(402);
});

it('offers nothing to someone with a plan', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();

    $this->actingAs($user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('trial_offer', null));
});

it('starts the Stripe trial from the offer and goes on into the app', function () {
    Queue::fake();
    $stripe = fakeStripeTrials();
    $user = User::factory()->withoutPlan()->create();

    $this->actingAs($user)
        ->post('/paywall/trial', ['timezone' => 'Europe/Rome'])
        ->assertRedirect(route('posts'))
        ->assertSessionHas('ph_events', fn (array $events) => $events[0]['name'] === 'trial_started');

    $user->refresh();

    expect($stripe->created)->toHaveCount(1)
        ->and($user->subscription('default')->onTrial())->toBeTrue()
        ->and($user->currentOrganization()->timezone)->toBe('Europe/Rome');

    Queue::assertPushed(SendResendEvent::class, fn (SendResendEvent $job) => $job->event === ResendEvent::TrialStarted);

    $this->app['auth']->forgetGuards();
    $this->actingAs($user->fresh())->get('/posts')->assertOk();
});

it('ignores a timezone PHP does not recognise when starting the trial', function () {
    Queue::fake();
    fakeStripeTrials();
    $user = User::factory()->withoutPlan()->create();

    $this->actingAs($user)->post('/paywall/trial', ['timezone' => 'Mars/Olympus_Mons'])->assertRedirect(route('posts'));

    expect($user->currentOrganization()->timezone)->toBe('UTC');
});

it('sends someone back to the offer with a reason when Stripe refuses', function () {
    fakeStripeTrials(fail: true);
    $user = User::factory()->withoutPlan()->create();

    $this->actingAs($user)
        ->from('/posts')
        ->post('/paywall/trial')
        ->assertRedirect('/posts')
        ->assertSessionHas('error');

    expect($user->fresh()->hasUsedTrial())->toBeFalse();
});

it('starts no trial for someone who cannot have one', function (callable $arrange) {
    $stripe = fakeStripeTrials();
    $user = $arrange();

    $this->actingAs($user)->post('/paywall/trial')->assertRedirect();

    expect($stripe->created)->toBe([]);
})->with([
    'unverified' => [fn () => User::factory()->withoutPlan()->unverified()->create()],
    'trial used' => [fn () => User::factory()->withoutPlan()->trialEnded()->create()],
    'legacy Free' => [fn () => User::factory()->create()],
]);

it('sends an unverified new owner to confirm, mailing the link once', function () {
    Mail::fake();
    $user = User::factory()->withoutPlan()->unverified()->create();
    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/paywall')->assertRedirect(route('verification.notice'));
    $this->actingAs($user)->get('/paywall')->assertRedirect(route('verification.notice'));

    Mail::assertQueued(VerifyEmailAddress::class, 1);
    expect($user->fresh()->hasUsedTrial())->toBeFalse();
});

it('skips confirming the email where verification is switched off', function () {
    Queue::fake();
    fakeStripeTrials();
    config(['auth.verify_email_before_trial' => false]);
    $user = User::factory()->withoutPlan()->unverified()->create();

    $this->actingAs($user)->get('/paywall')->assertRedirect(route('posts', ['upgrade' => 'pro']));
    $this->actingAs($user)->post('/paywall/trial')->assertRedirect(route('posts'));

    expect($user->fresh()->subscription('default')->onTrial())->toBeTrue();
});

it('offers the trial once the emailed link is opened', function () {
    Mail::fake();
    $user = User::factory()->withoutPlan()->unverified()->create();
    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/paywall');

    $url = null;
    Mail::assertQueued(VerifyEmailAddress::class, function (VerifyEmailAddress $mail) use (&$url) {
        $url = $mail->content()->with['url'];

        return true;
    });

    $this->actingAs($user)->get($url)->assertRedirect(route('paywall'));
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    $this->actingAs($user->fresh())->get('/paywall')->assertRedirect(route('posts', ['upgrade' => 'pro']));
});

it('tries the confirmation mail again when it could not be sent', function () {
    $user = User::factory()->withoutPlan()->unverified()->create();
    $queue = config('queue.default');
    config(['queue.default' => 'unreachable']);

    expect(fn () => $this->withoutExceptionHandling()->actingAs($user)->get('/paywall'))->toThrow(InvalidArgumentException::class);

    config(['queue.default' => $queue]);
    Mail::fake();
    $this->actingAs($user)->get('/paywall')->assertRedirect(route('verification.notice'));
    Mail::assertQueued(VerifyEmailAddress::class, 1);
});

it('caps how often the link can be resent', function () {
    Mail::fake();
    $user = User::factory()->withoutPlan()->unverified()->create();

    foreach (range(1, 3) as $attempt) {
        $this->actingAs($user)->post('/email/verification-notification')->assertSessionHas('success');
    }

    $this->actingAs($user)->post('/email/verification-notification')->assertSessionHas('error');
    Mail::assertQueued(VerifyEmailAddress::class, 3);
});

it('refuses a verification link that belongs to another account', function () {
    $user = User::factory()->withoutPlan()->unverified()->create();
    $other = User::factory()->withoutPlan()->unverified()->create();
    $url = (new VerifyEmailAddress($other))->content()->with['url'];

    $this->actingAs($user)->get($url)->assertForbidden();
    expect($other->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('resends the link on request and leaves verified users on the paywall path', function () {
    Mail::fake();
    $user = User::factory()->withoutPlan()->unverified()->create();

    $this->actingAs($user)->get('/email/verify')->assertOk()
        ->assertInertia(fn ($page) => $page->component('auth/verify-email')->where('email', $user->email));
    $this->actingAs($user)->post('/email/verification-notification')->assertSessionHas('success');
    Mail::assertQueued(VerifyEmailAddress::class, 1);

    $verified = User::factory()->withoutPlan()->create();
    $this->actingAs($verified)->get('/email/verify')->assertRedirect(route('paywall'));
});

it('shows the plan picker, preselected, once the trial is used', function () {
    $user = paywallUser();

    $this->actingAs($user)->get('/paywall?plan=business')->assertRedirect(route('posts', ['upgrade' => 'business']));

    $this->actingAs($user)
        ->get('/posts?upgrade=business')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('trial_offer', null)
            ->where('plan_picker.required', true)
            ->where('plan_picker.trial_ended', true)
            ->where('plan_picker.stripe_key', 'pk_test_paywall')
            ->has('plan_picker.plans', 3)
            ->where('plan_picker.plans.0.key', 'pro')
        );
});

it('greets a returning customer with plans, not a trial that ended', function () {
    $user = paywallUser(['trial_started_at' => now()->subYear()]);

    $this->actingAs($user)
        ->get('/posts')
        ->assertInertia(fn ($page) => $page->where('plan_picker.trial_ended', false));
});

it('preselects Pro when the requested plan is not for sale', function () {
    $this->actingAs(paywallUser())
        ->get('/paywall?plan=free')
        ->assertRedirect(route('posts', ['upgrade' => 'pro']));
});

it('gives a churned customer plans rather than a free week', function () {
    $user = User::factory()->withoutPlan()->create();
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_churned',
        'stripe_status' => 'canceled',
        'stripe_price' => Plan::Pro->priceId(),
        'quantity' => 1,
        'ends_at' => now()->subMonth(),
    ]);
    Space::factory()->for($user)->create();

    $this->actingAs($user)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('trial_offer', null)
            ->where('plan_picker.required', true)
            ->where('plan_picker.trial_ended', false)
        );
});

it('starts no trial for an invited teammate, who rides the owner plan', function () {
    $owner = User::factory()->gifted()->create();
    $space = Space::factory()->for($owner)->create();
    $member = User::factory()->withoutPlan()->create();
    $space->organization->allMembers()->attach($member->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($member)->get('/paywall')->assertRedirect(route('posts'));

    expect($member->fresh()->trial_started_at)->toBeNull();
});

it('starts no trial for a legacy Free account', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/paywall')->assertRedirect(route('posts'));

    expect($user->fresh()->trial_started_at)->toBeNull();
});

it('offers a trialist the plan picker to open on demand', function () {
    $user = User::factory()->withoutPlan()->onFreeTrial()->create();
    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/paywall?plan=business')->assertRedirect(route('posts', ['upgrade' => 'business']));

    $this->actingAs($user)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('plan_picker.required', false)
            ->where('plan_picker.trial_ended', false)
        );
});

it('offers no plan picker to a paying customer', function () {
    $user = User::factory()->create();
    $user->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_paying', 'stripe_status' => 'active',
        'stripe_price' => Plan::Pro->priceId(), 'quantity' => 1,
    ]);
    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/posts')->assertOk()
        ->assertInertia(fn ($page) => $page->where('plan_picker', null));
});

it('lets a user with a plan through', function () {
    $user = User::factory()->create();
    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/paywall')->assertRedirect(route('posts'));
});

it('lets someone without a plan look but not act', function () {
    $user = paywallUser();
    $space = $user->spaces()->first();

    $this->actingAs($user)->get('/posts')->assertOk();
    $this->actingAs($user)
        ->put("/spaces/{$space->id}", ['name' => 'Renamed'])
        ->assertRedirect(route('paywall'));
    expect($space->fresh()->name)->not->toBe('Renamed');
    $this->actingAs($user)->deleteJson("/spaces/{$space->id}")->assertStatus(402);
});

it('opens an embedded checkout session for the chosen plan', function () {
    $sessions = paywallSessions();

    $this->actingAs(paywallUser())
        ->postJson('/paywall/session', ['plan' => 'pro', 'timezone' => 'Europe/Rome'])
        ->assertOk()
        ->assertExactJson(['client_secret' => 'cs_test_paywall_secret_abc']);

    expect($sessions->options['ui_mode'])->toBe('custom')
        ->and($sessions->options['mode'])->toBe('subscription')
        ->and($sessions->options['line_items'][0]['price'])->toBe('price_pro_test')
        ->and($sessions->options)->not->toHaveKey('subscription_data.trial_period_days')
        ->and($sessions->options['return_url'])->toBe(route('subscription.complete').'?source=paywall&session_id={CHECKOUT_SESSION_ID}')
        ->and($sessions->options)->not->toHaveKeys(['success_url', 'cancel_url']);
});

it('attaches no trial to any checkout once the free week is used', function (string $plan) {
    $sessions = paywallSessions();

    $this->actingAs(paywallUser())
        ->postJson('/paywall/session', ['plan' => $plan, 'timezone' => 'Europe/Rome'])
        ->assertOk();

    expect($sessions->options['line_items'][0]['price'])->toBe("price_{$plan}_test")
        ->and($sessions->options)->not->toHaveKey('subscription_data.trial_period_days');
})->with(['pro', 'business']);

it('refuses a second subscription', function () {
    paywallSessions();
    $user = paywallUser();
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_paywall',
        'stripe_status' => 'active',
        'stripe_price' => Plan::Pro->priceId(),
        'quantity' => 1,
    ]);

    $this->actingAs($user)
        ->postJson('/paywall/session', ['plan' => 'business', 'timezone' => 'UTC'])
        ->assertStatus(422);
});

it('validates the plan and timezone', function () {
    $this->actingAs(paywallUser())
        ->postJson('/paywall/session', ['plan' => 'free', 'timezone' => 'Mars/Olympus'])
        ->assertJsonValidationErrors(['plan', 'timezone']);
});

it('adopts the detected timezone for the organization', function () {
    paywallSessions();
    $user = paywallUser();

    $this->actingAs($user)
        ->postJson('/paywall/session', ['plan' => 'pro', 'timezone' => 'Asia/Makassar'])
        ->assertOk();

    expect($user->currentOrganization()->timezone)->toBe('Asia/Makassar');
});

it('keeps a timezone the organization already chose', function () {
    paywallSessions();
    $user = paywallUser();
    $user->currentOrganization()->update(['timezone' => 'Europe/Rome']);

    $this->actingAs($user)
        ->postJson('/paywall/session', ['plan' => 'pro', 'timezone' => 'Asia/Tokyo'])
        ->assertOk();

    expect($user->currentOrganization()->timezone)->toBe('Europe/Rome');
});

it('continues into the app after a paywall checkout', function () {
    $user = paywallUser();

    $this->actingAs($user)
        ->get('/subscription/complete?source=paywall')
        ->assertRedirect(route('posts'));
});
