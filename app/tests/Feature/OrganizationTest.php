<?php

use App\Enums\SpacePermission;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Space;
use App\Models\User;

it('gives a user a single Acme organization and reuses it', function () {
    $user = User::factory()->create();

    $organization = $user->currentOrganization();

    expect($organization->name)->toBe('Acme');
    expect($user->currentOrganization()->is($organization))->toBeTrue();
    expect($user->organizations()->count())->toBe(1);
});

it('places the personal space inside an organization on signup', function () {
    $this->post(route('signup'), [
        'name' => 'Test User',
        'email' => 'founder@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $user = User::where('email', 'founder@example.com')->sole();

    expect($user->organizations()->count())->toBe(1);
    expect($user->spaces()->sole()->organization_id)->toBe($user->currentOrganization()->id);
});

it('places newly created spaces in the owner\'s organization without spawning another', function () {
    $user = User::factory()->create();
    $organization = $user->currentOrganization();

    $this->actingAs($user)
        ->post(route('spaces.store'), ['name' => 'Marketing'])
        ->assertRedirect();

    expect($user->organizations()->count())->toBe(1);
    expect(Space::where('name', 'Marketing')->sole()->organization_id)->toBe($organization->id);
});

it('does not give an invited member who signs up their own organization', function () {
    $owner = User::factory()->gifted()->create();
    $space = Space::factory()->for($owner)->create();

    OrganizationInvitation::factory()
        ->for($space->organization)
        ->withRawToken('raw-token')
        ->create(['email' => 'teammate@example.com']);

    $this->post(route('invitations.signup', 'raw-token'), [
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect();

    $invited = User::where('email', 'teammate@example.com')->sole();

    expect($invited->spaces()->count())->toBe(0);
    expect($invited->organizations()->count())->toBe(0);
    expect($space->fresh()->members->contains($invited))->toBeTrue();
});

/**
 * The switcher's space list carries each space's permissions for the viewer.
 * They are read from the viewer's own membership rows rather than from every
 * space's roster, so these cover the cases that lookup has to get right.
 */
it('carries organization-wide permissions onto every space in the switcher', function () {
    $owner = User::factory()->create();
    $first = Space::factory()->for($owner)->create(['name' => 'Client A']);
    Space::factory()->for($owner)->create(['name' => 'Client B']);

    $member = User::factory()->create();
    $first->organization->members()->attach($member->id, [
        'permissions' => ['create_posts', 'approve_posts'],
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->withCookie('space_id', (string) $first->id)
        ->get('/posts')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->has('auth.spaces', 2)
            ->where('auth.spaces', fn ($spaces) => $spaces
                ->every(fn ($space) => $space['is_owner'] === false
                    && $space['permissions'] === ['create_posts', 'approve_posts']))
            ->etc());
});

it('separates the spaces a user owns from the ones they were invited into', function () {
    $own = Space::factory()->create(['name' => 'Mine']);
    $user = $own->user;

    $agency = User::factory()->create();
    $client = Space::factory()->for($agency)->create(['name' => 'Client A']);
    $client->organization->members()->attach($user->id, [
        'permissions' => ['approve_posts'],
        'joined_at' => now(),
    ]);

    $this->actingAs($user)
        ->withCookie('space_id', (string) $own->id)
        ->get('/posts')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->has('auth.spaces', 2)
            ->where('auth.spaces', function ($spaces) use ($own, $client) {
                $byId = $spaces->keyBy('id');

                return $byId[$own->id]['is_owner'] === true
                    && $byId[$own->id]['permissions'] === SpacePermission::values()
                    && $byId[$client->id]['is_owner'] === false
                    && $byId[$client->id]['permissions'] === ['approve_posts'];
            })
            ->etc());
});

it('keeps teammate email addresses out of the shared organization prop', function () {
    $owner = User::factory()->create();
    $space = Space::factory()->for($owner)->create();
    $teammate = User::factory()->create(['email' => 'teammate@example.com']);
    $space->organization->members()->attach($teammate->id, [
        'permissions' => ['create_posts'],
        'joined_at' => now(),
    ]);

    /** The read-only member is the sharpest case: they cannot open the team page at all. */
    $readOnly = User::factory()->create();
    $space->organization->members()->attach($readOnly->id, ['permissions' => [], 'joined_at' => now()]);

    $response = $this->actingAs($readOnly)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertSuccessful();

    $people = $response->viewData('page')['props']['organization']['people'];

    expect($people)->toHaveCount(3);
    expect(collect($people)->flatMap(fn (array $person) => array_keys($person))->unique()->values()->all())
        ->toBe(['id', 'name']);
    expect(json_encode($people))->not->toContain('teammate@example.com');
});

it('lists the organization owner first among its people', function () {
    /** Created before the owner, so id order alone would not put the owner first. */
    $member = User::factory()->create(['name' => 'Member']);
    $owner = User::factory()->create(['name' => 'Owner']);
    $space = Space::factory()->for($owner)->create();
    $space->organization->members()->attach($member->id, [
        'permissions' => ['create_posts'],
        'joined_at' => now(),
    ]);

    $this->actingAs($owner)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->has('organization.people', 2)
            ->where('organization.people.0.name', 'Owner')
            ->etc());
});

/**
 * Nothing makes a space's owner the owner of the organization holding it, and
 * the policies answer through the organization — so the switcher's list and the
 * `space_id` cookie have to as well. When they did not, an organization owner
 * was let into such a space by every policy while it never appeared in their
 * switcher and the cookie naming it was thrown away: one user, two answers,
 * decided by whether the check came from a policy or from a list.
 */
it('shows an organization owner a space they do not personally own', function () {
    $agency = User::factory()->create();
    $organization = Organization::factory()->for($agency)->create();
    $space = Space::factory()->create(['organization_id' => $organization->id]);

    expect($space->isOwnedBy($agency))->toBeFalse();
    expect($space->isAccessibleBy($agency))->toBeTrue();
    expect($agency->accessibleSpaces()->pluck('id')->all())->toBe([$space->id]);

    /**
     * Unencrypted on purpose: `space_id` is excluded from cookie encryption, so
     * `withCookie` would hand the middleware a value it cannot read and the
     * fallback would answer instead — passing without ever testing the cookie.
     */
    $this->actingAs($agency)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertSuccessful()
        /** No cookie on the way out: the middleware honoured the one it was handed. */
        ->assertCookieMissing('space_id')
        ->assertInertia(fn ($page) => $page
            ->has('auth.spaces', 1)
            ->where('auth.spaces.0.id', $space->id)
            ->etc());
});
