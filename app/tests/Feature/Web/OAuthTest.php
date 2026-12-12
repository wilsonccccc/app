<?php

use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\OAuth\OAuthManager;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config([
        'services.x.client_id' => 'test-x-client',
        'services.x.client_secret' => 'test-x-secret',
        'services.x.redirect_uri' => 'https://app.test/oauth/callback',
        'services.x.scopes' => 'tweet.read tweet.write users.read offline.access media.write',
    ]);
});

it('redirects to threads oauth url', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=threads')
        ->assertRedirect()
        ->assertRedirectContains('threads.net/oauth/authorize');
});

it('rejects unsupported social', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=fakebook')
        ->assertSessionHasErrors('social');
});

it('creates account on callback', function () {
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
            'id' => '12345',
            'username' => 'testuser',
            'threads_profile_picture_url' => 'https://example.com/avatar.jpg',
        ]),
        'example.com/avatar.jpg' => Http::response($pixel),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('threads', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->assertDatabaseHas('accounts', [
        'sid' => '12345',
        'social' => 'threads',
        'space_id' => $space->id,
        'handler' => 'testuser',
    ]);

    $account = Account::where('sid', '12345')->first();
    $rawAvatar = $account->getRawOriginal('avatar');
    expect($rawAvatar)->toStartWith('images/')->toEndWith('.jpg');
    expect($account->avatar)->toContain($rawAvatar);
    Storage::disk('s3')->assertExists($rawAvatar);
});

it('updates existing account on callback', function () {
    Storage::fake('s3');
    Queue::fake();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response([
            'access_token' => 'short-token',
        ]),
        'graph.threads.net/access_token*' => Http::response([
            'access_token' => 'new-long-token',
            'expires_in' => 5184000,
        ]),
        'graph.threads.net/v1.0/me*' => Http::response([
            'id' => '12345',
            'username' => 'updateduser',
            'threads_profile_picture_url' => 'https://example.com/new-avatar.jpg',
        ]),
        'example.com/new-avatar.jpg' => Http::response($pixel),
    ]);

    $space = Space::factory()->create();
    Account::factory()->for($space)->create([
        'sid' => '12345',
        'social' => 'threads',
        'handler' => 'olduser',
    ]);

    $state = OAuthState::encode('threads', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts());

    $account = Account::where('sid', '12345')->first();
    expect(Account::where('sid', '12345')->where('space_id', $space->id)->count())->toBe(1);
    expect($account->handler)->toBe('updateduser');
    $rawAvatar = $account->getRawOriginal('avatar');
    expect($rawAvatar)->toStartWith('images/')->toEndWith('.jpg');
    expect($account->avatar)->toContain($rawAvatar);
    Storage::disk('s3')->assertExists($rawAvatar);
});

it('clears disconnected_at when reconnecting', function () {
    Storage::fake('s3');
    Queue::fake();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short']),
        'graph.threads.net/access_token*' => Http::response([
            'access_token' => 'long',
            'expires_in' => 5184000,
        ]),
        'graph.threads.net/v1.0/me*' => Http::response([
            'id' => '99999',
            'username' => 'reconnected',
            'threads_profile_picture_url' => 'https://example.com/avatar.jpg',
        ]),
        'example.com/avatar.jpg' => Http::response($pixel),
    ]);

    $space = Space::factory()->create();
    Account::factory()->for($space)->create([
        'sid' => '99999',
        'social' => 'threads',
        'handler' => 'reconnected',
        'disconnected_at' => now()->subDay(),
    ]);

    $state = OAuthState::encode('threads', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts());

    expect(Account::where('sid', '99999')->first()->disconnected_at)->toBeNull();
});

