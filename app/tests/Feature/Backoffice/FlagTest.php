<?php

use App\Features\AssistantChat;
use App\Features\Flags;
use App\Models\User;
use Laravel\Pennant\Feature;

// The test default keeps flags in memory, which does not last across the
// requests of one test. The database is also what a real server uses.
beforeEach(fn () => config(['pennant.default' => 'database']));

test('admin sees every flag with who has it', function () {
    $admin = User::factory()->admin()->create();
    Flags::setForPerson(AssistantChat::class, User::factory()->create(), true);
    // Someone who only opened the app has a stored "off", and is not counted.
    Feature::for(User::factory()->create())->active(AssistantChat::class);

    $this->actingAs($admin)
        ->get('/backoffice/flags')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('backoffice/flags')
            ->has('flags', count(Flags::ALL))
            ->where('flags.0.name', 'assistant')
            ->where('flags.0.label', 'Assistant')
            ->where('flags.0.everyone', false)
            ->where('flags.0.people', 1));
});

test('admin turns a flag on and off for everyone', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->post('/backoffice/flags/assistant', ['enabled' => true])
        ->assertRedirect();

    Feature::flushCache();
    expect(Flags::forEveryone(AssistantChat::class))->toBeTrue()
        ->and(Feature::for($user)->active(AssistantChat::class))->toBeTrue();

    $this->actingAs($admin)
        ->post('/backoffice/flags/assistant', ['enabled' => false])
        ->assertRedirect();

    Feature::flushCache();
    expect(Flags::forEveryone(AssistantChat::class))->toBeFalse()
        ->and(Feature::for($user)->active(AssistantChat::class))->toBeFalse();
});

test('admin turns a flag on and off for one user', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($admin)
        ->post("/backoffice/users/{$user->id}/flags/assistant", ['enabled' => true])
        ->assertRedirect();

    Feature::flushCache();
    expect(Feature::for($user)->active(AssistantChat::class))->toBeTrue()
        ->and(Feature::for($other)->active(AssistantChat::class))->toBeFalse();

    $this->actingAs($admin)
        ->post("/backoffice/users/{$user->id}/flags/assistant", ['enabled' => false])
        ->assertRedirect();

    Feature::flushCache();
    expect(Feature::for($user)->active(AssistantChat::class))->toBeFalse();
});

test('the user page shows the person\'s own flag apart from the switch for everyone', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();
    Flags::setForEveryone(AssistantChat::class, true);

    $this->actingAs($admin)
        ->get("/backoffice/users/{$user->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('flags.0.name', 'assistant')
            ->where('flags.0.everyone', true)
            ->where('flags.0.enabled', false));
});

test('an unknown flag is not found', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post('/backoffice/flags/nope', ['enabled' => true])
        ->assertNotFound();

    $this->actingAs($admin)
        ->post("/backoffice/users/{$admin->id}/flags/nope", ['enabled' => true])
        ->assertNotFound();
});

test('the switch needs a value', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/backoffice/flags/assistant', [])
        ->assertJsonValidationErrors('enabled');
});

test('non-admin users cannot see or change flags', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/backoffice/flags')->assertForbidden();
    $this->actingAs($user)->post('/backoffice/flags/assistant', ['enabled' => true])->assertForbidden();
    $this->actingAs($user)
        ->post("/backoffice/users/{$user->id}/flags/assistant", ['enabled' => true])
        ->assertForbidden();

    Feature::flushCache();
    expect(Flags::forEveryone(AssistantChat::class))->toBeFalse()
        ->and(Feature::for($user)->active(AssistantChat::class))->toBeFalse();
});
