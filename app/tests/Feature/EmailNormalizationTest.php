<?php

use App\Enums\SpacePermission;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function emailNormalizationMigration(): Illuminate\Database\Migrations\Migration
{
    return require database_path('migrations/2026_09_14_120000_normalize_email_addresses.php');
}

it('normalizes existing user and invitation emails during migration', function () {
    $user = User::factory()->create();
    $invitation = OrganizationInvitation::factory()->create();

    emailNormalizationMigration()->down();

    // Query-builder writes mimic mixed-case rows saved before model normalization existed.
    DB::table('users')->where('id', $user->id)->update(['email' => 'Existing.User@Example.com']);
    DB::table('organization_invitations')->where('id', $invitation->id)->update(['email' => 'Invited.User@Example.com']);

    emailNormalizationMigration()->up();

    $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'existing.user@example.com']);
    $this->assertDatabaseHas('organization_invitations', ['id' => $invitation->id, 'email' => 'invited.user@example.com']);
});

it('aborts before changing data when user emails collide after lowercasing', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $invitation = OrganizationInvitation::factory()->create();
    $membership = OrganizationMember::factory()
        ->for($first)
        ->permissions([SpacePermission::ApprovePosts])
        ->create();
    DB::table('sessions')->insert([
        'id' => 'duplicate-email-session',
        'user_id' => $first->id,
        'payload' => '',
        'last_activity' => now()->timestamp,
    ]);

    emailNormalizationMigration()->down();

    DB::table('users')->where('id', $first->id)->update(['email' => 'Duplicate@Example.com']);
    DB::table('users')->where('id', $second->id)->update(['email' => 'duplicate@example.com']);
    DB::table('organization_invitations')->where('id', $invitation->id)->update(['email' => 'Still.Mixed@Example.com']);

    expect(fn () => emailNormalizationMigration()->up())
        ->toThrow(RuntimeException::class, 'found 1 duplicate user email group(s)');

    $this->assertDatabaseHas('users', ['id' => $first->id, 'email' => 'Duplicate@Example.com']);
    $this->assertDatabaseHas('users', ['id' => $second->id, 'email' => 'duplicate@example.com']);
    $this->assertDatabaseHas('organization_members', [
        'id' => $membership->id,
        'user_id' => $first->id,
        'permissions' => json_encode([SpacePermission::ApprovePosts->value]),
    ]);
    $this->assertDatabaseHas('sessions', ['id' => 'duplicate-email-session', 'user_id' => $first->id]);
    $this->assertDatabaseHas('organization_invitations', ['id' => $invitation->id, 'email' => 'Still.Mixed@Example.com']);
});

it('detects invitation collisions within an organization only', function () {
    $first = OrganizationInvitation::factory()->create();
    $second = OrganizationInvitation::factory()->for($first->organization)->create();

    emailNormalizationMigration()->down();

    DB::table('organization_invitations')->where('id', $first->id)->update(['email' => 'Invitee@Example.com']);
    DB::table('organization_invitations')->where('id', $second->id)->update(['email' => 'invitee@example.com']);

    expect(fn () => emailNormalizationMigration()->up())
        ->toThrow(RuntimeException::class, 'found 0 duplicate user email group(s) and 1 duplicate organization invitation email group(s)');
});

it('allows the same normalized invitation email in different organizations', function () {
    $first = OrganizationInvitation::factory()->create();
    $second = OrganizationInvitation::factory()->create();

    emailNormalizationMigration()->down();

    DB::table('organization_invitations')->where('id', $first->id)->update(['email' => 'Invitee@Example.com']);
    DB::table('organization_invitations')->where('id', $second->id)->update(['email' => 'invitee@example.com']);

    emailNormalizationMigration()->up();

    $this->assertDatabaseHas('organization_invitations', ['id' => $first->id, 'email' => 'invitee@example.com']);
    $this->assertDatabaseHas('organization_invitations', ['id' => $second->id, 'email' => 'invitee@example.com']);
});

it('rejects mixed-case emails written without eloquent', function () {
    $user = User::factory()->create();
    $invitation = OrganizationInvitation::factory()->create();

    expect(fn () => DB::table('users')->where('id', $user->id)->update(['email' => 'Direct.User@Example.com']))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('organization_invitations')->where('id', $invitation->id)->update(['email' => 'Direct.Invite@Example.com']))
        ->toThrow(QueryException::class);
});
