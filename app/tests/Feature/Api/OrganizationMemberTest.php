<?php

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\Space;
use App\Models\User;

/**
 * Membership is organization-wide, so these act on `/organizations/{id}/members`.
 * The space-scoped routes were removed rather than aliased, and the last test
 * here holds them to it: a client calling `/spaces/{space}/members` believes it
 * is granting one space, so a 404 is the honest answer and a silent widening is
 * not.
 */
it('lists members of the organization', function () {
    $space = Space::factory()->create();
    $alice = User::factory()->create(['name' => 'Alice']);
    $bob = User::factory()->create(['name' => 'Bob']);
    $space->organization->members()->attach([$alice->id, $bob->id], ['joined_at' => now()]);

    $this->actingAs($space->user)
        ->getJson("/api/organizations/{$space->organization_id}/members")
        ->assertSuccessful()
        ->assertJsonCount(2, 'data');
});

it('non-member cannot list members', function () {
    $organization = Organization::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->getJson("/api/organizations/{$organization->id}/members")
        ->assertForbidden();
});

it('lets managers list members and keeps creators out', function () {
    $organization = Organization::factory()->withSpace()->create();
    $manager = User::factory()->create();
    $creator = User::factory()->create();
    $organization->members()->attach($manager->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
    ]);
    $organization->members()->attach($creator->id, [
        'permissions' => OrganizationRole::Creator->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($manager)
        ->getJson("/api/organizations/{$organization->id}/members")
        ->assertSuccessful();

    $this->actingAs($creator)
        ->getJson("/api/organizations/{$organization->id}/members")
        ->assertForbidden();
});

it('owner can remove a member', function () {
    $organization = Organization::factory()->create();
    $member = User::factory()->create();
    $organization->members()->attach($member->id, ['joined_at' => now()]);

    $this->actingAs($organization->user)
        ->deleteJson("/api/organizations/{$organization->id}/members/{$member->id}")
        ->assertNoContent();

    expect($organization->members()->where('users.id', $member->id)->exists())->toBeFalse();
});

it('member cannot remove another member', function () {
    $organization = Organization::factory()->create();
    $a = User::factory()->create();
    $b = User::factory()->create();
    $organization->members()->attach([$a->id, $b->id], ['joined_at' => now()]);

    $this->actingAs($a)
        ->deleteJson("/api/organizations/{$organization->id}/members/{$b->id}")
        ->assertForbidden();
});

it('owner cannot remove themself as member', function () {
    $organization = Organization::factory()->create();

    $this->actingAs($organization->user)
        ->deleteJson("/api/organizations/{$organization->id}/members/{$organization->user_id}")
        ->assertUnprocessable();
});

it('member can leave the organization', function () {
    $organization = Organization::factory()->create();
    $member = User::factory()->create();
    $organization->members()->attach($member->id, ['joined_at' => now()]);

    $this->actingAs($member)
        ->postJson("/api/organizations/{$organization->id}/members/leave")
        ->assertNoContent();

    expect($organization->members()->where('users.id', $member->id)->exists())->toBeFalse();
});

it('owner cannot leave their own organization', function () {
    $organization = Organization::factory()->create();

    $this->actingAs($organization->user)
        ->postJson("/api/organizations/{$organization->id}/members/leave")
        ->assertForbidden();
});

it('one membership reaches every space the organization holds', function () {
    $owner = User::factory()->create();
    $first = Space::factory()->for($owner)->create();
    $second = Space::factory()->for($owner)->create();
    $member = User::factory()->create();

    $first->organization->members()->attach($member->id, [
        'permissions' => ['create_posts'],
        'joined_at' => now(),
    ]);

    expect($first->fresh()->isAccessibleBy($member))->toBeTrue();
    expect($second->fresh()->isAccessibleBy($member))->toBeTrue();
    expect($member->accessibleSpaces()->pluck('id')->all())
        ->toEqualCanonicalizing([$first->id, $second->id]);
});

it('reaches spaces created after the member joined', function () {
    $owner = User::factory()->create();
    $existing = Space::factory()->for($owner)->create();
    $member = User::factory()->create();
    $existing->organization->members()->attach($member->id, ['joined_at' => now()]);

    $later = Space::factory()->for($owner)->create();

    expect($later->fresh()->isAccessibleBy($member))->toBeTrue();
});

it('removing a member revokes every space at once', function () {
    $owner = User::factory()->create();
    $first = Space::factory()->for($owner)->create();
    $second = Space::factory()->for($owner)->create();
    $member = User::factory()->create();
    $first->organization->members()->attach($member->id, ['joined_at' => now()]);

    $this->actingAs($owner)
        ->deleteJson("/api/organizations/{$first->organization_id}/members/{$member->id}")
        ->assertNoContent();

    expect($first->fresh()->isAccessibleBy($member))->toBeFalse();
    expect($second->fresh()->isAccessibleBy($member))->toBeFalse();
});

it('cascades memberships when the organization is deleted', function () {
    $organization = Organization::factory()->create();
    $member = User::factory()->create();
    $organization->members()->attach($member->id, ['joined_at' => now()]);

    $organization->delete();

    $this->assertDatabaseMissing('organization_members', [
        'organization_id' => $organization->id,
        'user_id' => $member->id,
    ]);
});

it('renders the team page against the organization, not the current space', function () {
    $owner = User::factory()->create();
    $first = Space::factory()->for($owner)->create(['name' => 'Client A']);
    $second = Space::factory()->for($owner)->create(['name' => 'Client B']);
    $member = User::factory()->create(['name' => 'Zoe']);
    $first->organization->members()->attach($member->id, [
        'permissions' => ['create_posts'],
        'joined_at' => now(),
    ]);

    $this->actingAs($owner)
        ->withCookie('space_id', (string) $second->id)
        ->get('/settings/organization/team')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('settings/team')
            /**
             * `organization` is the shared prop the sidebar's switcher reads —
             * the page must not send one of its own, which would shadow it and
             * take the switcher down with a missing roster.
             */
            ->where('organization.id', $first->organization_id)
            ->where('organization.space_count', 2)
            ->has('organization.people', 2)
            ->where('spaces.0.name', 'Client A')
            ->where('spaces.1.name', 'Client B')
            ->where('members.data.0.name', 'Zoe')
            ->where('members.data.0.role', null)
            ->where('members.data.0.permissions', ['create_posts'])
            ->where('roles.0.value', 'creator')
            ->where('default_role', 'creator')
            ->where('is_owner', true)
            ->where('can_manage_team', true)
            ->where('can_invite_members', false)
            ->etc());
});