it('rejects connecting an account already connected to another space', function () {
    Storage::fake('s3');
    Queue::fake();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short']),
        'graph.threads.net/access_token*' => Http::response([
            'access_token' => 'long',
            'expires_in' => 5184000,
        ]),
        'graph.threads.net/v1.0/me*' => Http::response([
            'id' => '12345',
            'username' => 'testuser',
            'threads_profile_picture_url' => 'https://example.com/avatar.jpg',
        ]),
        'example.com/avatar.jpg' => Http::response($pixel),
    ]);

    $otherSpace = Space::factory()->create();
    Account::factory()->for($otherSpace)->create([
        'sid' => '12345',
        'social' => 'threads',
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('threads', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');

    expect(Account::where('sid', '12345')->where('space_id', $space->id)->count())->toBe(0);
});

it('allows connecting an account that was disconnected from another space', function () {
    Storage::fake('s3');
    Queue::fake();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short']),
        'graph.threads.net/access_token*' => Http::response([
            'access_token' => 'long',
            'expires_in' => 5184000,
        ]),
        'graph.threads.net/v1.0/me*' => Http::response([
            'id' => '12345',
            'username' => 'testuser',
            'threads_profile_picture_url' => 'https://example.com/avatar.jpg',
        ]),
        'example.com/avatar.jpg' => Http::response($pixel),
    ]);

    $otherSpace = Space::factory()->create();
    Account::factory()->for($otherSpace)->create([
        'sid' => '12345',
        'social' => 'threads',
        'disconnected_at' => now()->subDay(),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('threads', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->assertDatabaseHas('accounts', [
        'sid' => '12345',
        'social' => 'threads',
        'space_id' => $space->id,
    ]);
});

it('reports connection failures to sentry', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['error' => 'invalid_grant'], 500),
    ]);

    $captured = null;
    $client = Mockery::mock(\Sentry\ClientInterface::class)->shouldIgnoreMissing();
    $client->shouldReceive('captureException')
        ->once()
        ->andReturnUsing(function (\Throwable $exception) use (&$captured) {
            $captured = $exception;

            return null;
        });
    \Sentry\SentrySdk::getCurrentHub()->bindClient($client);

    $space = Space::factory()->create();
    $state = OAuthState::encode('threads', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'Failed to connect account.');

    expect($captured)->toBeInstanceOf(\Illuminate\Http\Client\RequestException::class);
    expect(Account::where('space_id', $space->id)->count())->toBe(0);
});

it('rejects tampered state', function () {
    $space = Space::factory()->create();
    $tampered = base64_encode('{"social":"threads","space_id":'.$space->id.'}.fake');

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$tampered}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');
});

it('rejects other user space', function () {
    $space = Space::factory()->create();
    $other = User::factory()->create();
    $state = OAuthState::encode('threads', $space->id, $other->id);

    $this->actingAs($other)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'Space not found.');
});

it('rejects state encoded for a different user', function () {
    $space = Space::factory()->create();
    $other = User::factory()->create();
    $state = OAuthState::encode('threads', $space->id, $space->user->id);

    $this->actingAs($other)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'Session mismatch.');
});

it('encodes the reconnect account sid into the redirect state', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create([
        'sid' => 'sid-42',
        'social' => 'threads',
        'disconnected_at' => now(),
    ]);

    $response = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/oauth/redirect?social=threads&reconnect={$account->id}")
        ->assertRedirect();

    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect(OAuthState::decode($query['state'])['reconnect_sid'])->toBe('sid-42');
});

/**
 * The end of the bug this guards: X refuses an authorize request whose `state`
 * runs past 500 characters and answers with its own error page, so an X
 * reconnect — the longest state the app produces — has to clear that ceiling
 * before it ever leaves us.
 */
it('keeps an X reconnect redirect under the state length X accepts', function () {
    $space = Space::factory()->create();

    $account = Account::factory()->for($space)->create([
        'social' => 'x',
        'sid' => '1234567890123456789',
    ]);

    $response = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/oauth/redirect?social=x&reconnect={$account->id}&redirect_to=".urlencode('/spaces/'.$space->id.'/posts'));

    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect(strlen($query['state']))->toBeLessThan(500)
        ->and(OAuthState::decode($query['state'])['reconnect_sid'])->toBe('1234567890123456789');
});

