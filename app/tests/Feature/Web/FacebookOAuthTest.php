<?php

use App\Models\Space;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('redirects to facebook oauth url', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=facebook')
        ->assertRedirect()
        ->assertRedirectContains('facebook.com/v22.0/dialog/oauth')
        ->assertRedirectContains('auth_type=rerequest');
});

it('redirects to import page with returned pages cached', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'graph.facebook.com/v22.0/oauth/access_token*' => Http::sequence()
            ->push(['access_token' => 'short-lived-token'])
            ->push(['access_token' => 'long-lived-token', 'expires_in' => 5184000]),
        'graph.facebook.com/v22.0/me/accounts*' => Http::response([
            'data' => [
                [
                    'id' => 'page-111',
                    'name' => 'My Page One',
                    'access_token' => 'page-token-111',
                    'picture' => ['data' => ['url' => 'https://example.com/page1.jpg']],
                ],
                [
                    'id' => 'page-222',
                    'name' => 'My Page Two',
                    'access_token' => 'page-token-222',
                    'picture' => ['data' => ['url' => 'https://example.com/page2.jpg']],
                ],
            ],
        ]),
        'graph.facebook.com/v22.0/me/permissions*' => Http::response([
            'data' => collect(explode(',', config('services.facebook.scopes')))
                ->map(fn (string $scope) => ['permission' => $scope, 'status' => 'granted'])
                ->all(),
        ]),
        'graph.facebook.com/v22.0/debug_token*' => Http::response([
            'data' => ['granular_scopes' => []],
        ]),
        'graph.facebook.com/v22.0/me*' => Http::response([
            'id' => 'fb-user-1',
            'name' => 'FB User',
        ]),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('facebook', $space->id, $space->user->id);

    $response = $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect();

    $location = $response->headers->get('Location');
    expect($location)->toContain('/oauth/import/');

    $token = basename(parse_url($location, PHP_URL_PATH));
    $payload = Cache::get("oauth_import:{$token}");

    expect($payload)->not->toBeNull()
        ->and($payload['social'])->toBe('facebook')
        ->and($payload['space_id'])->toBe($space->id)
        ->and($payload['user_id'])->toBe($space->user->id)
        ->and(collect($payload['pages'])->pluck('id')->all())->toBe(['page-111', 'page-222']);

    $this->assertDatabaseCount('accounts', 0);
});

function fakeSinglePageFacebookOAuth(): void
{
    Http::fake([
        'graph.facebook.com/v22.0/oauth/access_token*' => Http::sequence()
            ->push(['access_token' => 'short-lived-token'])
            ->push(['access_token' => 'long-lived-token', 'expires_in' => 5184000]),
        'graph.facebook.com/v22.0/me/accounts*' => Http::response([
            'data' => [
                [
                    'id' => 'page-111',
                    'name' => 'My Only Page',
                    'access_token' => 'page-token-111',
                ],
            ],
        ]),
        'graph.facebook.com/v22.0/me/permissions*' => Http::response([
            'data' => collect(explode(',', config('services.facebook.scopes')))
                ->map(fn (string $scope) => ['permission' => $scope, 'status' => 'granted'])
                ->all(),
        ]),
        'graph.facebook.com/v22.0/debug_token*' => Http::response([
            'data' => ['granular_scopes' => []],
        ]),
        'graph.facebook.com/v22.0/me*' => Http::response([
            'id' => 'fb-user-1',
            'name' => 'FB User',
        ]),
    ]);
}

