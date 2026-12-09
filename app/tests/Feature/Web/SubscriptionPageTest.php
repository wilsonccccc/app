<?php

use App\Enums\Plan;
use App\Models\Space;
use App\Models\User;

beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
        // Pinned like the prices above, so the advertised length is the one
        // this file asserts and not whatever the developer's .env says.
    ]);
});

it('renders the subscription page for an unsubscribed user', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->get('/settings/subscription')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/subscription')
            ->where('subscription.subscribed', false)
            ->where('subscription.is_gifted', false)
            ->where('subscription.on_grace_period', false)
            ->where('subscription.plan', 'free')
            ->where('subscription.accounts_used', 0)
            ->where('subscription.max_connectable_accounts', 2)
            ->where('subscription.posts_used_this_month', 0)
            ->where('subscription.monthly_post_limit', 15)
            ->where('subscription.on_trial', false)
            ->where('subscription.trial_ends_at', null)
            ->where('subscription.has_payment_method', false)
            ->where('subscription.past_due', false)
            ->has('subscription.plans', 4)
        );
});

/**
 * The date is what the current-plan block prints, so it has to survive the trip
 * through the Inertia prop as something the page can format — Decision 5 left
 * no countdown anywhere else to fall back on.
 */
it('renders trial state for a trialing user', function () {
    $user = User::factory()->create();
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_'.uniqid(),
        'stripe_status' => 'trialing',
        'stripe_price' => Plan::Pro->priceId(),
        'trial_ends_at' => now()->addDays(14),
        'quantity' => 1,
    ]);

    $this->actingAs($user)
        ->get('/settings/subscription')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/subscription')
            ->where('subscription.subscribed', true)
            ->where('subscription.plan', 'pro')
            ->where('subscription.on_trial', true)
            ->whereNot('subscription.trial_ends_at', null)
            ->where('subscription.past_due', false)
        );
});

it('renders the subscription page for a gifted user', function () {
    $user = User::factory()->gifted()->create();

    $this->actingAs($user)
        ->get('/settings/subscription')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/subscription')
            ->where('subscription.is_gifted', true)
        );
});

it('renders the cardless trial with the card still to add', function () {
    $user = User::factory()->withoutPlan()->onFreeTrial()->create();

    $this->actingAs($user)
        ->get('/settings/subscription')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('subscription.plan', 'pro')
            ->where('subscription.subscribed', true)
            ->where('subscription.on_trial', true)
            ->where('subscription.has_payment_method', false)
        );
});

it('requires authentication', function () {
    $this->get('/settings/subscription')->assertRedirect('/signin');
});
