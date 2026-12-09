<?php

use App\Enums\Plan;

uses(Tests\TestCase::class);

beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
    ]);
});

it('exposes the correct account limit per plan', function () {
    expect(Plan::Free->accountLimit())->toBe(2);
    expect(Plan::Pro->accountLimit())->toBe(10);
    expect(Plan::Business->accountLimit())->toBe(100);
    expect(Plan::Scale->accountLimit())->toBe(300);
});

it('exposes the correct monthly price per plan', function () {
    expect(Plan::Free->monthlyPriceCents())->toBe(0);
    expect(Plan::Pro->monthlyPriceCents())->toBe(1900);
    expect(Plan::Business->monthlyPriceCents())->toBe(7900);
    expect(Plan::Scale->monthlyPriceCents())->toBe(17900);
});

it('caps the Free plan at 15 posts per month and leaves paid plans unlimited', function () {
    expect(Plan::Free->monthlyPostLimit())->toBe(15);
    expect(Plan::Pro->monthlyPostLimit())->toBeNull();
    expect(Plan::Business->monthlyPostLimit())->toBeNull();
    expect(Plan::Scale->monthlyPostLimit())->toBeNull();
});

it('resolves price IDs from config for paid plans', function () {
    expect(Plan::Pro->priceId())->toBe('price_pro_test');
    expect(Plan::Business->priceId())->toBe('price_business_test');
    expect(Plan::Scale->priceId())->toBe('price_scale_test');
    expect(Plan::Free->priceId())->toBeNull();
});

it('reverse-lookups a plan from a Stripe price ID', function () {
    expect(Plan::fromStripePrice('price_pro_test'))->toBe(Plan::Pro);
    expect(Plan::fromStripePrice('price_business_test'))->toBe(Plan::Business);
    expect(Plan::fromStripePrice('price_scale_test'))->toBe(Plan::Scale);
});

it('falls back to Free for unknown or missing price IDs', function () {
    expect(Plan::fromStripePrice(null))->toBe(Plan::Free);
    expect(Plan::fromStripePrice(''))->toBe(Plan::Free);
    expect(Plan::fromStripePrice('price_unknown'))->toBe(Plan::Free);
});

it('flags paid plans correctly', function () {
    expect(Plan::Free->isPaid())->toBeFalse();
    expect(Plan::Pro->isPaid())->toBeTrue();
    expect(Plan::Business->isPaid())->toBeTrue();
    expect(Plan::Scale->isPaid())->toBeTrue();
});

it('offers a trial only on Pro', function () {
    expect(Plan::Free->offersTrial())->toBeFalse()
        ->and(Plan::Pro->offersTrial())->toBeTrue()
        ->and(Plan::Business->offersTrial())->toBeFalse()
        ->and(Plan::Scale->offersTrial())->toBeFalse();
});

it('returns the full catalog with all four tiers', function () {
    $catalog = Plan::catalog();

    expect($catalog)->toHaveCount(4);
    expect(array_column($catalog, 'key'))->toBe(['free', 'pro', 'business', 'scale']);
    expect($catalog[1])->toBe([
        'key' => 'pro',
        'label' => 'Pro',
        'account_limit' => 10,
        'monthly_price_cents' => 1900,
        'monthly_post_limit' => null,
        'team_member_limit' => null,
        'trial_available' => true,
    ]);
    expect($catalog[0]['monthly_post_limit'])->toBe(15);
    expect(array_column($catalog, 'trial_available', 'key'))->toBe([
        'free' => false,
        'pro' => true,
        'business' => false,
        'scale' => false,
    ]);
});
