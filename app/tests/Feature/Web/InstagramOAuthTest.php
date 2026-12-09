<?php

use App\Models\Account;
use App\Models\Space;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('redirects to instagram oauth url', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=instagram')
        ->assertRedirect()
        ->assertRedirectContains('instagram.com/oauth/authorize')
        ->assertRedirectContains('instagram_business_manage_insights');
});

it('creates instagram account on callback', function () {
    Storage::fake('s3');
    Queue::fake();

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'api.instagram.com/oauth/access_token' => Http::response([
            'access_token' => 'short-token',
            'user_id' => 'ig-12345',
        ]),
        'graph.instagram.com/access_token*' => Http::response([
            'access_token' => 'long-token',
            'expires_in' => 5184000,
        ]),
        'graph.instagram.com/v22.0/me*' => Http::response([
            'id' => 'ig-12345',
            'username' => 'instauser',
            'profile_picture_url' => 'https://example.com/ig-avatar.jpg',
        ]),
        'example.com/ig-avatar.jpg' => Http::response($pixel),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('instagram', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->assertDatabaseHas('accounts', [
        'sid' => 'ig-12345',
        'social' => 'instagram',
        'space_id' => $space->id,
        'handler' => 'instauser',
    ]);

    $account = Account::where('sid', 'ig-12345')->first();
    $session = json_decode($account->session, true);
    expect($session['access_token'])->toBe('long-token');
});

it('explains that personal instagram accounts cannot connect', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'api.instagram.com/oauth/access_token' => Http::response([
            'access_token' => 'short-token',
            'user_id' => 'ig-12345',
        ]),
        'graph.instagram.com/access_token*' => Http::response([
            'access_token' => 'long-token',
            'expires_in' => 5184000,
        ]),
        'graph.instagram.com/v22.0/me*' => Http::response([
            'error' => [
                'message' => 'Access is denied because the instagram account type is not business or creator.',
            ],
        ], 403),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('instagram', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas(
            'oauth_error',
            'Instagram requires a Business or Creator account. Switch your account type in Instagram, then connect it again.',
        );

    expect(Account::where('space_id', $space->id)->exists())->toBeFalse();
});
