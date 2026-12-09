<?php

use App\Models\Space;
use App\Models\User;

it('lists only the authenticated user spaces', function () {
    $user = User::factory()->create();
    $spaces = Space::factory()->count(3)->for($user)->create();
    Space::factory()->count(2)->create(); // other user's spaces

    $response = $this->actingAs($user)
        ->getJson('/api/spaces')
        ->assertSuccessful();

    expect($response->json('data.*.id'))->toEqualCanonicalizing($spaces->modelKeys());
});

it('includes member-of spaces in the index', function () {
    $user = User::factory()->create();
    $ownSpace = Space::factory()->for($user)->create();
    Space::factory()->create(); // inaccessible even though another space is shared
    $otherSpace = Space::factory()->create();
    $otherSpace->members()->attach($user->id, ['joined_at' => now()]);

    $response = $this->actingAs($user)
        ->getJson('/api/spaces')
        ->assertSuccessful();

    expect($response->json('data.*.id'))->toEqualCanonicalizing([$ownSpace->id, $otherSpace->id]);
});

it('member can view a space they are a member of', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['joined_at' => now()]);

    $this->actingAs($member)
        ->getJson("/api/spaces/{$space->id}")
        ->assertSuccessful();
});

it('member cannot update the space', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['joined_at' => now()]);

    $this->actingAs($member)
        ->putJson("/api/spaces/{$space->id}", ['name' => 'Hacked'])
        ->assertForbidden();
});

it('member cannot delete the space', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['joined_at' => now()]);

    $this->actingAs($member)
        ->deleteJson("/api/spaces/{$space->id}")
        ->assertForbidden();
});

it('shows a space', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}")
        ->assertSuccessful()
        ->assertJsonFragment(['name' => $space->name]);
});

it('returns 403 when showing another user space', function () {
    $space = Space::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->getJson("/api/spaces/{$space->id}")
        ->assertForbidden();
});

it('creates a space', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/spaces', ['name' => 'My Space'])
        ->assertCreated()
        ->assertJsonFragment(['name' => 'My Space']);

    $this->assertDatabaseHas('spaces', [
        'name' => 'My Space',
        'user_id' => $user->id,
    ]);
});

it('validates name is required when creating', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/spaces', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

it('updates a space', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}", ['name' => 'Updated'])
        ->assertSuccessful()
        ->assertJsonFragment(['name' => 'Updated']);
});

it('returns 403 when updating another user space', function () {
    $space = Space::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->putJson("/api/spaces/{$space->id}", ['name' => 'Hacked'])
        ->assertForbidden();
});

it('deletes a space', function () {
    $user = User::factory()->create();
    Space::factory()->count(2)->for($user)->create();
    $space = $user->spaces()->first();

    $this->actingAs($user)
        ->deleteJson("/api/spaces/{$space->id}")
        ->assertNoContent();

    $this->assertSoftDeleted('spaces', ['id' => $space->id]);
});

it('cannot delete the last space', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}")
        ->assertForbidden();
});

it('returns 403 when deleting another user space', function () {
    $space = Space::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->deleteJson("/api/spaces/{$space->id}")
        ->assertForbidden();
});

it('returns 401 for unauthenticated requests', function () {
    $this->getJson('/api/spaces')->assertUnauthorized();
    $this->postJson('/api/spaces')->assertUnauthorized();
});
