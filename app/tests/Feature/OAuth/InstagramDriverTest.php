<?php

use App\Exceptions\OAuthConnectRefusedException;
use App\Exceptions\OAuthRefreshException;
use App\Services\OAuth\Drivers\InstagramDriver;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->driver = new InstagramDriver;
});

it('refuses personal accounts with an actionable message', function () {
    Http::fake([
        'graph.instagram.com/v22.0/me*' => Http::response([
            'error' => [
                'message' => 'Access is denied because the instagram account type is not business or creator.',
            ],
        ], 403),
    ]);

    expect(fn () => $this->driver->getUserProfile('personal-account-token'))
        ->toThrow(
            OAuthConnectRefusedException::class,
            'Instagram requires a Business or Creator account. Switch your account type in Instagram, then connect it again.',
        );
});

it('preserves unexpected profile failures for error reporting', function () {
    Http::fake([
        'graph.instagram.com/v22.0/me*' => Http::response([
            'error' => ['message' => 'An unexpected provider refusal.'],
        ], 403),
    ]);

    expect(fn () => $this->driver->getUserProfile('refused-token'))
        ->toThrow(RequestException::class, 'HTTP request returned status code 403');
});

it('refreshes tokens', function () {
    Http::fake([
        'graph.instagram.com/refresh_access_token*' => Http::response([
            'access_token' => 'refreshed-token',
            'expires_in' => 5184000,
        ]),
    ]);

    $result = $this->driver->refresh(['access_token' => 'old-token']);

    expect($result['access_token'])->toBe('refreshed-token')
        ->and($result['expires_in'])->toBe(5184000);
});

it('throws OAuthRefreshException with requiresReconnect on expired token 400', function () {
    Http::fake([
        'graph.instagram.com/refresh_access_token*' => Http::response([
            'error' => [
                'message' => 'Error validating access token: Session has expired.',
                'code' => 190,
            ],
        ], 400),
    ]);

    try {
        $this->driver->refresh(['access_token' => 'dead-token']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeTrue()
            ->and($e->errorCode)->toBe('190')
            ->and($e->getMessage())->toContain('Session has expired');
    }
});

it('throws OAuthRefreshException without requiresReconnect on transient 500', function () {
    Http::fake([
        'graph.instagram.com/refresh_access_token*' => Http::response(['error' => 'server_error'], 500),
    ]);

    try {
        $this->driver->refresh(['access_token' => 'still-good']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeFalse();
    }
});
