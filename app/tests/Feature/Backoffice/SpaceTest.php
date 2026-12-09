<?php

use App\Jobs\FetchPostAnalytics;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

test('admin users can view a space detail page without a member list', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $space = Space::factory()->for($owner)->create();
    $account = Account::factory()->for($space)->create();
    Account::factory()->create();
    $space->members()->attach($member->id, [
        'permissions' => ['create_posts', 'approve_posts'],
        'joined_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get("/backoffice/spaces/{$space->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('backoffice/space')
            ->where('space.id', $space->id)
            ->missing('space.timezone')
            ->where('space.members_count', 2) // owner + 1 invited member
            ->where('space.accounts_count', 1)
            ->has('accounts', 1)
            ->where('accounts.0.id', $account->id)
            ->where('space.owner.email', $owner->email)
            ->missing('users')
            ->missing('members')
        );
});

test('space detail counts created and imported posts separately, excluding thread replies', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $space = Space::factory()->for($owner)->create();
    $account = Account::factory()->for($space)->create();

    // Two authored root posts — created.
    $root = Post::factory()->for($owner)->for($account)->create();
    Post::factory()->for($owner)->for($account)->create();

    // A thread reply — not counted (rolls up under its root).
    Post::factory()->for($owner)->for($account)->create([
        'parent_id' => $root->id,
        'cluster_id' => $root->cluster_id,
    ]);

    // A post pulled in from the platform for analytics — imported.
    Post::factory()->for($owner)->for($account)->create([
        'metadata' => ['imported_at' => now()->toIso8601String()],
    ]);

    $this->actingAs($admin)
        ->get("/backoffice/spaces/{$space->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('backoffice/space')
            ->where('space.created_posts_count', 2)
            ->where('space.imported_posts_count', 1)
            ->etc()
        );
});

test('admin users can queue an analytics fetch for a space connected accounts', function () {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $space = Space::factory()->create();

    $connected = Account::factory()->for($space)->create(['social' => 'instagram', 'disconnected_at' => null]);
    Account::factory()->for($space)->create(['social' => 'instagram', 'disconnected_at' => now()]);

    $this->actingAs($admin)
        ->post("/backoffice/spaces/{$space->id}/fetch-analytics")
        ->assertRedirect();

    Queue::assertPushed(FetchPostAnalytics::class, 1);
    Queue::assertPushed(
        FetchPostAnalytics::class,
        fn (FetchPostAnalytics $job) => $job->account->is($connected),
    );
});

test('a space analytics fetch leaves other spaces accounts alone', function () {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $space = Space::factory()->create();
    $other = Space::factory()->create();

    $mine = Account::factory()->for($space)->create(['social' => 'instagram', 'disconnected_at' => null]);
    Account::factory()->for($other)->create(['social' => 'instagram', 'disconnected_at' => null]);

    $this->actingAs($admin)
        ->post("/backoffice/spaces/{$space->id}/fetch-analytics")
        ->assertRedirect();

    Queue::assertPushed(FetchPostAnalytics::class, 1);
    Queue::assertPushed(
        FetchPostAnalytics::class,
        fn (FetchPostAnalytics $job) => $job->account->is($mine),
    );
});

test('non-admin users cannot queue an analytics fetch', function () {
    Queue::fake();

    $actor = User::factory()->create();
    $space = Space::factory()->create();

    $this->actingAs($actor)
        ->post("/backoffice/spaces/{$space->id}/fetch-analytics")
        ->assertForbidden();

    Queue::assertNotPushed(FetchPostAnalytics::class);
});

test('non-admin users cannot view a space detail page', function () {
    $actor = User::factory()->create();
    $space = Space::factory()->create();

    $this->actingAs($actor)
        ->get("/backoffice/spaces/{$space->id}")
        ->assertForbidden();
});

test('the space detail page carries the organization its back link returns to', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $organization = $owner->currentOrganization();
    $space = Space::factory()->for($owner)->for($organization)->create();

    $this->actingAs($admin)
        ->get("/backoffice/spaces/{$space->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('space.organization.id', $organization->id)
            ->where('space.organization.name', $organization->name)
            ->etc()
        );
});

test('the spaces listing is gone', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/backoffice/spaces')->assertNotFound();
});
