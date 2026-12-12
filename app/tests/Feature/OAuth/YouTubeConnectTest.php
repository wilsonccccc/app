<?php

use App\Models\Space;
use App\Models\User;
use App\Services\OAuth\OAuthManager;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Http;

/**
 * YouTube is enabled the way every platform is: by having its OAuth keys set
 * (OAuthManager::isEnabled). Keep them unset in production until the YouTube
 * API Services compliance audit clears — until then YouTube locks every video
 * uploaded through the API to private, silently and with no appeal.
 *
 * Hiding the tile on the connect grid is presentation. These are the tests for
 * the gate itself.
 */
beforeEach(function () {
    config([
        'services.youtube.client_id' => 'youtube-client',
        'services.youtube.client_secret' => 'youtube-secret',
        'services.youtube.redirect_uri' => 'https://zilfu.test/oauth/callback',
        'services.youtube.scopes' => 'https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload',
    ]);
});

it('refuses a youtube connect while its keys are unset, even for the app owner', function () {
    disableSocial('youtube');

    foreach ([false, true] as $isAppOwner) {
        $user = $isAppOwner ? User::factory()->appOwner()->create() : User::factory()->create();
        $space = Space::factory()->for($user)->create();

        $response = $this->actingAs($user)
            ->withCookie('space_id', (string) $space->id)
            ->get('/oauth/redirect?social=youtube');

        $response->assertRedirect(SettingsPanel::accounts())
            ->assertSessionHas('oauth_error', 'YouTube is not available yet.');

        expect($response->headers->get('Location'))->not->toContain('accounts.google.com');
    }
});

it('sends anyone to google with an offline, re-consenting authorize url once its keys are set', function () {
    $space = Space::factory()->create();

    $location = $this->actingAs($space->user)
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
 * /oauth/callback carries neither the space nor the writer middleware and reads
 * a state minted minutes earlier, so a state issued while the social was on
 * would otherwise still complete a connect after it was switched off.
 */
it('refuses a youtube callback replayed after its keys were unset', function () {
    $space = Space::factory()->create();

    $state = OAuthState::encode('youtube', $space->id, $space->user->id);

    disableSocial('youtube');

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
it('shows why the connect was refused rather than a generic failure', function () {
    $space = Space::factory()->create();
    $owner = $space->user;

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

it('keeps youtube in the driver list the rest of the app reads while it is off', function () {
    disableSocial('youtube');

    $manager = app(OAuthManager::class);

    expect($manager->supported())->toContain('youtube')
        ->and($manager->enabled())->not->toContain('youtube')
        ->and($manager->isEnabled('youtube'))->toBeFalse()
        ->and($manager->isEnabled('threads'))->toBeTrue();
});
