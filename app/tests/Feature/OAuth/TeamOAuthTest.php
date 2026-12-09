<?php

use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function teamDistinctAccounts(Space $space, int $count): void
{
    $socials = ['threads', 'x', 'instagram', 'tiktok', 'facebook', 'linkedin', 'pinterest'];
    Account::factory()
        ->count($count)
        ->for($space)
        ->state(new Sequence(...array_slice(
            array_map(fn ($s) => ['social' => $s], $socials),
            0,
            $count
        )))
        ->create();
}

function teamFakeSubscribe(User $user, int $quantity): void
{
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => 'price_seat_test',
        'quantity' => $quantity,
    ]);
}

it('member triggering oauth redirect uses owner quota — allowed when owner has capacity', function () {
    $owner = User::factory()->create();
    teamFakeSubscribe($owner, 2);
    $space = Space::factory()->for($owner)->create();

    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => ['manage_accounts'], 'joined_at' => now()]);

    $response = $this->actingAs($member)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=threads');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->not->toBe(route('settings.subscription'));
});

it('member triggering oauth redirect uses owner quota — blocked when owner is at free limit', function () {
    $owner = User::factory()->create();
    $space = Space::factory()->for($owner)->create();
    teamDistinctAccounts($space, 2);

    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => ['manage_accounts'], 'joined_at' => now()]);

    $this->actingAs($member)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=threads')
        ->assertRedirect(route('settings.subscription'))
        ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'workspace owner'));
});

it('member triggering oauth redirect uses owner quota — blocked when owner is at paid capacity', function () {
    $owner = User::factory()->create();
    teamFakeSubscribe($owner, 1);
    $space = Space::factory()->for($owner)->create();
    teamDistinctAccounts($space, 3);

    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => ['manage_accounts'], 'joined_at' => now()]);

    $this->actingAs($member)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=facebook')
        ->assertRedirect(route('settings.subscription'))
        ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'workspace owner'));
});

it('members own quota is ignored when connecting in owner space', function () {
    $owner = User::factory()->create();
    teamFakeSubscribe($owner, 2);
    $space = Space::factory()->for($owner)->create();

    $member = User::factory()->create();
    $memberSpace = Space::factory()->for($member)->create();
    teamDistinctAccounts($memberSpace, 2);
    $space->members()->attach($member->id, ['permissions' => ['manage_accounts'], 'joined_at' => now()]);

    $response = $this->actingAs($member)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=threads');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->not->toBe(route('settings.subscription'));
});

it('member can complete oauth callback for a space they are a member of', function () {
    Storage::fake('s3');
    Queue::fake();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response([
            'access_token' => 'short-token',
        ]),
        'graph.threads.net/access_token*' => Http::response([
            'access_token' => 'long-token',
            'expires_in' => 5184000,
        ]),
        'graph.threads.net/v1.0/me*' => Http::response([
            'id' => '99999',
            'username' => 'memberconnected',
            'threads_profile_picture_url' => 'https://example.com/avatar.jpg',
        ]),
        'example.com/avatar.jpg' => Http::response($pixel),
    ]);

    $owner = User::factory()->create();
    $space = Space::factory()->for($owner)->create();

    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => ['manage_accounts'], 'joined_at' => now()]);

    $state = OAuthState::encode('threads', $space->id, $member->id);

    $this->actingAs($member)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->assertDatabaseHas('accounts', [
        'sid' => '99999',
        'social' => 'threads',
        'space_id' => $space->id,
    ]);
});

it('callback rejects when owner has hit free quota between redirect and callback', function () {
    Queue::fake();

    $owner = User::factory()->create();
    $space = Space::factory()->for($owner)->create();

    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => ['manage_accounts'], 'joined_at' => now()]);

    // State is generated when redirect was issued; in this test we simulate
    // that quota was exhausted on the owner's side after redirect.
    $state = OAuthState::encode('threads', $space->id, $member->id);

    // Fill owner's free quota now.
    teamDistinctAccounts($space, \App\Enums\Plan::Free->accountLimit());

    $this->actingAs($member)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'Workspace is at capacity. Ask the owner to upgrade to connect more.');

    // No new account beyond the seeded quota-fillers.
    expect(Account::query()->where('space_id', $space->id)->count())
        ->toBe(\App\Enums\Plan::Free->accountLimit());
});

it('non-owner accessing /settings/space is redirected to /posts', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $space = Space::factory()->for($owner)->create();

    $member = User::factory()->create(['onboarded_at' => now()]);
    $space->members()->attach($member->id, ['permissions' => ['manage_accounts'], 'joined_at' => now()]);

    $this->actingAs($member)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/settings/space')
        ->assertRedirect(route('posts'));
});

it('owner can still access /settings/space', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $space = Space::factory()->for($owner)->create();

    $this->actingAs($owner)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/settings/space')
        ->assertSuccessful();
});

it('non-owner accessing /settings/subscription is redirected to /posts', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $space = Space::factory()->for($owner)->create();

    $member = User::factory()->create(['onboarded_at' => now()]);
    $space->members()->attach($member->id, ['permissions' => ['manage_accounts'], 'joined_at' => now()]);

    $this->actingAs($member)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/settings/subscription')
        ->assertRedirect(route('posts'));
});

it('owner can still access /settings/subscription', function () {
    $owner = User::factory()->create(['onboarded_at' => now()]);
    $space = Space::factory()->for($owner)->create();

    $this->actingAs($owner)
        ->withUnencryptedCookie('space_id', (string) $space->id)
        ->get('/settings/subscription')
        ->assertSuccessful();
});
