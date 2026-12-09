<?php

use App\Enums\Plan;
use App\Services\FreeTrial;

it('serves the public paid plan catalog without authentication or private billing data', function () {
    $plans = array_values(array_filter(
        Plan::catalog(),
        fn (array $plan): bool => Plan::from($plan['key'])->isPaid(),
    ));

    $response = $this->getJson(route('api.pricing'))
        ->assertOk()
        ->assertExactJson(['currency' => 'USD', 'trial_days' => FreeTrial::DAYS, 'plans' => $plans])
        ->assertCookieMissing(config('session.cookie'));

    expect($response->headers->get('Cache-Control'))
        ->toContain('public', 'max-age=300', 's-maxage=300');
    expect(array_column($response->json('plans'), 'key'))->toBe(['pro', 'business', 'scale']);
});

it('publishes the free trial length the app grants', function () {
    $this->getJson(route('api.pricing'))
        ->assertOk()
        ->assertJsonPath('trial_days', 7);
});
