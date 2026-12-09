<?php

use App\Models\Space;
use App\Models\User;
use App\Services\OAuth\OAuthManager;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Http;

/**
 * YouTube is built, registered and posted to like any other platform, but it is
 * not offered to anyone yet: the YouTube API Services compliance audit is
 * separate from the OAuth verification we hold, and until it clears every video
 * uploaded through the API is locked to private by YouTube — silently, with no
 * error and no appeal.
 *
 * The rollout list is config('oauth.connect_enabled'); the app owner bypasses
 * it, holding the developer grants while the audit is pending. Hiding the tile
 * on the connect grid is presentation. These are the tests for the gate itself.
 */
beforeEach(function () {
    config([
        'services.youtube.client_id' => 'youtube-client',
        'services.youtube.client_secret' => 'youtube-secret',
        'services.youtube.redirect_uri' => 'https://zilfu.test/oauth/callback',
        'services.youtube.scopes' => 'https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload',
    ]);
});

it('refuses a youtube connect for an ordinary user', function () {
    $space = Space::factory()->create();

    $response = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=youtube');

    $response->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'YouTube is not available yet.');

    expect($response->headers->get('Location'))->not->toContain('accounts.google.com');
});

it('sends the app owner to google with an offline, re-consenting authorize url', function () {
    $owner = User::factory()->appOwner()->create();
    $space = Space::factory()->for($owner)->create();

    $location = $this->actingAs($owner)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=youtube')
        ->headers->get('Location');

    expect($location)->toContain('accounts.google.com/o/oauth2/v2/auth');

    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $params);

    expect($params['access_type'])->toBe('offline')
        ->and($params['prompt'])->toBe('consent')
        ->and($params['response_type'])->toBe('code')
        ->and($params['scope'])->toBe('https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload');
});

/**
 * The one-line GA flip, executed. Nothing else in the gate has to move for
 * YouTube to become connectable by everyone.
 */
it('opens the connect to everyone once youtube joins the rollout list', function () {
    config(['oauth.connect_enabled' => [...config('oauth.connect_enabled'), 'youtube']]);

    $space = Space::factory()->create();

    $location = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=youtube')
        ->headers->get('Location');

    expect($location)->toContain('accounts.google.com/o/oauth2/v2/auth');
});

/**
 * /oauth/callback carries neither the space nor the writer middleware and reads
 * a state minted minutes earlier, so a state issued while the social was on
 * would otherwise still complete a connect after it was switched off.
 */
it('refuses a replayed youtube callback for an ordinary user', function () {
    $space = Space::factory()->create();

    $state = OAuthState::encode('youtube', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get('/oauth/callback?code=test-code&state='.urlencode($state))
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'YouTube is not available yet.');

    expect($space->accounts()->where('social', 'youtube')->exists())->toBeFalse();
});

/**
 * The driver's own refusals are worded for the person who started the connect,
 * so they have to survive the callback. The catch-all below them replaced both
 * with "Failed to connect account." — including the likeliest failure on this
 * flow, a Google account that simply has no channel.
 */
it('shows the owner why the connect was refused rather than a generic failure', function () {
    $owner = User::factory()->appOwner()->create();
    $space = Space::factory()->for($owner)->create();

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'yt-access-token',
            'expires_in' => 3599,
            'refresh_token' => 'yt-refresh-token',
            'scope' => 'https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload',
        ]),
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => []]),
    ]);

    $state = OAuthState::encode('youtube', $space->id, $owner->id);

    $this->actingAs($owner)
        ->get('/oauth/callback?code=test-code&state='.urlencode($state))
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'This Google account has no YouTube channel. Create one on YouTube, then connect it here.');

    expect($space->accounts()->where('social', 'youtube')->exists())->toBeFalse();
});

it('keeps youtube in the driver list the rest of the app reads', function () {
    $manager = app(OAuthManager::class);

    expect($manager->supported())->toContain('youtube')
        ->and($manager->connectEnabled())->not->toContain('youtube')
        ->and($manager->connectableBy(User::factory()->create(), 'youtube'))->toBeFalse()
        ->and($manager->connectableBy(User::factory()->appOwner()->create(), 'youtube'))->toBeTrue()
        ->and($manager->connectableBy(null, 'youtube'))->toBeFalse()
        ->and($manager->connectableBy(User::factory()->create(), 'threads'))->toBeTrue();
});
