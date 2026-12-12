<?php

use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Cache::flush();
});

it('does not let one throttled route use up the limit of another', function () {
    $user = User::factory()->unverified()->create();

    for ($i = 0; $i < 6; $i++) {
        $this->actingAs($user)->post('/tour/seen');
    }

    $this->actingAs($user)->post('/tour/seen')->assertTooManyRequests();

    expect($this->actingAs($user)->post('/email/verification-notification')->status())->not->toBe(429);
});

it('does not let a guest viewing reports use up the cli token limit', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->get('/r/not-a-real-token');
    }

    expect($this->postJson('/cli/token')->status())->not->toBe(429);
});

it('gives every inline throttle a name of its own', function () {
    $names = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn (RoutingRoute $route) => $route->gatherMiddleware())
        ->filter(fn ($middleware) => is_string($middleware) && preg_match('/^throttle:\d/', $middleware))
        ->map(fn (string $middleware) => explode(',', $middleware)[2] ?? null);

    expect($names)->not->toBeEmpty()
        ->and($names->contains(null))->toBeFalse()
        ->and($names->duplicates())->toBeEmpty();
});
