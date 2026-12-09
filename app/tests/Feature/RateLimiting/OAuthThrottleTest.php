<?php

use App\Models\Space;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Facades\Socialite;

beforeEach(function () {
    Cache::flush();
});

it('throttles google oauth redirect after 10 attempts from the same ip', function () {
    Socialite::fake('google');

    for ($i = 0; $i < 10; $i++) {
        $this->get('/auth/google/redirect')->assertRedirect();
    }

    $this->get('/auth/google/redirect')->assertTooManyRequests();
});

it('throttles authenticated oauth redirect after 20 attempts per user', function () {
    $space = Space::factory()->create();

    for ($i = 0; $i < 20; $i++) {
        $this->actingAs($space->user)
            ->withCookie('space_id', (string) $space->id)
            ->get('/oauth/redirect?social=invalid');
    }

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=invalid')
        ->assertTooManyRequests();
});