it('offers X for new connections and reconnects once its keys are set', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=x')
        ->assertRedirectContains('x.com/i/oauth2/authorize');

    $account = Account::factory()->for($space)->x()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/oauth/redirect?social=x&reconnect={$account->id}")
        ->assertRedirectContains('x.com/i/oauth2/authorize');
});

it('connects a new X account', function () {
    Queue::fake();
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'access_token' => 'x-token',
            'refresh_token' => 'x-refresh',
            'expires_in' => 7200,
        ]),
        'api.x.com/2/users/me*' => Http::response([
            'data' => ['id' => 'x-profile-new', 'username' => 'newcomer'],
        ]),
    ]);

    $space = Space::factory()->create();

    $location = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=x')
        ->headers->get('Location');

    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    $this->actingAs($space->user)
        ->get('/oauth/callback?code=test-code&state='.urlencode($query['state']))
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    expect($space->accounts()->where('social', 'x')->sole()->sid)->toBe('x-profile-new');
});

/**
 * Leaving a platform's keys unset is how it is switched off, for everyone and
 * for reconnects too: there is no app for the provider to authorize against.
 */
it('refuses connects and reconnects for a social whose keys are unset, even for the app owner', function () {
    disableSocial('x');

    foreach ([false, true] as $isAppOwner) {
        $user = $isAppOwner ? User::factory()->appOwner()->create() : User::factory()->create();
        $space = Space::factory()->for($user)->create();
        $account = Account::factory()->for($space)->x()->create();

        foreach (['', "&reconnect={$account->id}"] as $reconnect) {
            $this->actingAs($user)
                ->withCookie('space_id', (string) $space->id)
                ->get('/oauth/redirect?social=x'.$reconnect)
                ->assertRedirect(SettingsPanel::accounts())
                ->assertSessionHas('oauth_error', 'X is not available yet.');
        }
    }
});

it('treats a blank key as unset', function () {
    config(['services.x.client_secret' => '']);

    $manager = app(OAuthManager::class);

    expect($manager->isEnabled('x'))->toBeFalse()
        ->and($manager->enabled())->not->toContain('x')
        ->and($manager->supported())->toContain('x');
});

it('reads the TikTok client key in place of a client id', function () {
    $manager = app(OAuthManager::class);

    expect($manager->isEnabled('tiktok'))->toBeTrue();

    disableSocial('tiktok');

    expect($manager->isEnabled('tiktok'))->toBeFalse();
});

it('refuses an unregistered social however its config looks', function () {
    config(['services.myspace' => ['client_id' => 'id', 'client_secret' => 'secret']]);

    expect(app(OAuthManager::class)->isEnabled('myspace'))->toBeFalse();
});

/**
 * /oauth/callback reads a state minted minutes earlier, so a state issued while
 * the social was on must not complete a connect after its keys were removed.
 */
it('refuses an X callback once its keys are unset', function () {
    $space = Space::factory()->create();

    foreach ([null, 'x-profile-1'] as $reconnectSid) {
        $state = OAuthState::encode('x', $space->id, $space->user->id, null, null, $reconnectSid);

        disableSocial('x');

        $this->actingAs($space->user)
            ->get('/oauth/callback?code=test-code&state='.urlencode($state))
            ->assertRedirect(SettingsPanel::accounts())
            ->assertSessionHas('oauth_error', 'X is not available yet.');
    }

    expect($space->accounts()->where('social', 'x')->exists())->toBeFalse();
});

it('shares exactly the socials whose keys are set as connect_socials', function () {
    disableSocial('youtube');

    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertInertia(fn ($page) => $page
            ->where('connect_socials', ['threads', 'tiktok', 'facebook', 'instagram', 'pinterest', 'linkedin', 'x']));
});