it('shows a manager the team of the organization they were invited into', function () {
    $owner = User::factory()->create();
    $space = Space::factory()->for($owner)->create();
    $member = User::factory()->gifted()->create();
    $space->organization->members()->attach($member->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/settings/organization/team')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('organization.id', $space->organization_id)
            ->where('is_owner', false)
            ->where('can_manage_team', true)
            /** The acting manager's gifted plan cannot override the owner's Free plan. */
            ->where('can_invite_members', false)
            ->where('owner.email', $owner->email)
            ->etc());

    expect($member->organizations()->count())->toBe(0);
});

it('exposes invitation access on the team page for a paid-equivalent owner', function () {
    $owner = User::factory()->gifted()->create();
    $space = Space::factory()->for($owner)->create();

    $this->actingAs($owner)
        ->withCookie('space_id', (string) $space->id)
        ->get('/settings/organization/team')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('can_manage_team', true)
            ->where('can_invite_members', true));
});

it('lists suspended members for the owner without granting those members access', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create(['name' => 'Paused Member']);
    $space->organization->allMembers()->attach($member->id, [
        'permissions' => OrganizationRole::Creator->permissionValues(),
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);

    $this->actingAs($space->user)
        ->getJson("/api/organizations/{$space->organization_id}/members")
        ->assertSuccessful()
        ->assertJsonPath('data.0.name', 'Paused Member')
        ->assertJsonPath('data.0.is_suspended', true);

    expect($space->fresh()->isAccessibleBy($member))->toBeFalse();

    $this->deleteJson("/api/organizations/{$space->organization_id}/members/{$member->id}")
        ->assertNoContent();

    expect($space->organization->allMembers()->where('users.id', $member->id)->exists())->toBeFalse();
});

it('no longer answers the space-scoped member routes', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->organization->members()->attach($member->id, ['joined_at' => now()]);

    $this->actingAs($space->user)->getJson("/api/spaces/{$space->id}/members")->assertNotFound();
    $this->actingAs($space->user)
        ->patchJson("/api/spaces/{$space->id}/members/{$member->id}", ['permissions' => ['edit_posts']])
        ->assertNotFound();
    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}/members/{$member->id}")
        ->assertNotFound();
});
