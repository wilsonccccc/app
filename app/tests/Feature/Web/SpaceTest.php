<?php

use App\Enums\OrganizationRole;
use App\Models\Space;
use App\Models\User;

it('renders space settings on the settings page', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/settings/space')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/space')
            ->has('space')
            ->where('space.id', $space->id)
            ->where('space.name', $space->name)
            ->where('can_delete_space', false)
            ->missing('tokens')
        );
});

it('shows delete only when the owner has another space', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    Space::factory()->for($user)->create();

    $this->actingAs($user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/settings/space')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->where('can_delete_space', true));
});

it('updates a space via web', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->put("/spaces/{$space->id}", ['name' => 'Updated'])
        ->assertRedirect();

    expect($space->fresh()->name)->toBe('Updated');
});

it('lets managers update general space settings and keeps creators out', function () {
    $space = Space::factory()->create();
    $manager = User::factory()->create();
    $creator = User::factory()->create();
    $space->members()->attach($manager->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
    ]);
    $space->members()->attach($creator->id, [
        'permissions' => OrganizationRole::Creator->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($manager)
        ->put("/spaces/{$space->id}", ['name' => 'Managed'])
        ->assertRedirect();

    expect($space->fresh()->name)->toBe('Managed');

    $this->actingAs($creator)
        ->put("/spaces/{$space->id}", ['name' => 'Creator edit'])
        ->assertForbidden();

    expect($space->fresh()->name)->toBe('Managed');
});

it('validates name when updating via web', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->put("/spaces/{$space->id}", ['name' => ''])
        ->assertSessionHasErrors('name');
});

it('deletes a space via web and redirects to posts', function () {
    $user = User::factory()->create();
    Space::factory()->count(2)->for($user)->create();
    $space = $user->spaces()->first();

    $this->actingAs($user)
        ->delete("/spaces/{$space->id}")
        ->assertRedirect(route('posts'));

    $this->assertSoftDeleted('spaces', ['id' => $space->id]);
});

it('cannot delete the last space via web', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->delete("/spaces/{$space->id}")
        ->assertForbidden();
});

it('returns 403 when deleting another user space via web', function () {
    $space = Space::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($other)
        ->delete("/spaces/{$space->id}")
        ->assertForbidden();
});

it('creates a space via web and flashes new_space_id', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/spaces', ['name' => 'New Space'])
        ->assertRedirect()
        ->assertSessionHas('new_space_id');

    $this->assertDatabaseHas('spaces', ['name' => 'New Space', 'user_id' => $user->id]);
});

it('validates name when creating via web', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/spaces', ['name' => ''])
        ->assertSessionHasErrors('name');
});
