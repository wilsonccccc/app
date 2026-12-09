<?php

use App\Exceptions\OAuthConnectRefusedException;
use App\Exceptions\OAuthRefreshException;
use App\Exceptions\OAuthScopeDeniedException;
use App\Models\Account;
use App\Services\OAuth\Drivers\YouTubeDriver;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config([
        'services.youtube.client_id' => 'test-client-id',
        'services.youtube.client_secret' => 'test-client-secret',
        'services.youtube.redirect_uri' => 'https://app.test/oauth/callback',
        'services.youtube.scopes' => 'https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload',
    ]);

    $this->driver = new YouTubeDriver;
});

it('generates the auth url with offline access and a forced consent screen', function () {
    $url = $this->driver->getAuthUrl('test-state');

    expect($url)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?');

    parse_str(parse_url($url, PHP_URL_QUERY), $params);

    expect($params)->toMatchArray([
        'client_id' => 'test-client-id',
        'redirect_uri' => 'https://app.test/oauth/callback',
        'response_type' => 'code',
        'state' => 'test-state',
        'access_type' => 'offline',
        'prompt' => 'consent',
    ])
        ->and($params['scope'])->toBe('https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload');
});

it('exchanges a code for tokens and records the granted scopes', function () {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'yt-access-token',
            'expires_in' => 3599,
            'refresh_token' => 'yt-refresh-token',
            'scope' => 'https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload',
            'token_type' => 'Bearer',
        ]),
    ]);

    $result = $this->driver->exchange('auth-code-123');

    expect($result['access_token'])->toBe('yt-access-token')
        ->and($result['expires_in'])->toBe(3599)
        ->and($result['refresh_token'])->toBe('yt-refresh-token')
        ->and($result['granted_scopes'])->toBe([
            'https://www.googleapis.com/auth/youtube.readonly',
            'https://www.googleapis.com/auth/youtube.upload',
        ]);

    Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token'
        && $request->data()['grant_type'] === 'authorization_code'
        && $request->data()['code'] === 'auth-code-123'
        && $request->data()['client_secret'] === 'test-client-secret'
        && $request->data()['redirect_uri'] === 'https://app.test/oauth/callback'
    );
});

it('throws when the token response carries no access token', function () {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'error' => 'invalid_grant',
        ]),
    ]);

    $this->driver->exchange('bad-code');
})->throws(RuntimeException::class, 'YouTube token exchange failed: invalid_grant');

it('refuses a connect that returns no refresh token', function () {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'yt-access-token',
            'expires_in' => 3599,
            'scope' => 'https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload',
        ]),
    ]);

    $this->driver->exchange('auth-code-123');
})->throws(OAuthConnectRefusedException::class, 'YouTube did not return a refresh token.');

/**
 * The same guard refresh() carries. OAuthController puts this value straight
 * into `now()->addSeconds(...)`, where an absent one is a TypeError inside the
 * callback that the catch-all reports as "Failed to connect account." with no
 * cause on it.
 */
it('refuses a connect that returns a token with no expiry', function () {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'yt-access-token',
            'refresh_token' => 'yt-refresh-token',
            'scope' => 'https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload',
        ]),
    ]);

    $this->driver->exchange('auth-code-123');
})->throws(OAuthConnectRefusedException::class, 'YouTube returned a token with no expiry.');

it('refuses a connect that withholds the upload scope', function () {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'yt-access-token',
            'expires_in' => 3599,
            'refresh_token' => 'yt-refresh-token',
            'scope' => 'https://www.googleapis.com/auth/youtube.readonly',
        ]),
    ]);

    try {
        $this->driver->exchange('auth-code-123');
        $this->fail('Expected OAuthScopeDeniedException');
    } catch (OAuthScopeDeniedException $e) {
        expect($e->missingScopes)->toBe(['https://www.googleapis.com/auth/youtube.upload']);
    }
});

