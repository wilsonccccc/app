<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

it('grants administrator and app-owner access only to the specified user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->artisan('app:admin', ['user' => $user->id])
        ->expectsOutputToContain('Administrator access granted')
        ->assertSuccessful();

    expect($user->fresh()->isAdmin())->toBeTrue()
        ->and($user->fresh()->isAppOwner())->toBeTrue()
        ->and($other->fresh()->isAdmin())->toBeFalse();

    $this->actingAs($user->fresh())->get('/backoffice')
        ->assertRedirectToRoute('backoffice.users');
});

it('revokes administrator and app-owner access', function () {
    $user = User::factory()->admin()->create();

    $this->artisan('app:admin', ['user' => $user->id, '--revoke' => true])
        ->expectsOutputToContain('Administrator access revoked')
        ->assertSuccessful();

    expect($user->fresh()->isAdmin())->toBeFalse()
        ->and($user->fresh()->isAppOwner())->toBeFalse();

    $this->actingAs($user->fresh())->get('/backoffice')->assertForbidden();
});

it('fails for a nonexistent user without granting access to anyone', function () {
    $user = User::factory()->create();

    $this->artisan('app:admin', ['user' => $user->id + 1])
        ->expectsOutputToContain('not found')
        ->assertFailed();

    expect(DB::table('users')->where('is_admin', true)->exists())->toBeFalse();
});

it('rejects invalid user ids', function (string $id) {
    User::factory()->create();

    $this->artisan('app:admin', ['user' => $id])
        ->expectsOutputToContain('User ID must be a positive integer.')
        ->assertFailed();

    expect(DB::table('users')->where('is_admin', true)->exists())->toBeFalse();
})->with(['0', '-1', '1.5', '1e3', 'invalid', 'owner@example.com']);

it('defaults existing users to unprivileged when applying the migration', function () {
    $user = User::factory()->create();
    $migration = require database_path('migrations/2026_10_22_000000_add_is_admin_to_users_table.php');

    $migration->down();
    $migration->up();

    expect($user->fresh()->isAdmin())->toBeFalse()
        ->and($user->fresh()->isAppOwner())->toBeFalse();
});
