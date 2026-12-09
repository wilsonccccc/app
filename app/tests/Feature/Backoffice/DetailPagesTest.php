<?php

use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\OrganizationInvitation;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Models\Webhook;

/** An owner with one space in their organization, and an admin to look at it. */
function detailScenario(): array
{
    $owner = User::factory()->create(['pm_type' => 'visa', 'pm_last_four' => '4242']);
    $organization = $owner->currentOrganization();
    $space = Space::factory()->for($owner)->for($organization)->create();

    return [User::factory()->admin()->create(), $owner, $organization, $space];
}

test('organization page reports account health, failures, invitations and integrations', function () {
    [$admin, $owner, $organization, $space] = detailScenario();
    $member = User::factory()->create();
    $organization->allMembers()->attach($member->id, ['permissions' => [], 'joined_at' => now(), 'quota_suspended_at' => now()]);

    $live = Account::factory()->for($space)->create();
    Account::factory()->for($space)->create(['disconnected_at' => now()]);
    Account::factory()->for($space)->create(['quota_parked_at' => now()]);

    Post::factory()->for($member)->for($live)->create([
        'status' => PostStatus::Error,
        'metadata' => ['error' => 'Token expired', 'failed_at' => now()->toIso8601String()],
    ]);
    Post::factory()->for($owner)->for($live)->create(['status' => PostStatus::Published, 'published_at' => now()->subDay()]);

    OrganizationInvitation::factory()->for($organization)->create(['invited_by_user_id' => $owner->id, 'expires_at' => now()->subDay()]);
    Webhook::factory()->create(['space_id' => $space->id, 'url' => 'https://hooks.example.com/zilfu']);

    $this->actingAs($admin)
        ->get("/backoffice/organizations/{$organization->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('accounts', fn ($accounts) => collect($accounts)->pluck('status')->sort()->values()->all()
                === ['connected', 'disconnected', 'parked'])
            ->where('stats.failed_last_30_days', 1)
            ->where('stats.published_last_30_days', 1)
            ->where('failed_posts.0.error', 'Token expired')
            ->where('failed_posts.0.author.id', $member->id)
            ->where('members.1.id', $member->id)
            ->where('members.1.suspended_at', fn ($value) => $value !== null)
            ->where('invitations.0.expired', true)
            ->where('integrations.webhooks.0.host', 'hooks.example.com')
            ->where('billing.payment_method', ['brand' => 'visa', 'last_four' => '4242'])
            ->has('api_access.keys', 2)
            ->etc()
        );
});

test('user page lists memberships per organization and what deleting them takes', function () {
    [$admin, $owner, $organization, $space] = detailScenario();
    $member = User::factory()->create();
    $organization->allMembers()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);
    $account = Account::factory()->for($space)->create();
    Post::factory()->count(2)->for($member)->for($account)->create();

    $this->actingAs($admin)
        ->get("/backoffice/users/{$member->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('owned_organizations', 0)
            ->has('memberships', 1)
            ->where('memberships.0.organization.id', $organization->id)
            ->where('memberships.0.owner.id', $owner->id)
            ->where('deletion_impact.posts', 2)
            ->where('deletion_impact.posts_in_other_organizations', 2)
            ->where('deletion_impact.members_losing_access', 0)
            ->has('recent_posts', 2)
            ->etc()
        );

    $this->get("/backoffice/users/{$owner->id}")
        ->assertInertia(fn ($page) => $page
            ->where('owned_organizations.0.members_count', 1)
            ->where('deletion_impact.organizations', 1)
            ->where('deletion_impact.members_losing_access', 1)
            ->where('deletion_impact.accounts', 1)
            ->etc()
        );
});

test('deleting a user from their page returns to the users list', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->delete("/backoffice/users/{$user->id}")
        ->assertRedirect('/backoffice/users');
});