it('refreshes tokens', function () {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'new-yt-token',
            'expires_in' => 3599,
            'scope' => 'https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload',
            'token_type' => 'Bearer',
        ]),
    ]);

    $result = $this->driver->refresh(['refresh_token' => 'stored-refresh-token']);

    expect($result['access_token'])->toBe('new-yt-token')
        ->and($result['expires_in'])->toBe(3599)
        ->and($result)->not->toHaveKey('refresh_token');

    Http::assertSent(fn ($request) => $request->data()['grant_type'] === 'refresh_token'
        && $request->data()['refresh_token'] === 'stored-refresh-token'
    );
});

/**
 * A callback-less `array_filter` over the returned bag drops every falsy value,
 * which undoes the malformed-response guard above it: a zero expiry passes the
 * guard — `blank(0)` is false — and is then stripped, putting an undefined key
 * into OAuthManager's `now()->addSeconds(...)` inside the refresh lock and past
 * every `catch (OAuthRefreshException)` the callers wrote. Only a null
 * refresh_token is dropped.
 */
it('keeps a falsy expiry rather than dropping the key', function () {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'new-yt-token',
            'expires_in' => 0,
        ]),
    ]);

    $result = $this->driver->refresh(['refresh_token' => 'stored-refresh-token']);

    expect($result)->toHaveKey('expires_in')
        ->and($result['expires_in'])->toBe(0);
});

it('throws OAuthRefreshException with requiresReconnect on a revoked refresh token', function () {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'Token has been expired or revoked.',
        ], 400),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'dead-refresh-token']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeTrue()
            ->and($e->errorCode)->toBe('invalid_grant')
            ->and($e->getMessage())->toContain('invalid_grant');
    }
});

it('throws OAuthRefreshException without requiresReconnect on a transient 500', function () {
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['error' => 'backendError'], 500),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'still-good']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeFalse();
    }
});

it('fetches the channel profile and strips the handle prefix', function () {
    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [[
                'id' => 'UCabcdefghijklmnopqrstuv',
                'snippet' => [
                    'title' => 'Acme Kitchen',
                    'customUrl' => '@acmekitchen',
                    'thumbnails' => [
                        'default' => ['url' => 'https://yt3.example.com/avatar.jpg'],
                    ],
                ],
            ]],
        ]),
    ]);

    $result = $this->driver->getUserProfile('yt-access-token');

    expect($result)->toBe([
        'id' => 'UCabcdefghijklmnopqrstuv',
        'username' => 'acmekitchen',
        'display_name' => 'Acme Kitchen',
        'avatar_url' => 'https://yt3.example.com/avatar.jpg',
    ]);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'part=snippet')
        && str_contains($request->url(), 'mine=true')
        && $request->hasHeader('Authorization', 'Bearer yt-access-token')
    );
});

it('falls back to the channel id when the channel has no handle', function () {
    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [[
                'id' => 'UCabcdefghijklmnopqrstuv',
                'snippet' => ['title' => 'Acme Kitchen'],
            ]],
        ]),
    ]);

    $result = $this->driver->getUserProfile('yt-access-token');

    expect($result['username'])->toBe('UCabcdefghijklmnopqrstuv')
        ->and($result['avatar_url'])->toBeNull();
});

/**
 * The handle doubles as the profile-url slug and falls back to the channel id,
 * but the *name* has no such constraint — so a channel with no handle is still
 * shown by its title rather than as UCxxxxxxxx… in every roster and refusal.
 */
it('names an unhandled channel by its title', function () {
    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [[
                'id' => 'UCabcdefghijklmnopqrstuv',
                'snippet' => ['title' => 'Acme Kitchen'],
            ]],
        ]),
    ]);

    $result = $this->driver->getUserProfile('yt-access-token');

    expect($result['display_name'])->toBe('Acme Kitchen');
});