it('reconnects an existing X account when X authorizes the same profile', function () {
    Queue::fake();
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'access_token' => 'new-x-token',
            'refresh_token' => 'new-x-refresh',
            'expires_in' => 7200,
        ]),
        'api.x.com/2/users/me*' => Http::response([
            'data' => ['id' => 'x-profile-1', 'username' => 'reconnected'],
        ]),
    ]);

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->x()->create([
        'sid' => 'x-profile-1',
        'disconnected_at' => now()->subDay(),
    ]);

    $location = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/oauth/redirect?social=x&reconnect={$account->id}")
        ->headers->get('Location');

    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    $this->actingAs($space->user)
        ->get('/oauth/callback?code=test-code&state='.urlencode($query['state']))
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    expect($account->fresh()->disconnected_at)->toBeNull()
        ->and($account->fresh()->handler)->toBe('reconnected')
        ->and(json_decode($account->fresh()->session, true)['access_token'])->toBe('new-x-token')
        ->and($space->accounts()->where('social', 'x')->count())->toBe(1);
});

it('refuses an X reconnect when a different profile is authorized', function () {
    Queue::fake();
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'access_token' => 'wrong-x-token',
            'expires_in' => 7200,
        ]),
        'api.x.com/2/users/me*' => Http::response([
            'data' => ['id' => 'different-profile', 'username' => 'someone_else'],
        ]),
    ]);

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->x()->create([
        'sid' => 'x-profile-1',
        'disconnected_at' => now()->subDay(),
    ]);

    $location = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/oauth/redirect?social=x&reconnect={$account->id}")
        ->headers->get('Location');

    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    $this->actingAs($space->user)
        ->get('/oauth/callback?code=test-code&state='.urlencode($query['state']))
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');

    expect($account->fresh()->disconnected_at)->not->toBeNull()
        ->and($space->accounts()->where('social', 'x')->count())->toBe(1);
});

it('ignores a reconnect id that belongs to another social', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create([
        'sid' => 'sid-42',
        'social' => 'tiktok',
    ]);

    $response = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/oauth/redirect?social=threads&reconnect={$account->id}")
        ->assertRedirect();

    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect(OAuthState::decode($query['state'])['reconnect_sid'])->toBeNull();
});

it('rejects a reconnect that authorized a different profile', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short']),
        'graph.threads.net/access_token*' => Http::response([
            'access_token' => 'long',
            'expires_in' => 5184000,
        ]),
        'graph.threads.net/v1.0/me*' => Http::response([
            'id' => '55555',
            'username' => 'brandaccount',
            'threads_profile_picture_url' => null,
        ]),
    ]);

    $space = Space::factory()->create();
    Account::factory()->for($space)->create([
        'sid' => '99999',
        'social' => 'threads',
        'handler' => 'personal',
        'disconnected_at' => now()->subDay(),
    ]);

    $state = OAuthState::encode('threads', $space->id, $space->user->id, null, null, '99999');

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');

    expect(Account::where('sid', '55555')->exists())->toBeFalse()
        ->and(Account::where('sid', '99999')->first()->disconnected_at)->not->toBeNull();
});

it('clears the flag when the reconnect authorizes the expected profile', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short']),
        'graph.threads.net/access_token*' => Http::response([
            'access_token' => 'long',
            'expires_in' => 5184000,
        ]),
        'graph.threads.net/v1.0/me*' => Http::response([
            'id' => '99999',
            'username' => 'personal',
            'threads_profile_picture_url' => null,
        ]),
    ]);

    $space = Space::factory()->create();
    Account::factory()->for($space)->create([
        'sid' => '99999',
        'social' => 'threads',
        'handler' => 'personal',
        'disconnected_at' => now()->subDay(),
    ]);

    $state = OAuthState::encode('threads', $space->id, $space->user->id, null, null, '99999');

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    expect(Account::where('sid', '99999')->first()->disconnected_at)->toBeNull();
});

/**
 * Disconnected accounts keep their plan slot by design, so a free user whose
 * accounts are all connected is at the limit exactly when one of them breaks.
 * Gating the reconnect there would leave them no way to repair it but to pay.
 */
