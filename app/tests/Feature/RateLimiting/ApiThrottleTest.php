<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
});

it('allows 120 api requests per user before throttling and isolates other users', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    for ($i = 0; $i < 120; $i++) {
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/spaces')
            ->assertSuccessful();
    }

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/spaces')
        ->assertTooManyRequests();

    $this->actingAs($otherUser, 'sanctum')
        ->getJson('/api/spaces')
        ->assertSuccessful();
});
