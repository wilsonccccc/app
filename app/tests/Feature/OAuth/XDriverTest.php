<?php

use App\Exceptions\OAuthRefreshException;
use App\Services\OAuth\Drivers\XDriver;
use App\Services\OAuth\OAuthState;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.x.client_id' => 'test-client-id',
        'services.x.client_secret' => 'test-client-secret',
        'services.x.redirect_uri' => 'https://app.test/oauth/callback',
        'services.x.scopes' => 'tweet.read tweet.write users.read offline.access media.write',
    ]);

    $this->driver = new XDriver;
});

it('generates the auth url with a PKCE challenge matching the verifier it later exchanges', function () {
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'access_token' => 'x-access-token',
            'expires_in' => 7200,
        ]),
    ]);

    $state = OAuthState::encode('x', 1, 1);

    $url = $this->driver->getAuthUrl($state);

    expect($url)->toContain('https://x.com/i/oauth2/authorize')
        ->and($url)->toContain('client_id=test-client-id')
        ->and($url)->toContain('response_type=code')
        ->and($url)->toContain('code_challenge_method=S256')
        ->and($url)->toContain('code_challenge=');

    parse_str(parse_url($url, PHP_URL_QUERY), $params);

    $this->driver->exchange('auth-code-123', ['state' => $state]);

    $verifier = Http::recorded()->first()[0]->data()['code_verifier'];

    $expectedChallenge = rtrim(strtr(
        base64_encode(hash('sha256', $verifier, true)),
        '+/',
        '-_'
    ), '=');

    expect($params['code_challenge'])->toBe($expectedChallenge);
});

/**
 * The verifier used to travel inside the state, which pushed a reconnect past
 * the 500 characters X accepts and made it answer with an error page instead
 * of a consent screen. The state must now reach X exactly as it was handed in.
 */
it('sends the state to X untouched and keeps it under the 500 character limit', function () {
    $state = OAuthState::encode('x', 999999, 999999, null, null, '1234567890123456789');

    $url = $this->driver->getAuthUrl($state);

    parse_str(parse_url($url, PHP_URL_QUERY), $params);

    expect($params['state'])->toBe($state)
        ->and(strlen($params['state']))->toBeLessThan(500);
});

it('exchanges a code for tokens using the PKCE verifier stashed at redirect time', function () {
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'access_token' => 'x-access-token',
            'expires_in' => 7200,
            'refresh_token' => 'x-refresh-token',
        ]),
    ]);

    $state = OAuthState::encode('x', 1, 1);
    $this->driver->getAuthUrl($state);

    $result = $this->driver->exchange('auth-code-123', ['state' => $state]);

    expect($result['access_token'])->toBe('x-access-token')
        ->and($result['expires_in'])->toBe(7200)
        ->and($result['refresh_token'])->toBe('x-refresh-token');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/2/oauth2/token')
        && $request->data()['grant_type'] === 'authorization_code'
        && $request->data()['code'] === 'auth-code-123'
        && $request->data()['code_verifier'] !== ''
        && str_contains($request->header('Authorization')[0], 'Basic ')
    );
});

/**
 * A flow that was already mid-authorize when the verifier moved server-side
 * comes back with one in its state, and has to still complete.
 */
it('falls back to a code verifier carried in the state', function () {
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'access_token' => 'x-access-token',
            'expires_in' => 7200,
        ]),
    ]);

    $this->driver->exchange('auth-code-123', ['code_verifier' => 'verifier-abc']);

    Http::assertSent(fn ($request) => $request->data()['code_verifier'] === 'verifier-abc');
});

it('throws when exchanging without a code verifier', function () {
    $this->driver->exchange('auth-code-123');
})->throws(RuntimeException::class, 'Missing PKCE code_verifier');

it('refreshes tokens', function () {
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'access_token' => 'new-access-token',
            'expires_in' => 7200,
            'refresh_token' => 'new-refresh-token',
        ]),
    ]);

    $result = $this->driver->refresh(['refresh_token' => 'old-refresh-token']);

    expect($result['access_token'])->toBe('new-access-token')
        ->and($result['refresh_token'])->toBe('new-refresh-token');

    Http::assertSent(fn ($request) => $request->data()['grant_type'] === 'refresh_token'
        && $request->data()['refresh_token'] === 'old-refresh-token'
    );
});

it('throws OAuthRefreshException with requiresReconnect on invalid_request 400', function () {
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'error' => 'invalid_request',
            'error_description' => 'Value passed for the token was invalid.',
        ], 400),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'dead-refresh-token']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeTrue()
            ->and($e->errorCode)->toBe('invalid_request');
    }
});

it('throws OAuthRefreshException with requiresReconnect on invalid_grant 400', function () {
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'error' => 'invalid_grant',
        ], 400),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'dead']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeTrue();
    }
});

it('throws OAuthRefreshException without requiresReconnect on transient 500', function () {
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response(['error' => 'server_error'], 500),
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
        'api.x.com/2/users/me*' => Http::response([
            'data' => [
                'id' => '987654321',
                'username' => 'jane_doe',
                'profile_image_url' => 'https://pbs.twimg.com/profile_images/jane.jpg',
            ],
        ]),
    ]);

    $result = $this->driver->getUserProfile('x-access-token');

    expect($result['id'])->toBe('987654321')
        ->and($result['username'])->toBe('jane_doe')
        ->and($result['avatar_url'])->toBe('https://pbs.twimg.com/profile_images/jane.jpg');
});
