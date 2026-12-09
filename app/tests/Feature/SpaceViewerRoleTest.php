<?php

use App\Enums\OrganizationRole;
use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\OrganizationInvitation;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\OAuth\OAuthState;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

function attachMember(Space $space, User $user, array $permissions = []): void
{
    $space->members()->attach($user->id, [
        'permissions' => $permissions,
        'joined_at' => now(),
    ]);
}

/**
 * @return array{0: Space, 1: User}
 */
function spaceWithReadOnlyMember(): array
{
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, []);

    return [$space, $member];
}

function postPayload(Account $account, array $overrides = []): array
{
    return array_merge([
        'is_draft' => true,
        'space_id' => $account->space_id,
        'items' => [
            ['account_id' => $account->id, 'social' => $account->social, 'main' => ['content' => 'hello']],
        ],
    ], $overrides);
}

function roleMember(Space $space, OrganizationRole $role): User
{
    $member = User::factory()->create();
    attachMember($space, $member, $role->permissionValues());

    return $member;
}

/**
 * Read-only members can no longer be created — an invitation and a permission
 * update both demand at least one permission since August 2026. These guards
 * stay because a row emptied by hand or left over from before must still be
 * denied rather than waved through.
 */

// --- Read access: read-only members keep posts + analytics ---

it('lets a read-only member open the posts page', function () {
    [$space, $member] = spaceWithReadOnlyMember();

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('posts'));
});

it('lets a read-only member open the analytics page', function () {
    [$space, $member] = spaceWithReadOnlyMember();

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('analytics'));
});

it('lets a read-only member read posts over the api', function () {
    [$space, $member] = spaceWithReadOnlyMember();
    $account = Account::factory()->for($space)->create();
    Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($member)
        ->getJson("/api/spaces/{$space->id}/posts")
        ->assertSuccessful()
        ->assertJsonCount(1, 'data');
});

// --- Read access: read-only members are blocked from management screens ---

it('redirects a read-only member away from management pages', function (string $path) {
    [$space, $member] = spaceWithReadOnlyMember();

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get($path)
        ->assertRedirect('/posts');
})->with(['/accounts', '/bio', '/webhooks', '/settings/organization/team']);

it('forbids a read-only member from management api endpoints', function () {
    [$space, $member] = spaceWithReadOnlyMember();

    $this->actingAs($member)->getJson("/api/spaces/{$space->id}/slots")->assertForbidden();
    $this->actingAs($member)->getJson("/api/spaces/{$space->id}/accounts")->assertForbidden();
    $this->actingAs($member)->getJson("/api/organizations/{$space->organization_id}/members")->assertForbidden();
});

it('limits content pages to creators, publishers, and managers', function (OrganizationRole $role, bool $allowed) {
    $space = Space::factory()->create();
    $member = roleMember($space, $role);

    foreach (['/inbox', '/bio'] as $path) {
        $response = $this->actingAs($member)
            ->withCookie('space_id', (string) $space->id)
            ->get($path);

        $allowed ? $response->assertSuccessful() : $response->assertForbidden();
    }
})->with([
    'creator' => [OrganizationRole::Creator, true],
    'publisher' => [OrganizationRole::Publisher, true],
    'approver' => [OrganizationRole::Approver, false],
    'manager' => [OrganizationRole::Manager, true],
]);

it('limits management pages and settings payloads to managers and owners', function (OrganizationRole $role, bool $allowed) {
    $space = Space::factory()->create();
    $member = roleMember($space, $role);

    $team = $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/settings/organization/team');
    $allowed ? $team->assertSuccessful() : $team->assertForbidden();

    $accounts = $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/accounts');
    $allowed
        ? $accounts->assertRedirect('/posts?panel=settings&settings=accounts')
        : $accounts->assertForbidden();

    $webhooks = $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/webhooks');
    $allowed ? $webhooks->assertSuccessful() : $webhooks->assertForbidden();

    $spaceSettings = $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/settings/space');
    $allowed
        ? $spaceSettings->assertSuccessful()->assertInertia(fn ($page) => $page->where('can_delete_space', false))
        : $spaceSettings->assertRedirect('/posts');

    foreach (['accounts', 'posting-times', 'webhooks'] as $section) {
        $this->actingAs($member)
            ->withCookie('space_id', (string) $space->id)
            ->get("/posts?panel=settings&settings={$section}")
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $allowed
                ? $page->where('settings_panel.section', $section)
                : $page->where('settings_panel.section', 'ai-agents'));
    }
})->with([
    'creator' => [OrganizationRole::Creator, false],
    'publisher' => [OrganizationRole::Publisher, false],
    'approver' => [OrganizationRole::Approver, false],
    'manager' => [OrganizationRole::Manager, true],
]);

// --- Write access: read-only members cannot mutate content ---

it('forbids a read-only member from creating a post', function () {
    [$space, $member] = spaceWithReadOnlyMember();
    $account = Account::factory()->for($space)->create();

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/posts", postPayload($account, ['items' => [
            ['account_id' => $account->id, 'social' => $account->social, 'main' => ['content' => 'nope']],
        ]]))
        ->assertForbidden();

    $this->assertDatabaseMissing('posts', ['content' => 'nope']);
});