it('skips the import page and connects directly when only one page is returned', function () {
    Storage::fake('s3');
    Queue::fake();

    fakeSinglePageFacebookOAuth();

    $space = Space::factory()->create();
    $state = OAuthState::encode('facebook', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->assertDatabaseHas('accounts', [
        'sid' => 'page-111',
        'social' => 'facebook',
        'space_id' => $space->id,
        'display_name' => 'My Only Page',
        'is_active' => true,
    ]);

    Queue::assertPushed(\App\Jobs\SubscribeFacebookWebhooks::class);
});

it('does not auto-import a single page connected to another space', function () {
    Storage::fake('s3');
    Queue::fake();

    fakeSinglePageFacebookOAuth();

    $space = Space::factory()->create();
    $otherSpace = Space::factory()->create();

    \App\Models\Account::factory()->facebook()->create([
        'space_id' => $otherSpace->id,
        'sid' => 'page-111',
    ]);

    $state = OAuthState::encode('facebook', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');

    $this->assertDatabaseMissing('accounts', [
        'sid' => 'page-111',
        'space_id' => $space->id,
    ]);
});

it('tells the user to tick their pages when none were granted', function () {
    Http::fake([
        'graph.facebook.com/v22.0/oauth/access_token*' => Http::sequence()
            ->push(['access_token' => 'short-lived-token'])
            ->push(['access_token' => 'long-lived-token', 'expires_in' => 5184000]),
        'graph.facebook.com/v22.0/me/permissions*' => Http::response([
            'data' => collect(explode(',', config('services.facebook.scopes')))
                ->map(fn (string $scope) => ['permission' => $scope, 'status' => 'granted'])
                ->all(),
        ]),
        'graph.facebook.com/v22.0/me/accounts*' => Http::response(['data' => []]),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('facebook', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', [
            'title' => 'No Facebook Pages were shared with Zilfu.',
            'description' => 'Reconnect and tick every Facebook Page you want to manage.',
        ]);

    $this->assertDatabaseCount('accounts', 0);
});

it('rejects the connection when a facebook permission was declined', function () {
    Http::fake([
        'graph.facebook.com/v22.0/oauth/access_token*' => Http::sequence()
            ->push(['access_token' => 'short-lived-token'])
            ->push(['access_token' => 'long-lived-token', 'expires_in' => 5184000]),
        'graph.facebook.com/v22.0/me/permissions*' => Http::response([
            'data' => collect(explode(',', config('services.facebook.scopes')))
                ->map(fn (string $scope) => [
                    'permission' => $scope,
                    'status' => $scope === 'pages_read_user_content' ? 'declined' : 'granted',
                ])
                ->all(),
        ]),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('facebook', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', [
            'title' => "Facebook didn't grant every permission Zilfu needs.",
            'description' => 'Missing permission: Read comments and shares. Reconnect and keep every permission checked on the Facebook screen.',
        ]);

    $this->assertDatabaseCount('accounts', 0);
});

it('honors redirect_to when auto-importing a single page', function () {
    Storage::fake('s3');
    Queue::fake();

    fakeSinglePageFacebookOAuth();

    $space = Space::factory()->create();
    $state = OAuthState::encode('facebook', $space->id, $space->user->id, '/posts');

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect('/posts')
        ->assertSessionHas('oauth_success');
});

it('rejects a reconnect when the authorized login does not include the expected page', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'graph.facebook.com/v22.0/oauth/access_token*' => Http::sequence()
            ->push(['access_token' => 'short-lived-token'])
            ->push(['access_token' => 'long-lived-token', 'expires_in' => 5184000]),
        'graph.facebook.com/v22.0/me/accounts*' => Http::response([
            'data' => [
                [
                    'id' => 'page-111',
                    'name' => 'Wrong Login Page',
                    'access_token' => 'page-token-111',
                    'picture' => ['data' => ['url' => null]],
                ],
            ],
        ]),
        'graph.facebook.com/v22.0/me/permissions*' => Http::response([
            'data' => collect(explode(',', config('services.facebook.scopes')))
                ->map(fn (string $scope) => ['permission' => $scope, 'status' => 'granted'])
                ->all(),
        ]),
        'graph.facebook.com/v22.0/debug_token*' => Http::response([
            'data' => ['granular_scopes' => []],
        ]),
    ]);

    $space = Space::factory()->create();

    $flagged = \App\Models\Account::factory()->for($space)->create([
        'sid' => 'page-999',
        'social' => 'facebook',
        'handler' => 'Expected Page',
        'disconnected_at' => now()->subDay(),
    ]);

    $healthy = \App\Models\Account::factory()->for($space)->create([
        'sid' => 'page-888',
        'social' => 'facebook',
        'handler' => 'Healthy Page',
    ]);

    $state = OAuthState::encode('facebook', $space->id, $space->user->id, null, null, 'page-999');

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');

    expect(\App\Models\Account::where('sid', 'page-111')->exists())->toBeFalse()
        ->and($flagged->refresh()->disconnected_at)->not->toBeNull()
        ->and($healthy->refresh()->disconnected_at)->toBeNull();
});
