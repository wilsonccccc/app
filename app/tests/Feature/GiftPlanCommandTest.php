<?php

use App\Models\Space;
use App\Models\User;

it('gifts unlimited accounts to a user', function () {
    $user = User::factory()->create();

    $this->artisan('plan:gift', ['email' => $user->email])
        ->expectsOutputToContain('Gifted unlimited plan access')
        ->assertSuccessful();

    expect($user->fresh()->hasGiftedPlan())->toBeTrue();
});

it('finds a user when the supplied email has different casing', function () {
    $user = User::factory()->create(['email' => 'gifted.user@example.com']);

    $this->artisan('plan:gift', ['email' => 'Gifted.User@Example.com'])
        ->expectsOutputToContain('Gifted unlimited plan access')
        ->assertSuccessful();

    expect($user->fresh()->hasGiftedPlan())->toBeTrue();
});

it('revokes a gifted plan', function () {
    $user = User::factory()->gifted()->create();

    $this->artisan('plan:gift', ['email' => $user->email, '--revoke' => true])
        ->expectsOutputToContain('revoked')
        ->assertSuccessful();

    expect($user->fresh()->hasGiftedPlan())->toBeFalse();
});

it('consumes grandfathering when gifting and suspends the member when revoked', function () {
    $owner = User::factory()->create();
    $space = Space::factory()->for($owner)->create();
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, [
        'joined_at' => now(),
        'free_plan_grandfathered_at' => now(),
    ]);

    $this->artisan('plan:gift', ['email' => $owner->email])->assertSuccessful();

    $membership = $space->organization->allMembers()->firstOrFail()->pivot;
    expect($membership->free_plan_grandfathered_at)->toBeNull()
        ->and($membership->quota_suspended_at)->toBeNull();

    $this->artisan('plan:gift', ['email' => $owner->email, '--revoke' => true])->assertSuccessful();

    $membership = $space->organization->allMembers()->firstOrFail()->pivot;
    expect($membership->free_plan_grandfathered_at)->toBeNull()
        ->and($membership->quota_suspended_at)->not->toBeNull();
});

it('fails for nonexistent email', function () {
    $this->artisan('plan:gift', ['email' => 'nobody@example.com'])
        ->expectsOutputToContain('not found')
        ->assertFailed();
});
