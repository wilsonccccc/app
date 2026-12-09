<?php

use App\Models\User;

it('returns the authenticated user id, name, and email', function () {
    $user = User::factory()->create([
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
    ]);

    $this->actingAs($user)
        ->getJson('/api/session')
        ->assertSuccessful()
        ->assertExactJson([
            'data' => [
                'id' => $user->id,
                'name' => 'Ada Lovelace',
                'email' => 'ada@example.test',
            ],
        ]);
});

it('scopes the session response to the acting user', function () {
    User::factory()->create(['email' => 'first@example.test']);
    $other = User::factory()->create(['email' => 'second@example.test']);

    $this->actingAs($other)
        ->getJson('/api/session')
        ->assertSuccessful()
        ->assertJsonPath('data.email', 'second@example.test');
});

it('requires authentication', function () {
    $this->getJson('/api/session')->assertUnauthorized();
});