/** A channel with neither a handle nor a title has only its id left to go on. */
it('falls back to the handle when the channel has no title', function () {
    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [[
                'id' => 'UCabcdefghijklmnopqrstuv',
                'snippet' => ['customUrl' => '@acmekitchen'],
            ]],
        ]),
    ]);

    $result = $this->driver->getUserProfile('yt-access-token');

    expect($result['display_name'])->toBe('acmekitchen');
});

/**
 * '@0' is a legal YouTube handle and a falsy string, so a `?:` fallback would
 * send the channel to its id and lose the profile link the handle is the slug
 * for.
 */
it('keeps a handle that reads as falsy once the prefix is stripped', function () {
    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [[
                'id' => 'UCabcdefghijklmnopqrstuv',
                'snippet' => ['customUrl' => '@0'],
            ]],
        ]),
    ]);

    expect($this->driver->getUserProfile('yt-access-token')['username'])->toBe('0');
});

it('refuses a google account that owns no youtube channel', function () {
    Http::fake([
        'https://www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => []]),
    ]);

    $this->driver->getUserProfile('yt-access-token');
})->throws(OAuthConnectRefusedException::class, 'This Google account has no YouTube channel.');

/**
 * A 200 whose body is not a token is not a token. Reading the fields unguarded
 * put an undefined key straight into OAuthManager's `now()->addSeconds(...)`,
 * inside the refresh lock and past every `catch (OAuthRefreshException)` the
 * callers wrote — so the account was neither renewed nor marked disconnected.
 */
it('refuses a malformed refresh response as a refresh failure', function (array $body) {
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response($body)]);

    $threw = null;

    try {
        $this->driver->refresh(['refresh_token' => 'yt-refresh-token']);
    } catch (OAuthRefreshException $e) {
        $threw = $e;
    }

    expect($threw)->not->toBeNull()
        ->and($threw->getMessage())->toContain('malformed response')
        ->and($threw->requiresReconnect)->toBeFalse();
})->with([
    'no expires_in' => [['access_token' => 'renewed-token']],
    'no access_token' => [['expires_in' => 3599]],
    'blank access_token' => [['access_token' => '', 'expires_in' => 3599]],
    'empty body' => [[]],
]);

it('inspects an existing token through the tokeninfo endpoint', function () {
    Http::fake([
        'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
            'scope' => 'https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload',
            'expires_in' => 3210,
        ]),
    ]);

    $account = Account::factory()->create([
        'social' => 'youtube',
        'session' => json_encode(['access_token' => 'yt-access-token']),
    ]);

    expect($this->driver->inspectScopes($account))->toBe([
        'granted' => [
            'https://www.googleapis.com/auth/youtube.readonly',
            'https://www.googleapis.com/auth/youtube.upload',
        ],
        'denied' => [],
    ]);
});

it('reports nothing when tokeninfo cannot be reached', function () {
    Http::fake([
        'https://oauth2.googleapis.com/tokeninfo*' => Http::response(['error' => 'invalid_token'], 400),
    ]);

    $account = Account::factory()->create([
        'social' => 'youtube',
        'session' => json_encode(['access_token' => 'yt-access-token']),
    ]);

    expect($this->driver->inspectScopes($account))->toBe(['granted' => null, 'denied' => []]);
});

/**
 * Unknown is the honest answer, but a silent one leaves an account that stays
 * Unknown for weeks with nothing to explain why the scope sync never records a
 * grant — the same reason FacebookDriver logs its own failed inspection.
 */
it('says why it could not inspect the scopes', function () {
    Http::fake([
        'https://oauth2.googleapis.com/tokeninfo*' => Http::response(['error' => 'invalid_token'], 400),
    ]);

    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context) => $message === 'YouTube scope inspection failed'
            && isset($context['account_id'], $context['message'])
        );

    $account = Account::factory()->create([
        'social' => 'youtube',
        'session' => json_encode(['access_token' => 'yt-access-token']),
    ]);

    $this->driver->inspectScopes($account);
});
