<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;

test('admin users can delete a user', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->delete("/backoffice/users/{$user->id}")
        ->assertRedirect();

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
});

test('admin users cannot delete themselves', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->delete("/backoffice/users/{$admin->id}")
        ->assertForbidden();

    $this->assertDatabaseHas('users', ['id' => $admin->id]);
});

test('non-admin users cannot delete a user', function () {
    $actor = User::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($actor)
        ->delete("/backoffice/users/{$user->id}")
        ->assertForbidden();

    $this->assertDatabaseHas('users', ['id' => $user->id]);
});

test('unauthenticated users cannot delete a user', function () {
    $user = User::factory()->create();

    $this->delete("/backoffice/users/{$user->id}")
        ->assertRedirect('/signin');

    $this->assertDatabaseHas('users', ['id' => $user->id]);
});

test('admin users can view a user detail page', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $space = Space::factory()->for($user)->create();
    Account::factory()->for($space)->create();

    $this->actingAs($admin)
        ->get("/backoffice/users/{$user->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('backoffice/user')
            ->where('user.id', $user->id)
            ->where('stats.spaces', 1)
            ->where('stats.accounts', 1)
            ->has('memberships')
            ->has('accounts', 1)
        );
});

/**
 * The spaces roster and the per-platform split are the organization's, and are
 * asserted on that page. This holds the line that they did not creep back.
 */
test('the user detail page leaves the spaces roster to the organization page', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    Account::factory()->for(Space::factory()->for($user))->create();

    $this->actingAs($admin)
        ->get("/backoffice/users/{$user->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->missing('spaces')
            ->missing('post_stats')
        );
});

test('user detail counts created and imported posts separately', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    // Two authored root posts — created.
    $root = Post::factory()->for($user)->for($account)->create();
    Post::factory()->for($user)->for($account)->create();

    // A thread reply — not counted (rolls up under its root).
    Post::factory()->for($user)->for($account)->create([
        'parent_id' => $root->id,
        'cluster_id' => $root->cluster_id,
    ]);

    // A post pulled in from the platform for analytics — imported.
    Post::factory()->for($user)->for($account)->create([
        'metadata' => ['imported_at' => now()->toIso8601String()],
    ]);

    $this->actingAs($admin)
        ->get("/backoffice/users/{$user->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.created', 2)
            ->where('stats.imported', 1)
            ->etc()
        );
});

test('admin users can gift a plan to a user', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create(['is_gifted' => false]);
    $space = Space::factory()->for($user)->create();
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, [
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);

    $this->actingAs($admin)
        ->post("/backoffice/users/{$user->id}/gift")
        ->assertRedirect();

    expect($user->refresh()->is_gifted)->toBeTrue()
        ->and($space->organization->allMembers()->firstOrFail()->pivot->quota_suspended_at)->toBeNull();
});

test('admin users can revoke a gifted plan from a user', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->gifted()->create();
    $space = Space::factory()->for($user)->create();
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, [
        'joined_at' => now(),
    ]);

    $this->actingAs($admin)
        ->post("/backoffice/users/{$user->id}/gift")
        ->assertRedirect();

    expect($user->refresh()->is_gifted)->toBeFalse()
        ->and($space->organization->allMembers()->firstOrFail()->pivot->quota_suspended_at)->not->toBeNull();
});

test('non-admin users cannot gift a plan', function () {
    $actor = User::factory()->create();
    $user = User::factory()->create(['is_gifted' => false]);

    $this->actingAs($actor)
        ->post("/backoffice/users/{$user->id}/gift")
        ->assertForbidden();

    expect($user->refresh()->is_gifted)->toBeFalse();
});

test('non-admin users cannot view a user detail page', function () {
    $actor = User::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($actor)
        ->get("/backoffice/users/{$user->id}")
        ->assertForbidden();
});

test('stopping impersonation returns to the impersonated user detail page', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->post("/backoffice/users/{$user->id}/impersonate")
        ->assertRedirect('/posts');

    expect(auth()->id())->toBe($user->id);

    $this->post('/backoffice/impersonate/stop')
        ->assertRedirect("/backoffice/users/{$user->id}");

    expect(auth()->id())->toBe($admin->id);
});

test('impersonation transitions force a full page load so the posthog kill switch applies', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->post("/backoffice/users/{$user->id}/impersonate", [], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', '/posts');

    $this->post('/backoffice/impersonate/stop', [], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('backoffice.users.show', $user));
});

test('telemetry is disabled without exposing the impersonated identity', function () {
    $this->actingAs(User::factory()->create());

    expect(view('partials.telemetry-config')->render())
        ->toContain('\u0022disabled\u0022:false')
        ->toContain('\u0022id\u0022:\u0022'.auth()->id().'\u0022');

    session()->put('impersonate_admin_id', 1);

    expect(view('partials.telemetry-config')->render())
        ->toContain('\u0022disabled\u0022:true')
        ->toContain('\u0022user\u0022:null')
        ->not->toContain(auth()->user()->email);
});

test('deleting a user cascades to their related data and subscriptions', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($user)->for($account)->create();
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_'.uniqid(),
        'stripe_status' => 'active',
    ]);

    $this->actingAs($admin)
        ->delete("/backoffice/users/{$user->id}")
        ->assertRedirect();

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
    $this->assertDatabaseMissing('subscriptions', ['user_id' => $user->id]);
    $this->assertDatabaseMissing('posts', ['id' => $post->id]);
});

test('the user detail page lists the organizations the user owns', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    $organization = $user->currentOrganization();

    $this->actingAs($admin)
        ->get("/backoffice/users/{$user->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('owned_organizations.0.id', $organization->id)
            ->where('owned_organizations.0.name', $organization->name)
            ->etc()
        );
});

test('a user who owns no organization gets none, rather than one minted by the visit', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();

    $this->actingAs($admin)
        ->get("/backoffice/users/{$member->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('owned_organizations', 0)->etc());

    expect($member->organizations()->count())->toBe(0);
});

test('the users listing requires admin access and validates its filter', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();

    $this->get('/backoffice/users')->assertRedirect('/signin');
    $this->actingAs($member)->get('/backoffice/users')->assertForbidden();
    $this->actingAs($admin)->getJson('/backoffice/users?activity=invalid')->assertUnprocessable();
});
