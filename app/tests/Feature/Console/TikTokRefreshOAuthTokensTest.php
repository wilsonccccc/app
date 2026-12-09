<?php

use App\Models\Account;
use Illuminate\Support\Facades\Http;

it('preserves refresh_token when refreshing tiktok tokens', function () {
    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'access_token' => 'new-tiktok-token',
            'expires_in' => 86400,
            'refresh_token' => 'new-refresh-token',
        ]),
    ]);

    $account = Account::factory()->tiktok()->create([
        'session' => json_encode([
            'access_token' => 'old-tiktok-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
            'refresh_token' => 'old-refresh-token',
        ]),
    ]);

    $this->artisan('oauth:refresh')
        ->expectsOutputToContain('Refreshed 1 token(s)')
        ->assertSuccessful();

    $session = json_decode($account->fresh()->session, true);
    expect($session['access_token'])->toBe('new-tiktok-token')
        ->and($session['refresh_token'])->toBe('new-refresh-token');
});

it('keeps existing refresh_token if new one is not returned', function () {
    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'access_token' => 'new-tiktok-token',
            'expires_in' => 86400,
        ]),
    ]);

    $account = Account::factory()->tiktok()->create([
        'session' => json_encode([
            'access_token' => 'old-tiktok-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
            'refresh_token' => 'old-refresh-token',
        ]),
    ]);

    $this->artisan('oauth:refresh')
        ->expectsOutputToContain('Refreshed 1 token(s)')
        ->assertSuccessful();

    $session = json_decode($account->fresh()->session, true);
    expect($session['refresh_token'])->toBe('old-refresh-token');
});
