<?php

use App\Models\Account;
use Illuminate\Support\Facades\Http;

it('refreshes tokens expiring within 1 hour', function () {
    Http::fake([
        'graph.threads.net/refresh_access_token*' => Http::response([
            'access_token' => 'refreshed-token',
            'expires_in' => 5184000,
        ]),
    ]);

    $account = Account::factory()->threads()->create([
        'session' => json_encode([
            'access_token' => 'old-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ]),
    ]);

    $this->artisan('oauth:refresh')
        ->expectsOutputToContain('Refreshed 1 token(s)')
        ->assertSuccessful();

    $session = json_decode($account->fresh()->session, true);
    expect($session['access_token'])->toBe('refreshed-token');
});

it('refreshes tokens expiring within the 3 day window', function () {
    Http::fake([
        'graph.threads.net/refresh_access_token*' => Http::response([
            'access_token' => 'refreshed-token',
            'expires_in' => 5184000,
        ]),
    ]);

    $account = Account::factory()->threads()->create([
        'session' => json_encode([
            'access_token' => 'old-token',
            'expires_at' => now()->addDays(2)->toIso8601String(),
        ]),
    ]);

    $this->artisan('oauth:refresh')
        ->expectsOutputToContain('Refreshed 1 token(s)')
        ->assertSuccessful();

    $session = json_decode($account->fresh()->session, true);
    expect($session['access_token'])->toBe('refreshed-token');
});

it('marks threads account disconnected on expired token 400', function () {
    Http::fake([
        'graph.threads.net/refresh_access_token*' => Http::response([
            'error' => [
                'message' => 'Error validating access token: Session has expired.',
                'code' => 190,
            ],
        ], 400),
    ]);

    $account = Account::factory()->threads()->create([
        'session' => json_encode([
            'access_token' => 'dead-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ]),
    ]);

    $this->artisan('oauth:refresh')
        ->expectsOutputToContain('Refreshed 0 token(s)')
        ->assertSuccessful();

    expect($account->fresh()->disconnected_at)->not->toBeNull();
});

it('skips tokens not expiring soon', function () {
    $account = Account::factory()->threads()->create([
        'session' => json_encode([
            'access_token' => 'good-token',
            'expires_at' => now()->addDays(30)->toIso8601String(),
        ]),
    ]);

    $this->artisan('oauth:refresh')
        ->expectsOutputToContain('Refreshed 0 token(s)')
        ->assertSuccessful();

    $session = json_decode($account->fresh()->session, true);
    expect($session['access_token'])->toBe('good-token');
});

it('force refreshes tokens even when not expiring soon', function () {
    Http::fake([
        'graph.threads.net/refresh_access_token*' => Http::response([
            'access_token' => 'refreshed-token',
            'expires_in' => 5184000,
        ]),
    ]);

    $account = Account::factory()->threads()->create([
        'session' => json_encode([
            'access_token' => 'good-token',
            'expires_at' => now()->addDays(30)->toIso8601String(),
        ]),
    ]);

    $this->artisan('oauth:refresh --force')
        ->expectsOutputToContain('Refreshed 1 token(s)')
        ->assertSuccessful();

    $session = json_decode($account->fresh()->session, true);
    expect($session['access_token'])->toBe('refreshed-token');
});

it('handles refresh failure gracefully', function () {
    Http::fake([
        'graph.threads.net/refresh_access_token*' => Http::response([], 400),
    ]);

    Account::factory()->threads()->create([
        'session' => json_encode([
            'access_token' => 'bad-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ]),
    ]);

    $this->artisan('oauth:refresh')
        ->expectsOutputToContain('Refreshed 0 token(s)')
        ->assertSuccessful();
});

it('marks X account disconnected on invalid_request 400', function () {
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'error' => 'invalid_request',
            'error_description' => 'Value passed for the token was invalid.',
        ], 400),
    ]);

    $account = Account::factory()->x()->create([
        'session' => json_encode([
            'access_token' => 'old-x-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
            'refresh_token' => 'dead-x-refresh',
        ]),
    ]);

    $this->artisan('oauth:refresh')->assertSuccessful();

    expect($account->fresh()->disconnected_at)->not->toBeNull();
});

it('skips already-disconnected accounts', function () {
    Http::fake();

    Account::factory()->x()->create([
        'session' => json_encode([
            'access_token' => 'old-x-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
            'refresh_token' => 'whatever',
        ]),
        'disconnected_at' => now()->subHour(),
    ]);

    $this->artisan('oauth:refresh')
        ->expectsOutputToContain('Refreshed 0 token(s)')
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('refreshes linkedin tokens expiring within 1 hour', function () {
    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'rotated-li-token',
            'expires_in' => 5184000,
            'refresh_token' => 'rotated-li-refresh',
            'refresh_token_expires_in' => 31536000,
        ]),
    ]);

    $account = Account::factory()->linkedin()->create([
        'session' => json_encode([
            'access_token' => 'old-li-token',
            'expires_at' => now()->addMinutes(45)->toIso8601String(),
            'refresh_token' => 'old-li-refresh',
        ]),
    ]);

    $this->artisan('oauth:refresh')
        ->expectsOutputToContain('Refreshed 1 token(s)')
        ->assertSuccessful();

    $session = json_decode($account->fresh()->session, true);
    expect($session['access_token'])->toBe('rotated-li-token')
        ->and($session['refresh_token'])->toBe('rotated-li-refresh');
});

/**
 * A platform switched off by leaving its keys unset has nothing to refresh
 * with. Its accounts are left exactly as they are, so they carry on once the
 * keys are back instead of every customer having to reconnect.
 */
it('leaves the tokens of a disabled social alone', function () {
    disableSocial('threads');

    Http::fake();

    $account = Account::factory()->threads()->create([
        'session' => json_encode([
            'access_token' => 'old-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ]),
    ]);

    $this->artisan('oauth:refresh')
        ->expectsOutputToContain('Refreshed 0 token(s)')
        ->assertSuccessful();

    Http::assertNothingSent();

    expect(json_decode($account->fresh()->session, true)['access_token'])->toBe('old-token')
        ->and($account->fresh()->disconnected_at)->toBeNull();
});
