<?php

use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\AccountQuota;
use App\Services\FreeTrial;

beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
    ]);
});

it('returns false for hasGiftedPlan when not gifted', function () {
    $user = User::factory()->create();

    expect($user->hasGiftedPlan())->toBeFalse();
});

it('returns true for hasGiftedPlan when is_gifted is set', function () {
    $user = User::factory()->gifted()->create();

    expect($user->hasGiftedPlan())->toBeTrue();
});

it('gifted user has unlimited connected accounts at no cost', function () {
    $user = User::factory()->gifted()->create();
    $space = Space::factory()->for($user)->create();
    $quota = app(AccountQuota::class);

    Account::factory()->count(10)->for($space)->create();

    expect($quota->canConnectAccount($user))->toBeTrue();
    expect($quota->maxConnectableAccounts($user))->toBeNull();
    expect($quota->requiresUpgradeToConnect($user))->toBeFalse();
});

it('subscription api returns is_gifted flag for gifted user', function () {
    $user = User::factory()->gifted()->create();

    $this->actingAs($user)
        ->getJson('/api/subscription')
        ->assertOk()
        ->assertJson([
            'subscribed' => false,
            'is_gifted' => true,
        ]);
});

it('subscription api returns is_gifted false for regular user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/api/subscription')
        ->assertOk()
        ->assertJson([
            'subscribed' => false,
            'is_gifted' => false,
        ]);
});

it('offers a gifted user no free trial', function () {
    $user = User::factory()->gifted()->create();

    expect(app(FreeTrial::class)->eligible($user))->toBeFalse();
});

/**
 * The plan grid is hidden for gifted users, so this is reachable only by calling
 * the API directly — which is exactly why it needs a guard: without one they can
 * buy a plan they already hold for nothing.
 *
 * Aborting here also keeps the test off Stripe. Nothing in the suite may reach
 * `newSubscription()->checkout()`, which makes a live call.
 */
it('refuses checkout for a gifted user', function () {
    $user = User::factory()->gifted()->create();

    $this->actingAs($user)
        ->postJson('/api/subscription/checkout', ['plan' => 'pro'])
        ->assertUnprocessable()
        ->assertJsonFragment(['message' => 'Gifted users do not need a paid plan.']);
});
