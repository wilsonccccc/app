<?php

use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

test('email sign-in records activity without changing the profile timestamp', function () {
    $user = User::factory()->create();
    $updatedAt = $user->updated_at;

    $this->travel(2)->days();

    $this->post('/signin', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/posts');

    expect($user->fresh()->last_activity_at?->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($user->fresh()->updated_at)->toEqual($updatedAt);
});

test('signup records the first activity', function () {
    $this->post('/signup', [
        'name' => 'Test User',
        'email' => 'new@example.com',
        'password' => 'password123',
    ])->assertRedirect('/paywall');

    expect(User::query()->where('email', 'new@example.com')->firstOrFail()->last_activity_at?->toDateTimeString())
        ->toBe(now()->toDateTimeString());
});

test('failed sign-in leaves activity unrecorded', function () {
    $user = User::factory()->create();

    $this->post('/signin', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    expect($user->fresh()->last_activity_at)->toBeNull();
});

test('web activity is stamped once per 24 hours and passive partial reloads are ignored', function () {
    $this->travelTo(Carbon::parse('2026-09-27 12:00:00'));
    $user = User::factory()->create(['onboarded_at' => now()]);
    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/session')->assertOk();
    expect($user->fresh()->last_activity_at?->toDateTimeString())->toBe(now()->toDateTimeString());

    $this->travel(23)->hours();
    $this->get('/session')->assertOk();
    expect($user->fresh()->last_activity_at?->toDateTimeString())->toBe(now()->subHours(23)->toDateTimeString());

    $this->travel(2)->hours();
    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'posts',
        'X-Inertia-Partial-Data' => 'platform_incidents',
    ])->get('/posts')->assertOk();
    expect($user->fresh()->last_activity_at?->toDateTimeString())->toBe(now()->subHours(25)->toDateTimeString());

    $this->flushHeaders()->get('/session')->assertOk();
    expect($user->fresh()->last_activity_at?->toDateTimeString())->toBe(now()->toDateTimeString());
});

test('authenticated API requests record activity but background requests do not', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->getJson('/api/health')->assertOk();
    expect($user->fresh()->last_activity_at)->toBeNull();

    $this->withToken($token)->getJson('/api/health')->assertOk();
    expect($user->fresh()->last_activity_at)->toBeNull();

    $this->withToken($token)->getJson('/api/session')->assertOk();
    expect($user->fresh()->last_activity_at?->toDateTimeString())->toBe(now()->toDateTimeString());
});

test('admin impersonation does not record activity for the impersonated user', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->post("/backoffice/users/{$user->id}/impersonate")
        ->assertRedirect();

    $this->get('/session')->assertOk();

    expect($user->fresh()->last_activity_at)->toBeNull();
});
