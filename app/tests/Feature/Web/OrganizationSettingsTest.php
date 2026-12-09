<?php

use App\Enums\OrganizationRole;
use App\Models\Space;
use App\Models\User;

/**
 * The organization page and its two tabs. The team used to be a page of its own
 * at /settings/team; both tabs now answer for the organization holding the
 * current space, so which one a viewer gets depends on what they may do to it.
 */
it('keeps the old team URL working', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/settings/team')
        ->assertRedirect('/settings/organization/team');
});

it('shows the owner both tabs', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/settings/organization')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('settings/organization')
            ->where('can_manage_organization', true)
            ->where('can_view_members', true)
            ->etc());
});

/**
 * A manager does not own the organization they work in, so the brand tab has
 * nothing for them — but the team tab does, which is friendlier than a 403 on
 * the page the account menu points at.
 */
it('sends a manager who does not own the organization to the team tab', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/settings/organization')
        ->assertRedirect('/settings/organization/team');

    $this->actingAs($member)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/settings/organization/team')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('settings/team')
            ->where('can_manage_organization', false)
            ->where('can_view_members', true)
            ->etc());
});

it('keeps content roles out of team management', function () {
    $space = Space::factory()->create();
    $creator = User::factory()->create();
    $space->members()->attach($creator->id, [
        'permissions' => OrganizationRole::Creator->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($creator)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/settings/organization')
        ->assertRedirect('/posts');

    $this->actingAs($creator)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/settings/organization/team')
        ->assertForbidden();
});

/**
 * The brand writes resolve the organization the same way the form did, so a
 * member cannot save one organization's brand onto another's — which is what
 * reading it off the viewer's own organization would have done.
 */
it('refuses a brand save from someone who does not own the organization', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => ['manage_team'], 'joined_at' => now()]);

    $this->actingAs($member)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->put('/settings/organization', ['name' => 'Not Mine'])
        ->assertForbidden();

    expect($space->organization->fresh()->name)->not->toBe('Not Mine');
});