it('allows a reconnect when the free plan is already at its account limit', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create([
        'sid' => 'sid-42',
        'social' => 'threads',
        'disconnected_at' => now(),
    ]);
    Account::factory()->for($space)->create(['social' => 'tiktok']);

    expect(app(App\Services\AccountQuota::class)->requiresUpgradeToConnect($space->user))->toBeTrue();

    $response = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/oauth/redirect?social=threads&reconnect={$account->id}")
        ->assertRedirect();

    expect($response->headers->get('Location'))->not->toBe(route('settings.subscription'));

    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect(OAuthState::decode($query['state'])['reconnect_sid'])->toBe('sid-42');
});

it('still blocks a plain connect when the free plan is at its account limit', function () {
    $space = Space::factory()->create();
    Account::factory()->for($space)->create(['social' => 'threads']);
    Account::factory()->for($space)->create(['social' => 'tiktok']);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=linkedin')
        ->assertRedirect(route('settings.subscription'))
        ->assertSessionHas('error', fn ($message) => str_contains($message, 'free limit'));
});

it('completes a reconnect callback when the plan is at its account limit', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short']),
        'graph.threads.net/access_token*' => Http::response([
            'access_token' => 'long',
            'expires_in' => 5184000,
        ]),
        'graph.threads.net/v1.0/me*' => Http::response([
            'id' => '99999',
            'username' => 'personal',
            'threads_profile_picture_url' => null,
        ]),
    ]);

    $space = Space::factory()->create();
    Account::factory()->for($space)->create([
        'sid' => '99999',
        'social' => 'threads',
        'handler' => 'personal',
        'disconnected_at' => now()->subDay(),
    ]);
    Account::factory()->for($space)->create(['social' => 'tiktok']);

    $state = OAuthState::encode('threads', $space->id, $space->user->id, null, null, '99999');

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    expect(Account::where('sid', '99999')->first()->disconnected_at)->toBeNull()
        ->and($space->user->accounts()->count())->toBe(2);
});

/**
 * The carve-out keys off an account the space actually holds, so a stale or
 * forged sid must fall back to the normal capacity error rather than becoming
 * a way past the limit.
 */
it('ignores a reconnect sid that matches no account when at the limit', function () {
    Queue::fake();

    $space = Space::factory()->create();
    Account::factory()->for($space)->create(['social' => 'threads']);
    Account::factory()->for($space)->create(['social' => 'tiktok']);

    $state = OAuthState::encode('threads', $space->id, $space->user->id, null, null, 'not-a-real-sid');

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'Workspace is at capacity. Upgrade to connect more.');
});

/**
 * The import refusal names what is left and how to get more, in both shapes:
 * only the one with slots remaining mentions deselecting.
 *
 * Stashed inline rather than through AccountImportTest's helper: that file owns
 * the import flow, this one only guards the copy the connect flow ends on.
 */
it('tells an over-selecting import how many slots are left, or to upgrade', function () {
    $space = Space::factory()->create();
    Account::factory()->for($space)->create(['social' => 'threads']);

    $token = 'tok-import-trial';

    Cache::put("oauth_import:{$token}", [
        'user_id' => $space->user->id,
        'space_id' => $space->id,
        'social' => 'facebook',
        'pages' => [
            ['id' => 'page-1', 'name' => 'One', 'access_token' => 't1', 'picture' => null, 'expires_in' => 5184000],
            ['id' => 'page-2', 'name' => 'Two', 'access_token' => 't2', 'picture' => null, 'expires_in' => 5184000],
        ],
        'redirect_to' => null,
    ], now()->addMinutes(10));

    // One of the two free slots is spent, so two new pages is one too many.
    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", ['selected_sids' => ['page-1', 'page-2']])
        ->assertRedirect(route('oauth.import.show', $token))
        ->assertSessionHas('oauth_error', 'Your plan has 1 account slot left. Deselect some or upgrade.');

    Account::factory()->for($space)->create(['social' => 'tiktok']);

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", ['selected_sids' => ['page-1']])
        ->assertRedirect(route('oauth.import.show', $token))
        ->assertSessionHas('oauth_error', 'Your plan is at its account limit. Upgrade to connect more.');

    $this->assertDatabaseMissing('accounts', ['sid' => 'page-1']);
});
