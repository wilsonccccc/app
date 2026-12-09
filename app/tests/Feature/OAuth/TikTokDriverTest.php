<?php

use App\Exceptions\OAuthRefreshException;
use App\Services\OAuth\Drivers\TikTokDriver;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.tiktok.client_key' => 'test-client-key',
        'services.tiktok.client_secret' => 'test-client-secret',
        'services.tiktok.redirect_uri' => 'https://app.test/oauth/callback',
        'services.tiktok.scopes' => 'user.info.basic,video.publish',
    ]);

    $this->driver = new TikTokDriver;
});

it('throws when token exchange returns 200 without an access token', function () {
    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'Authorization code is invalid.',
        ]),
    ]);

    $this->driver->exchange('bad-code');
})->throws(RuntimeException::class, 'TikTok token exchange failed: invalid_grant');

it('refreshes tokens', function () {
    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'access_token' => 'new-tiktok-token',
            'expires_in' => 86400,
            'refresh_token' => 'new-refresh-token',
        ]),
    ]);

    $result = $this->driver->refresh(['refresh_token' => 'old-refresh-token']);

    expect($result['access_token'])->toBe('new-tiktok-token')
        ->and($result['refresh_token'])->toBe('new-refresh-token');

    Http::assertSent(fn ($request) => $request->data()['grant_type'] === 'refresh_token'
        && $request->data()['refresh_token'] === 'old-refresh-token'
    );
});

it('throws OAuthRefreshException with requiresReconnect on invalid_grant 400', function () {
    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'Refresh token is invalid or expired.',
        ], 400),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'dead-refresh-token']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeTrue()
            ->and($e->errorCode)->toBe('invalid_grant');
    }
});

it('throws OAuthRefreshException with requiresReconnect when refresh returns 200 with an error body', function () {
    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'Refresh token is invalid or expired.',
        ]),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'dead-refresh-token']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeTrue()
            ->and($e->errorCode)->toBe('invalid_grant');
    }
});

it('throws OAuthRefreshException without requiresReconnect on transient 500', function () {
    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response(['error' => 'server_error'], 500),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'still-good']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeFalse();
    }
});
