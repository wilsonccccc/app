<?php

use App\Exceptions\OAuthRefreshException;
use App\Services\OAuth\Drivers\ThreadsDriver;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->driver = new ThreadsDriver;
});

it('refreshes tokens', function () {
    Http::fake([
        'graph.threads.net/refresh_access_token*' => Http::response([
            'access_token' => 'refreshed-token',
            'expires_in' => 5184000,
        ]),
    ]);

    $result = $this->driver->refresh(['access_token' => 'old-token']);

    expect($result['access_token'])->toBe('refreshed-token')
        ->and($result['expires_in'])->toBe(5184000);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'refresh_access_token')
        && str_contains($request->url(), 'grant_type=th_refresh_token')
        && str_contains($request->url(), 'access_token=old-token')
    );
});

it('throws OAuthRefreshException with requiresReconnect on expired token 400', function () {
    Http::fake([
        'graph.threads.net/refresh_access_token*' => Http::response([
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
        'graph.threads.net/refresh_access_token*' => Http::response(['error' => 'server_error'], 500),
    ]);

    try {
        $this->driver->refresh(['access_token' => 'still-good']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeFalse();
    }
});