it('forbids a read-only member from deleting a post', function () {
    [$space, $member] = spaceWithReadOnlyMember();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($member)
        ->deleteJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertForbidden();

    $this->assertDatabaseHas('posts', ['id' => $post->id]);
});

it('forbids a read-only member from editing the bio page', function () {
    [$space, $member] = spaceWithReadOnlyMember();

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/bio", ['title' => 'Hi'])
        ->assertForbidden();
});

it('lets a read-only member leave the space', function () {
    [$space, $member] = spaceWithReadOnlyMember();

    $this->actingAs($member)
        ->postJson("/api/organizations/{$space->organization_id}/members/leave")
        ->assertNoContent();

    expect($space->fresh()->isMemberedBy($member))->toBeFalse();
});

// --- Per-action post permissions ---

it('lets a create-only member save a draft, and sends a non-draft post into approval', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['create_posts']);
    $account = Account::factory()->for($space)->create();

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/posts", postPayload($account, ['is_draft' => true]))
        ->assertCreated();

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/posts", postPayload($account, ['is_draft' => false]))
        ->assertCreated();

    expect(Post::query()->where('account_id', $account->id)->where('status', PostStatus::PendingApproval)->exists())->toBeTrue();
});

it('sends a post into approval when a create-only member omits is_draft', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['create_posts']);
    $account = Account::factory()->for($space)->create();

    $payload = postPayload($account);
    unset($payload['is_draft']);

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/posts", $payload)
        ->assertCreated();

    expect(Post::query()->where('account_id', $account->id)->where('status', PostStatus::PendingApproval)->exists())->toBeTrue();
});

it('forbids an edit-only member from publishing a draft', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['edit_posts']);
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($member)->for($account)->create(['status' => PostStatus::Draft]);

    $this->actingAs($member)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", ['is_draft' => false])
        ->assertForbidden();

    $this->actingAs($member)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", ['content' => 'edited', 'is_draft' => true])
        ->assertSuccessful();
});

it('keeps a scheduled post scheduled when an edit-only member edits content', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['edit_posts']);
    $account = Account::factory()->for($space)->create();
    $scheduledAt = now()->addDay();
    $post = Post::factory()->for($member)->for($account)->create([
        'status' => PostStatus::Scheduled,
        'scheduled_at' => $scheduledAt,
    ]);

    $this->actingAs($member)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", ['content' => 'edited'])
        ->assertSuccessful();

    $post->refresh();
    expect($post->status)->toBe(PostStatus::Scheduled);
    expect($post->scheduled_at?->toDateTimeString())->toBe($scheduledAt->toDateTimeString());
    expect($post->content)->toBe('edited');
});

it('forbids an edit-only member from unscheduling a post via the api', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['edit_posts']);
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($member)->for($account)->create([
        'status' => PostStatus::Scheduled,
        'scheduled_at' => now()->addDay(),
    ]);

    $this->actingAs($member)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", ['is_draft' => true])
        ->assertForbidden();

    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);
});

it('lets a publish-only member retry a failed post', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['publish_posts']);
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($member)->for($account)->create(['status' => PostStatus::Error]);

    Queue::fake();

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/posts/{$post->id}/retry")
        ->assertSuccessful();
});

it('lets a delete-only member delete a post but not create one', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['delete_posts']);
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($member)
        ->deleteJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertNoContent();

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/posts", postPayload($account, ['is_draft' => true]))
        ->assertForbidden();
});

// --- Invitations carry roles backed by permission bundles ---

it('stores the invited role permissions', function () {
    Mail::fake();
    $space = Space::factory()->for(User::factory()->gifted())->create();

    $this->actingAs($space->user)
        ->postJson("/api/organizations/{$space->organization_id}/invitations", [
            'email' => 'client@example.com',
            'role' => 'creator',
        ])
        ->assertCreated();

    $this->assertDatabaseHas('organization_invitations', [
        'organization_id' => $space->organization_id,
        'email' => 'client@example.com',
        'permissions' => json_encode(['create_posts', 'edit_posts']),
    ]);
});

