<?php

use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Runs the membership migration's own down()/up() against seeded legacy rows.
 *
 * The data move happens once, in production, against rows nothing else in the
 * suite creates — so the only way to know it grants what it should is to put
 * the old tables back and push them through it.
 */
function replayTeamMembershipMigration(callable $seedLegacyRows): void
{
    $migration = require database_path('migrations/2026_08_18_090000_move_team_membership_to_organizations.php');

    $migration->down();
    $seedLegacyRows();
    $migration->up();

    /** The later plan-gating migration extends the recreated pivot. */
    $planMigration = require database_path('migrations/2026_09_14_130000_gate_team_members_to_paid_plans.php');
    $planMigration->up();
}

function legacySpaceMember(Space $space, User $user, array $permissions = []): void
{
    DB::table('space_members')->insert([
        'space_id' => $space->id,
        'user_id' => $user->id,
        'permissions' => json_encode($permissions),
        'joined_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('does not promote a membership that only existed on a deleted space', function () {
    $owner = User::factory()->create();
    $live = Space::factory()->for($owner)->create();
    $deleted = Space::factory()->for($owner)->create();
    $deleted->delete();

    $freelancer = User::factory()->create();

    replayTeamMembershipMigration(fn () => legacySpaceMember($deleted, $freelancer, ['create_posts']));

    expect($live->fresh()->isMemberedBy($freelancer))->toBeFalse();
    $this->assertDatabaseMissing('organization_members', [
        'organization_id' => $live->organization_id,
        'user_id' => $freelancer->id,
    ]);
});

it('promotes a membership held on a live space of the same organization', function () {
    $owner = User::factory()->create();
    $live = Space::factory()->for($owner)->create();
    $sibling = Space::factory()->for($owner)->create();

    $member = User::factory()->create();

    replayTeamMembershipMigration(fn () => legacySpaceMember($live, $member, ['create_posts']));

    expect($sibling->fresh()->isMemberedBy($member))->toBeTrue();
    expect($sibling->fresh()->permissionsFor($member))->toBe([App\Enums\SpacePermission::CreatePosts]);
});

it('unions permissions across live spaces and ignores those held only on deleted ones', function () {
    $owner = User::factory()->create();
    $live = Space::factory()->for($owner)->create();
    $second = Space::factory()->for($owner)->create();
    $deleted = Space::factory()->for($owner)->create();
    $deleted->delete();

    $member = User::factory()->create();

    replayTeamMembershipMigration(function () use ($live, $second, $deleted, $member) {
        legacySpaceMember($live, $member, ['create_posts']);
        legacySpaceMember($second, $member, ['edit_posts']);
        legacySpaceMember($deleted, $member, ['manage_team']);
    });

    expect($live->fresh()->permissionsFor($member))->toEqualCanonicalizing([
        App\Enums\SpacePermission::CreatePosts,
        App\Enums\SpacePermission::EditPosts,
    ]);
});

it('does not carry an invitation to a deleted space into the organization', function () {
    $owner = User::factory()->create();
    $live = Space::factory()->for($owner)->create();
    $deleted = Space::factory()->for($owner)->create();
    $deleted->delete();

    replayTeamMembershipMigration(function () use ($owner, $deleted) {
        DB::table('space_invitations')->insert([
            'space_id' => $deleted->id,
            'invited_by_user_id' => $owner->id,
            'email' => 'freelancer@example.com',
            'permissions' => json_encode(['create_posts']),
            'token' => str_repeat('a', 64),
            'expires_at' => now()->addWeek(),
            'accepted_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $this->assertDatabaseMissing('organization_invitations', [
        'organization_id' => $live->organization_id,
        'email' => 'freelancer@example.com',
    ]);
});

it('grandfathers only memberships whose owner is Free at rollout', function () {
    config(['stripe.prices.pro' => 'price_pro_test']);

    $free = User::factory()->create();
    $gifted = User::factory()->gifted()->create();
    $paid = User::factory()->create();
    $grace = User::factory()->create();
    $pastDue = User::factory()->create();
    $paused = User::factory()->create();
    $incomplete = User::factory()->create();
    $latestIncomplete = User::factory()->create();
    $expired = User::factory()->create();

    $owners = compact('free', 'gifted', 'paid', 'grace', 'pastDue', 'paused', 'incomplete', 'latestIncomplete', 'expired');
    $memberships = collect($owners)->mapWithKeys(function (User $owner, string $key) {
        $space = Space::factory()->for($owner)->create();
        $member = User::factory()->create();
        $space->organization->allMembers()->attach($member->id, ['joined_at' => now()]);

        return [$key => [$space->organization_id, $member->id]];
    });

    foreach ([
        [$paid, 'active', null],
        [$grace, 'canceled', now()->addDay()],
        [$pastDue, 'past_due', null],
        [$paused, 'paused', null],
        [$incomplete, 'incomplete', null],
        [$expired, 'active', now()->subDay()],
    ] as [$owner, $status, $endsAt]) {
        $owner->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_rollout_'.$owner->id,
            'stripe_status' => $status,
            'stripe_price' => 'price_pro_test',
            'quantity' => 1,
            'ends_at' => $endsAt,
        ]);
    }

    $latestIncomplete->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_previous_'.$latestIncomplete->id,
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_test',
        'quantity' => 1,
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);
    $latestIncomplete->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_latest_'.$latestIncomplete->id,
        'stripe_status' => 'incomplete',
        'stripe_price' => 'price_pro_test',
        'quantity' => 1,
    ]);

    $migration = require database_path('migrations/2026_09_14_130000_gate_team_members_to_paid_plans.php');
    $migration->down();
    $migration->up();

    foreach ($memberships as $key => [$organizationId, $memberId]) {
        $stamp = DB::table('organization_members')
            ->where('organization_id', $organizationId)
            ->where('user_id', $memberId)
            ->value('free_plan_grandfathered_at');

        expect($stamp !== null)->toBe(in_array($key, ['free', 'incomplete', 'latestIncomplete', 'expired'], true), $key);
    }

    expect($paused->onPaidPlan())->toBeTrue()
        ->and($latestIncomplete->onPaidPlan())->toBeFalse();
});
