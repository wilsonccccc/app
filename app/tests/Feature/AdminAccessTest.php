<?php

use App\Models\User;

it('does not grant privileges through signup fields or an administrator-looking email', function () {
    $this->post('/signup', [
        'name' => 'New User',
        'email' => 'owner@example.com',
        'password' => 'password123',
        'is_admin' => true,
        'is_app_owner' => true,
    ])->assertRedirect('/paywall');

    $user = User::where('email', 'owner@example.com')->sole();
    $target = User::factory()->create();

    expect($user->email_verified_at)->toBeNull()
        ->and($user->isAdmin())->toBeFalse()
        ->and($user->isAppOwner())->toBeFalse();

    $this->get('/backoffice')->assertForbidden();
    $this->post("/backoffice/users/{$target->id}/impersonate")->assertForbidden();
    $this->delete("/backoffice/users/{$target->id}")->assertForbidden();
    $this->assertDatabaseHas('users', ['id' => $target->id]);
});

it('prevents mass assignment of administrator access', function () {
    $user = User::create([
        'name' => 'New User',
        'email' => 'member@example.com',
        'password' => 'password123',
        'is_admin' => true,
    ]);

    expect($user->fresh()->isAdmin())->toBeFalse()
        ->and($user->fresh()->isAppOwner())->toBeFalse();
});

it('keeps privileges attached to the user record when email addresses change', function () {
    $admin = User::factory()->admin()->create(['email' => 'owner@example.com']);
    $admin->update(['email' => 'changed@example.com']);
    $other = User::factory()->create(['email' => 'owner@example.com']);

    expect($admin->fresh()->isAdmin())->toBeTrue()
        ->and($admin->fresh()->isAppOwner())->toBeTrue()
        ->and($other->isAdmin())->toBeFalse()
        ->and($other->isAppOwner())->toBeFalse();

    $this->actingAs($admin->fresh())
        ->get('/backoffice')->assertRedirectToRoute('backoffice.users');
    $this->actingAs($other)->get('/backoffice')->assertForbidden();
});
