<?php

use App\Exceptions\OAuthRefreshException;
use App\Services\OAuth\Drivers\PinterestDriver;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.pinterest.client_id' => 'test-client-id',
        'services.pinterest.client_secret' => 'test-client-secret',
        'services.pinterest.redirect_uri' => 'https://app.test/oauth/callback',
        'services.pinterest.scopes' => 'pins:read,pins:write,boards:read,user_accounts:read',
    ]);

    $this->driver = new PinterestDriver;
});

it('generates the auth url', function () {
    $url = $this->driver->getAuthUrl('test-state');

    expect($url)->toContain('https://www.pinterest.com/oauth/')
        ->and($url)->toContain('client_id=test-client-id')
        ->and($url)->toContain('response_type=code')
        ->and($url)->toContain('state=test-state');
});

it('exchanges a code for tokens', function () {
    Http::fake([
        'api.pinterest.com/v5/oauth/token' => Http::response([
            'access_token' => 'pin-access-token',
            'expires_in' => 2592000,
            'refresh_token' => 'pin-refresh-token',
        ]),
    ]);

    $result = $this->driver->exchange('auth-code-123');

    expect($result['access_token'])->toBe('pin-access-token')
        ->and($result['expires_in'])->toBe(2592000)
        ->and($result['refresh_token'])->toBe('pin-refresh-token');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/v5/oauth/token')
        && $request->data()['grant_type'] === 'authorization_code'
        && $request->data()['code'] === 'auth-code-123'
        && str_contains($request->header('Authorization')[0], 'Basic ')
    );
});

it('refreshes tokens', function () {
    Http::fake([
        'api.pinterest.com/v5/oauth/token' => Http::response([
            'access_token' => 'new-access-token',
            'expires_in' => 2592000,
            'refresh_token' => 'new-refresh-token',
        ]),
    ]);

    $result = $this->driver->refresh([
        'refresh_token' => 'old-refresh-token',
    ]);

    expect($result['access_token'])->toBe('new-access-token')
        ->and($result['refresh_token'])->toBe('new-refresh-token');

    Http::assertSent(fn ($request) => $request->data()['grant_type'] === 'refresh_token'
        && $request->data()['refresh_token'] === 'old-refresh-token'
    );
});

it('throws OAuthRefreshException with requiresReconnect on 401 auth failure', function () {
    Http::fake([
        'api.pinterest.com/v5/oauth/token' => Http::response([
            'code' => 2,
            'message' => 'Authentication failed.',
        ], 401),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'dead-refresh-token']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeTrue()
            ->and($e->errorCode)->toBe('2')
            ->and($e->getMessage())->toContain('Authentication failed');
    }
});

it('throws OAuthRefreshException with requiresReconnect on 400 invalid grant', function () {
    Http::fake([
        'api.pinterest.com/v5/oauth/token' => Http::response([
            'code' => 7,
            'message' => 'Refresh token is invalid or expired.',
        ], 400),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'bad-refresh-token']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeTrue()
            ->and($e->errorCode)->toBe('7');
    }
});

it('throws OAuthRefreshException without requiresReconnect on transient 500', function () {
    Http::fake([
        'api.pinterest.com/v5/oauth/token' => Http::response([
            'code' => 12,
            'message' => 'Something went wrong on our end.',
        ], 500),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'still-good']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeFalse();
    }
});

it('fetches user profile', function () {
    Http::fake([
        'api.pinterest.com/v5/user_account' => Http::response([
            'username' => 'pinner42',
            'profile_image' => 'https://i.pinimg.com/avatars/pinner42.jpg',
        ]),
    ]);

    $result = $this->driver->getUserProfile('pin-access-token');

    expect($result['id'])->toBe('pinner42')
        ->and($result['username'])->toBe('pinner42')
        ->and($result['avatar_url'])->toBe('https://i.pinimg.com/avatars/pinner42.jpg');
});