it('rejects an invalid invited role', function () {
    Mail::fake();
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/organizations/{$space->organization_id}/invitations", [
            'email' => 'client@example.com',
            'role' => 'owner',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    $this->actingAs($space->user)
        ->postJson("/api/organizations/{$space->organization_id}/invitations", [
            'email' => 'client@example.com',
            'permissions' => ['create_posts'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');
});

it('refuses an invitation with no role', function () {
    Mail::fake();
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/organizations/{$space->organization_id}/invitations", ['email' => 'teammate@example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    $this->actingAs($space->user)
        ->postJson("/api/organizations/{$space->organization_id}/invitations", [
            'email' => 'teammate@example.com',
            'role' => 'legacy',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    $this->assertDatabaseMissing('organization_invitations', ['email' => 'teammate@example.com']);
});

it('refuses to update a member without a role', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['create_posts']);

    $this->actingAs($space->user)
        ->patchJson("/api/organizations/{$space->organization_id}/members/{$member->id}", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    expect($space->fresh()->permissionsFor($member))->toBe([App\Enums\SpacePermission::CreatePosts]);
});

it('joins an accepting user with the invited permissions', function () {
    $space = Space::factory()->for(User::factory()->gifted())->create();
    $invited = User::factory()->create(['email' => 'client@example.com']);
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->for($space->organization)->permissions(['edit_posts'])->withRawToken($raw)
        ->create(['email' => 'client@example.com']);

    $this->actingAs($invited)->post("/invitations/{$raw}/accept")->assertRedirect();

    expect($space->fresh()->permissionsFor($invited))->toBe([App\Enums\SpacePermission::EditPosts]);
});

/**
 * The app no longer mints permission-less members, but a legacy row could still
 * carry an empty set, and every read-only guard below has to keep holding for it.
 */
it('signs up an invited member carrying a legacy empty permission set', function () {
    $space = Space::factory()->for(User::factory()->gifted())->create();
    $raw = OrganizationInvitation::generateRawToken();
    OrganizationInvitation::factory()->for($space->organization)->readOnly()->withRawToken($raw)
        ->create(['email' => 'newclient@example.com']);

    $this->post("/invitations/{$raw}/signup", [
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ])->assertRedirect();

    $user = User::query()->where('email', 'newclient@example.com')->firstOrFail();
    expect($space->fresh()->permissionsFor($user))->toBe([]);
});

// --- Role editing ---

it('lets the owner change a member\'s role', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['create_posts', 'edit_posts']);

    $this->actingAs($space->user)
        ->patchJson("/api/organizations/{$space->organization_id}/members/{$member->id}", ['role' => 'publisher'])
        ->assertNoContent();

    $this->assertDatabaseHas('organization_members', [
        'organization_id' => $space->organization_id,
        'user_id' => $member->id,
        'permissions' => json_encode(['create_posts', 'edit_posts', 'publish_posts', 'delete_posts']),
    ]);
});

it('accepts an exact standard role bundle from an older member client', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['approve_posts']);

    $this->actingAs($space->user)
        ->patchJson("/api/organizations/{$space->organization_id}/members/{$member->id}", [
            'permissions' => ['edit_posts', 'create_posts'],
        ])
        ->assertNoContent();

    expect($space->fresh()->permissionsFor($member))->toEqual([
        App\Enums\SpacePermission::CreatePosts,
        App\Enums\SpacePermission::EditPosts,
    ]);
});

it('lets a member with manage_team change another member\'s role', function () {
    $space = Space::factory()->create();
    $manager = User::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $manager, OrganizationRole::Manager->permissionValues());
    attachMember($space, $member, ['create_posts']);

    $this->actingAs($manager)
        ->patchJson("/api/organizations/{$space->organization_id}/members/{$member->id}", ['role' => 'approver'])
        ->assertNoContent();

    $this->assertDatabaseHas('organization_members', [
        'organization_id' => $space->organization_id,
        'user_id' => $member->id,
        'permissions' => json_encode(['approve_posts']),
    ]);
});

it('forbids a member without manage_team from changing roles', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $other = User::factory()->create();
    attachMember($space, $member, ['create_posts', 'edit_posts']);
    attachMember($space, $other, ['create_posts']);

    $this->actingAs($member)
        ->patchJson("/api/organizations/{$space->organization_id}/members/{$other->id}", ['role' => 'manager'])
        ->assertForbidden();
});

it('rejects an invalid role assignment', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['create_posts']);

    $this->actingAs($space->user)
        ->patchJson("/api/organizations/{$space->organization_id}/members/{$member->id}", ['role' => 'owner'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    $this->actingAs($space->user)
        ->patchJson("/api/organizations/{$space->organization_id}/members/{$member->id}", [
            'permissions' => ['create_posts'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');
});

// --- Connecting accounts requires manage_accounts ---

it('redirects a member without manage_accounts away from the oauth connect redirect', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['create_posts']);

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=threads')
        ->assertRedirect('/posts');
});

it('forbids a member without manage_accounts from the oauth callback', function () {
    Queue::fake();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short-token']),
        'graph.threads.net/access_token*' => Http::response(['access_token' => 'long-token', 'expires_in' => 5184000]),
        'graph.threads.net/v1.0/me*' => Http::response([
            'id' => '424242',
            'username' => 'membertried',
            'threads_profile_picture_url' => 'https://example.com/avatar.jpg',
        ]),
        'example.com/avatar.jpg' => Http::response($pixel),
    ]);

    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachMember($space, $member, ['create_posts']);
    $state = OAuthState::encode('threads', $space->id, $member->id);

    $this->actingAs($member)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(route('posts'));

    $this->assertDatabaseMissing('accounts', ['sid' => '424242', 'space_id' => $space->id]);
});

// --- api tokens are personal, not gated by the current space permissions ---

it('lets a read-only member open their personal api tokens page', function () {
    [$space, $member] = spaceWithReadOnlyMember();
    $member->createToken('Test Token');

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/settings/api')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('settings/api')->has('tokens', 1));
});
