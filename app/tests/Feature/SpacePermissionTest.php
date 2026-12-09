<?php

use App\Enums\SpacePermission;
use App\Models\Organization;
use App\Models\Space;
use App\Models\User;

it('grants owners every permission', function () {
    $space = Space::factory()->create();

    expect($space->permissionsFor($space->user))->toBe(SpacePermission::all());
    expect($space->hasPermission($space->user, SpacePermission::ManageTeam))->toBeTrue();
    expect($space->canManageContentBy($space->user))->toBeTrue();
    expect($space->isReadOnlyBy($space->user))->toBeFalse();
});

it('returns the stored permissions for a member', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, [
        'permissions' => ['create_posts'],
        'joined_at' => now(),
    ]);

    $fresh = $space->fresh();

    expect($fresh->hasPermission($member, SpacePermission::CreatePosts))->toBeTrue();
    expect($fresh->hasPermission($member, SpacePermission::PublishPosts))->toBeFalse();
    expect($fresh->canManageContentBy($member))->toBeTrue();
});

it('treats a member with no permissions as read-only', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    $fresh = $space->fresh();

    expect($fresh->permissionsFor($member))->toBe([]);
    expect($fresh->isReadOnlyBy($member))->toBeTrue();
    expect($fresh->canManageContentBy($member))->toBeFalse();
});

it('returns no permissions for a non-member', function () {
    $space = Space::factory()->create();
    $stranger = User::factory()->create();

    expect($space->permissionsFor($stranger))->toBe([]);
    expect($space->isReadOnlyBy($stranger))->toBeFalse();
    expect($space->canManageContentBy($stranger))->toBeFalse();
});

/**
 * Nothing enforces that a space's owner also owns the organization holding it
 * — SpaceController just happens to stamp both from the same user. These pin
 * the answers for the day that stops being true, and pin them to one answer
 * whether or not a caller eager loaded the roster on the way in.
 */
it('treats the organization owner as owning its spaces', function () {
    $agency = User::factory()->create();
    $organization = Organization::factory()->for($agency)->create();
    $space = Space::factory()->create(['organization_id' => $organization->id]);

    expect($space->isOwnedBy($agency))->toBeFalse();
    expect($space->isAccessibleBy($agency))->toBeTrue();
    expect($space->permissionsFor($agency))->toBe(SpacePermission::all());
    expect($space->isReadOnlyBy($agency))->toBeFalse();
});

it('answers the same for an organization owner whether or not members is loaded', function () {
    $agency = User::factory()->create();
    $organization = Organization::factory()->for($agency)->create();
    $space = Space::factory()->create(['organization_id' => $organization->id]);

    $loaded = Space::with('members')->find($space->id);

    expect($loaded->isAccessibleBy($agency))->toBe($space->isAccessibleBy($agency));
    expect($loaded->permissionsFor($agency))->toBe($space->permissionsFor($agency));
});

it('answers the same for a member whether or not members is loaded', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => ['create_posts'], 'joined_at' => now()]);

    $fresh = Space::find($space->id);
    $loaded = Space::with('members')->find($space->id);

    expect($fresh->permissionsFor($member))->toBe([SpacePermission::CreatePosts]);
    expect($loaded->permissionsFor($member))->toBe($fresh->permissionsFor($member));
    expect($loaded->isMemberedBy($member))->toBe($fresh->isMemberedBy($member));
});
