<?php

use App\Models\Account;
use App\Models\Space;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('redirects to tiktok oauth url', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=tiktok')
        ->assertRedirect()
        ->assertRedirectContains('tiktok.com/v2/auth/authorize')
        ->assertRedirectContains('user.info.profile');
});

it('redirects with error when user denies authorization', function () {
    Http::fake();
    Log::spy();

    $space = Space::factory()->create();
    $state = OAuthState::encode('tiktok', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?error=access_denied&error_reason=user_denied&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'Connection was cancelled or not authorized.');

    Log::shouldHaveReceived('warning')->once()->with('OAuth connect failed', [
        'social' => 'tiktok',
        'step' => 'callback',
        'reason' => 'cancelled',
        'error' => 'access_denied',
        'error_reason' => 'user_denied',
        'error_description' => null,
    ]);

    Http::assertNothingSent();
});

it('rejects the connection when the user deselects scopes on the consent screen', function () {
    Exceptions::fake();
    Log::spy();

    config()->set('services.tiktok.scopes', 'user.info.basic,user.info.profile,video.publish,video.upload,video.list');

    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'access_token' => 'tiktok-access-token',
            'expires_in' => 86400,
            'refresh_token' => 'tiktok-refresh-token',
            'scope' => 'user.info.basic,video.upload,video.list',
        ]),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('tiktok', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=auth-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', [
            'title' => "TikTok didn't grant every permission Zilfu needs.",
            'description' => 'Missing permissions: Read your username, Publish videos. Reconnect and keep every permission checked on the TikTok screen.',
        ]);

    expect(Account::count())->toBe(0);

    Log::shouldHaveReceived('warning')->once()->with('OAuth connect failed', [
        'social' => 'tiktok',
        'step' => 'callback',
        'reason' => 'scope_denied',
        'missing' => ['user.info.profile', 'video.publish'],
    ]);

    Exceptions::assertNothingReported();
});

it('creates tiktok account on callback', function () {
    Storage::fake('s3');
    Queue::fake();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'access_token' => 'tiktok-access-token',
            'expires_in' => 86400,
            'refresh_token' => 'tiktok-refresh-token',
        ]),
        'open.tiktokapis.com/v2/user/info/*' => Http::response([
            'data' => [
                'user' => [
                    'open_id' => 'tt-12345',
                    'display_name' => 'TikTok User',
                    'avatar_url' => 'https://example.com/tt-avatar.jpg',
                    'username' => 'tiktokuser',
                ],
            ],
        ]),
        'example.com/tt-avatar.jpg' => Http::response($pixel),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('tiktok', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->assertDatabaseHas('accounts', [
        'sid' => 'tt-12345',
        'social' => 'tiktok',
        'space_id' => $space->id,
        'handler' => 'tiktokuser',
    ]);

    $account = Account::where('sid', 'tt-12345')->first();
    $session = json_decode($account->session, true);
    expect($session['refresh_token'])->toBe('tiktok-refresh-token');
});

it('ignores a replayed callback instead of re-exchanging a spent code', function () {
    Storage::fake('s3');
    Queue::fake();
    Log::spy();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::sequence()
            ->push([
                'access_token' => 'tiktok-access-token',
                'expires_in' => 86400,
                'refresh_token' => 'tiktok-refresh-token',
            ])
            ->push(['error' => 'invalid_grant']),
        'open.tiktokapis.com/v2/user/info/*' => Http::response([
            'data' => [
                'user' => [
                    'open_id' => 'tt-12345',
                    'display_name' => 'TikTok User',
                    'avatar_url' => 'https://example.com/tt-avatar.jpg',
                    'username' => 'tiktokuser',
                ],
            ],
        ]),
        'example.com/tt-avatar.jpg' => Http::response($pixel),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('tiktok', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionMissing('oauth_error')
        ->assertSessionMissing('oauth_success');

    expect(Account::where('social', 'tiktok')->count())->toBe(1);

    /**
     * The replay never reached the token endpoint, so the invalid_grant
     * response queued behind the good one is still sitting unused.
     */
    Http::assertSentCount(3);

    Log::shouldHaveReceived('warning')->once()->with('OAuth connect failed', [
        'social' => 'tiktok',
        'step' => 'callback',
        'reason' => 'code_replayed',
    ]);
});

/**
 * The guard sits after the cheap refusals so none of them burns the code: a
 * connect blocked by capacity has to stay retryable once there is room.
 */
it('leaves the code spendable when the callback is refused before the exchange', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'access_token' => 'tiktok-access-token',
            'expires_in' => 86400,
            'refresh_token' => 'tiktok-refresh-token',
        ]),
        'open.tiktokapis.com/v2/user/info/*' => Http::response([
            'data' => [
                'user' => [
                    'open_id' => 'tt-12345',
                    'display_name' => 'TikTok User',
                    'avatar_url' => 'https://example.com/tt-avatar.jpg',
                    'username' => 'tiktokuser',
                ],
            ],
        ]),
        'example.com/tt-avatar.jpg' => Http::response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC')),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('tiktok', $space->id, $space->user->id);

    $full = Account::factory()->count(2)->for($space)->create();

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'Workspace is at capacity. Upgrade to connect more.');

    Http::assertNothingSent();

    $full->each->delete();

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->assertDatabaseHas('accounts', [
        'sid' => 'tt-12345',
        'social' => 'tiktok',
        'space_id' => $space->id,
    ]);
});
