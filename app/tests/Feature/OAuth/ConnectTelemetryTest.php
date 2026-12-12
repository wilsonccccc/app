<?php

use App\Models\Account;
use App\Models\Space;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    Log::spy();
});

it('logs the step and reason when the redirect is blocked by quota', function () {
    $space = Space::factory()->create();

    Account::factory()->count(2)->for($space)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=tiktok')
        ->assertRedirect(route('settings.subscription'));

    Log::shouldHaveReceived('warning')->once()->with('OAuth connect failed', [
        'social' => 'tiktok',
        'step' => 'redirect',
        'reason' => 'quota_exceeded',
    ]);
});

it('logs the step and reason on an unusable oauth state', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->get('/oauth/callback?code=test-code&state=garbage')
        ->assertRedirect(SettingsPanel::accounts());

    Log::shouldHaveReceived('warning')->once()->with('OAuth connect failed', [
        'social' => null,
        'step' => 'callback',
        'reason' => 'invalid_state',
        'error' => null,
        'error_description' => null,
    ]);
});

/**
 * X bounces a refused authorization back to the callback with no state at all,
 * which used to hit decode()'s string parameter as null and 500 the request.
 */
it('reports a refused authorization instead of crashing on a missing state', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->get('/oauth/callback?error=access_denied&error_description=User+denied&state=')
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'Connection was cancelled or not authorized.');

    Log::shouldHaveReceived('warning')->once()->with('OAuth connect failed', [
        'social' => null,
        'step' => 'callback',
        'reason' => 'invalid_state',
        'error' => 'access_denied',
        'error_description' => 'User denied',
    ]);
});

it('does not crash when the callback arrives with no state parameter at all', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->get('/oauth/callback')
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error', 'Invalid OAuth state.');
});

it('logs the step and reason when the import session expired', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->get('/oauth/import/gone')
        ->assertRedirect(SettingsPanel::accounts());

    Log::shouldHaveReceived('warning')->once()->with('OAuth connect failed', [
        'social' => null,
        'step' => 'import',
        'reason' => 'session_expired',
    ]);
});

it('logs the step and reason when the import exceeds the plan quota', function () {
    $space = Space::factory()->create();

    Account::factory()->count(2)->for($space)->create();

    Cache::put('oauth_import:import-token', [
        'user_id' => $space->user->id,
        'space_id' => $space->id,
        'social' => 'facebook',
        'pages' => [
            ['id' => 'page-1', 'name' => 'Page One', 'picture' => null],
            ['id' => 'page-2', 'name' => 'Page Two', 'picture' => null],
        ],
        'redirect_to' => null,
    ], now()->addMinutes(10));

    $this->actingAs($space->user)
        ->post('/oauth/import/import-token', ['selected_sids' => ['page-1', 'page-2']])
        ->assertRedirect(route('oauth.import.show', 'import-token'));

    Log::shouldHaveReceived('warning')->once()->with('OAuth connect failed', [
        'social' => 'facebook',
        'step' => 'import',
        'reason' => 'quota_exceeded',
    ]);
});

/**
 * A social switched off by leaving its keys unset drops off in the same
 * structured shape as every other connect failure, so "nobody could connect
 * YouTube" and "nobody tried" stay distinguishable.
 */
it('logs the step and reason when a social is switched off', function () {
    disableSocial('youtube');

    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=youtube')
        ->assertRedirect(SettingsPanel::accounts());

    Log::shouldHaveReceived('warning')->once()->with('OAuth connect failed', [
        'social' => 'youtube',
        'step' => 'redirect',
        'reason' => 'not_enabled',
    ]);
});

it('logs the same refusal when a minted state is replayed at the callback', function () {
    disableSocial('youtube');

    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->get('/oauth/callback?code=test-code&state='.urlencode(OAuthState::encode('youtube', $space->id, $space->user->id)))
        ->assertRedirect(SettingsPanel::accounts());

    Log::shouldHaveReceived('warning')->once()->with('OAuth connect failed', [
        'social' => 'youtube',
        'step' => 'callback',
        'reason' => 'not_enabled',
    ]);
});
