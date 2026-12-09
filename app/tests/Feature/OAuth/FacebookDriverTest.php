<?php

use App\Exceptions\OAuthNoPagesGrantedException;
use App\Exceptions\OAuthScopeDeniedException;
use App\Services\OAuth\Drivers\FacebookDriver;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config([
        'services.facebook.client_id' => 'test-client-id',
        'services.facebook.client_secret' => 'test-client-secret',
        'services.facebook.redirect_uri' => 'https://app.test/oauth/callback',
        'services.facebook.scopes' => 'pages_manage_posts,pages_read_engagement,pages_show_list,pages_read_user_content,business_management',
    ]);

    $this->driver = new FacebookDriver;

    Http::preventStrayRequests();
});

/**
 * @param  array<int, string>  $declined
 */
function fakeFacebookPermissions(array $declined = []): mixed
{
    return Http::response([
        'data' => collect(explode(',', config('services.facebook.scopes')))
            ->map(fn (string $scope) => [
                'permission' => $scope,
                'status' => in_array($scope, $declined, true) ? 'declined' : 'granted',
            ])
            ->all(),
    ]);
}

it('requests business_management so business-owned pages are listed', function () {
    expect($this->driver->getAuthUrl('state-1'))->toContain('business_management');
});

it('requests pages_read_user_content so engagement analytics work', function () {
    expect($this->driver->getAuthUrl('state-1'))->toContain('pages_read_user_content');
});

it('returns all pages across paginated me/accounts responses', function () {
    Http::fake([
        'graph.facebook.com/v22.0/oauth/access_token*' => Http::response([
            'access_token' => 'user-token',
            'expires_in' => 5184000,
        ]),
        'graph.facebook.com/v22.0/me/permissions*' => fakeFacebookPermissions(),
        'graph.facebook.com/v22.0/debug_token*' => Http::response(['data' => ['granular_scopes' => []]]),
        'graph.facebook.com/v22.0/me/accounts?after=cursor' => Http::response([
            'data' => [
                ['id' => '2', 'name' => 'Page Two', 'access_token' => 'page-token-2'],
            ],
        ]),
        'graph.facebook.com/v22.0/me/accounts*' => Http::response([
            'data' => [
                ['id' => '1', 'name' => 'Page One', 'access_token' => 'page-token-1'],
            ],
            'paging' => ['next' => 'https://graph.facebook.com/v22.0/me/accounts?after=cursor'],
        ]),
    ]);

    $tokens = $this->driver->exchange('auth-code');

    expect($tokens['pages'])->toHaveCount(2)
        ->and(collect($tokens['pages'])->pluck('id')->all())->toBe(['1', '2']);
});

it('rejects the connection when a requested permission was declined', function () {
    Http::fake([
        'graph.facebook.com/v22.0/oauth/access_token*' => Http::response([
            'access_token' => 'user-token',
            'expires_in' => 5184000,
        ]),
        'graph.facebook.com/v22.0/me/permissions*' => fakeFacebookPermissions(['pages_read_user_content']),
    ]);

    try {
        $this->driver->exchange('auth-code');
        $this->fail('Expected OAuthScopeDeniedException');
    } catch (OAuthScopeDeniedException $e) {
        expect($e->missingScopes)->toBe(['pages_read_user_content']);
    }

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/me/accounts'));
});

it('rejects the connection when no pages were granted', function () {
    Http::fake([
        'graph.facebook.com/v22.0/oauth/access_token*' => Http::response([
            'access_token' => 'user-token',
            'expires_in' => 5184000,
        ]),
        'graph.facebook.com/v22.0/me/permissions*' => fakeFacebookPermissions(),
        'graph.facebook.com/v22.0/me/accounts*' => Http::response(['data' => []]),
    ]);

    $this->driver->exchange('auth-code');
})->throws(OAuthNoPagesGrantedException::class);

it('flags pages that did not grant every page-level scope', function () {
    Log::spy();

    Http::fake([
        'graph.facebook.com/v22.0/oauth/access_token*' => Http::response([
            'access_token' => 'user-token',
            'expires_in' => 5184000,
        ]),
        'graph.facebook.com/v22.0/me/permissions*' => fakeFacebookPermissions(),
        'graph.facebook.com/v22.0/me/accounts*' => Http::response([
            'data' => [
                ['id' => '1', 'name' => 'Page One', 'access_token' => 'page-token-1'],
                ['id' => '2', 'name' => 'Page Two', 'access_token' => 'page-token-2'],
            ],
        ]),
        'graph.facebook.com/v22.0/debug_token*' => Http::response([
            'data' => [
                'granular_scopes' => [
                    ['scope' => 'pages_show_list', 'target_ids' => ['1', '2']],
                    ['scope' => 'pages_manage_posts', 'target_ids' => ['1']],
                    ['scope' => 'business_management'],
                ],
            ],
        ]),
    ]);

    $tokens = $this->driver->exchange('auth-code');

    expect($tokens['pages'][0]['missing_scopes'])->toBe([])
        ->and($tokens['pages'][1]['missing_scopes'])->toBe(['pages_manage_posts']);

    Log::shouldHaveReceived('warning')->once()->with('Facebook page missing granted scopes', [
        'page_id' => '2',
        'page_name' => 'Page Two',
        'missing' => ['pages_manage_posts'],
    ]);
});

it('connects when the granular scope check is unavailable', function () {
    Log::spy();

    Http::fake([
        'graph.facebook.com/v22.0/oauth/access_token*' => Http::response([
            'access_token' => 'user-token',
            'expires_in' => 5184000,
        ]),
        'graph.facebook.com/v22.0/me/permissions*' => Http::response([], 500),
        'graph.facebook.com/v22.0/me/accounts*' => Http::response([
            'data' => [
                ['id' => '1', 'name' => 'Page One', 'access_token' => 'page-token-1'],
            ],
        ]),
        'graph.facebook.com/v22.0/debug_token*' => Http::response([], 500),
    ]);

    $tokens = $this->driver->exchange('auth-code');

    expect($tokens['pages'])->toHaveCount(1)
        ->and($tokens['pages'][0]['missing_scopes'])->toBe([]);

    Log::shouldHaveReceived('warning')->withArgs(
        fn (string $message) => $message === 'Facebook permission check failed'
    );
    Log::shouldHaveReceived('warning')->withArgs(
        fn (string $message) => $message === 'Facebook granular scope check failed'
    );
});
