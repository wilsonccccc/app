<?php

use App\Exceptions\OAuthRefreshException;
use App\Models\Account;
use App\Services\OAuth\OAuthManager;
use Illuminate\Support\Facades\Http;

it('does not refresh a YouTube token that still has comfortably more than a job budget left', function () {
    Http::fake();

    $account = Account::factory()->create([
        'social' => 'youtube',
        'session' => json_encode([
            'access_token' => 'live-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addSeconds(3599)->toIso8601String(),
        ]),
    ]);

    app(OAuthManager::class)->ensureFreshToken($account);

    Http::assertNothingSent();

    expect(json_decode($account->fresh()->session, true)['access_token'])->toBe('live-token');
});

it('refreshes a YouTube token once it falls inside the declared window', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'renewed-token',
            'expires_in' => 3599,
        ]),
    ]);

    $account = Account::factory()->create([
        'social' => 'youtube',
        'session' => json_encode([
            'access_token' => 'stale-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addSeconds(600)->toIso8601String(),
        ]),
    ]);

    app(OAuthManager::class)->ensureFreshToken($account);

    expect(json_decode($account->fresh()->session, true)['access_token'])->toBe('renewed-token');
});

/**
 * The factory state is the one every other YouTube test builds on, so it has to
 * sit outside the declared window: a state that renewed on touch would fire an
 * HTTP call from any test that merely owns a channel.
 */
it('leaves the factory youtube state alone', function () {
    Http::fake();

    app(OAuthManager::class)->ensureFreshToken(Account::factory()->youtube()->create());

    Http::assertNothingSent();
});

it('still refreshes a long-lived platform token an hour out, keeping the default margin', function () {
    Http::fake(['*' => Http::response(['access_token' => 'renewed', 'expires_in' => 5_184_000])]);

    $account = Account::factory()->create([
        'social' => 'threads',
        'session' => json_encode([
            'access_token' => 'live-token',
            'expires_at' => now()->addSeconds(3599)->toIso8601String(),
        ]),
    ]);

    app(OAuthManager::class)->ensureFreshToken($account);

    Http::assertSentCount(1);
});

/**
 * ensureFreshToken asks twice — once before the lock and once inside it — and
 * every publish, comment, analytics and import job goes through it, so the
 * answer must not cost a container resolve each time.
 */
it('answers the declared window the same way however often it is asked', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'renewed', 'expires_in' => 3599]),
    ]);

    $manager = app(OAuthManager::class);

    $healthy = Account::factory()->youtube()->create();

    $manager->ensureFreshToken($healthy);
    $manager->ensureFreshToken($healthy);

    Http::assertNothingSent();

    $stale = Account::factory()->youtube()->create([
        'session' => json_encode([
            'access_token' => 'stale-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addSeconds(600)->toIso8601String(),
        ]),
    ]);

    $manager->ensureFreshToken($stale);

    expect(json_decode($stale->fresh()->session, true)['access_token'])->toBe('renewed');
});

it('refuses every connect rather than opening a social when no keys are set', function () {
    foreach (app(OAuthManager::class)->supported() as $social) {
        disableSocial($social);
    }

    $manager = app(OAuthManager::class);

    expect($manager->enabled())->toBe([])
        ->and($manager->isEnabled('youtube'))->toBeFalse()
        ->and($manager->isEnabled('threads'))->toBeFalse();
});

it('refuses an expired token on a disabled social without disconnecting the account', function () {
    disableSocial('youtube');

    Http::fake();

    $account = Account::factory()->youtube()->create([
        'session' => json_encode([
            'access_token' => 'expired-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->subMinute()->toIso8601String(),
        ]),
    ]);

    expect(fn () => app(OAuthManager::class)->ensureFreshToken($account))
        ->toThrow(OAuthRefreshException::class, "YouTube is not available right now, so this account's connection could not be renewed.");

    Http::assertNothingSent();

    expect($account->fresh()->disconnected_at)->toBeNull();
});

/**
 * Inside the renewal margin the token still works. With no credentials to
 * renew it, using it as is beats failing a post that would have gone out.
 */
it('keeps using a disabled social\'s token until it actually expires', function () {
    disableSocial('x');

    Http::fake();

    $account = Account::factory()->x()->create([
        'session' => json_encode([
            'access_token' => 'still-valid-token',
            'refresh_token' => 'refresh-token',
            'expires_at' => now()->addMinutes(10)->toIso8601String(),
        ]),
    ]);

    app(OAuthManager::class)->ensureFreshToken($account);

    Http::assertNothingSent();

    expect(json_decode($account->fresh()->session, true)['access_token'])->toBe('still-valid-token')
        ->and($account->fresh()->disconnected_at)->toBeNull();
});
