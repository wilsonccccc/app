<?php

use App\Exceptions\OAuthRefreshException;
use App\Services\OAuth\Drivers\LinkedInDriver;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.linkedin.client_id' => 'test-client-id',
        'services.linkedin.client_secret' => 'test-client-secret',
        'services.linkedin.redirect_uri' => 'https://app.test/oauth/callback',
        'services.linkedin.scopes' => 'openid profile w_member_social',
    ]);

    $this->driver = new LinkedInDriver;
});

it('refreshes tokens', function () {
    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'rotated-li-token',
            'expires_in' => 5184000,
            'refresh_token' => 'rotated-li-refresh',
        ]),
    ]);

    $result = $this->driver->refresh(['refresh_token' => 'old-li-refresh']);

    expect($result['access_token'])->toBe('rotated-li-token')
        ->and($result['refresh_token'])->toBe('rotated-li-refresh');

    Http::assertSent(fn ($request) => $request->data()['grant_type'] === 'refresh_token'
        && $request->data()['refresh_token'] === 'old-li-refresh'
    );
});

it('throws OAuthRefreshException with requiresReconnect on invalid_grant 400', function () {
    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'error' => 'invalid_grant',
            'error_description' => 'The provided authorization grant or refresh token is invalid.',
        ], 400),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'dead-li-refresh']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeTrue()
            ->and($e->errorCode)->toBe('invalid_grant');
    }
});

it('throws OAuthRefreshException without requiresReconnect on transient 500', function () {
    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response(['error' => 'server_error'], 500),
    ]);

    try {
        $this->driver->refresh(['refresh_token' => 'still-good']);
        $this->fail('Expected OAuthRefreshException');
    } catch (OAuthRefreshException $e) {
        expect($e->requiresReconnect)->toBeFalse();
    }
});

/**
 * @param  \Closure|\GuzzleHttp\Promise\PromiseInterface  $organization
 * @return array<string, mixed>
 */
function linkedInExchangeFakes(mixed $organization): array
{
    return [
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'li-token',
            'expires_in' => 5184000,
            'refresh_token' => 'li-refresh',
            'scope' => config('services.linkedin.scopes'),
        ]),
        'api.linkedin.com/v2/userinfo' => Http::response([
            'sub' => 'member-1',
            'name' => 'Member One',
            'picture' => 'https://media.licdn.com/member.jpg',
        ]),
        'api.linkedin.com/v2/organizationAcls*' => Http::response([
            'elements' => [['organization' => 'urn:li:organization:42']],
        ]),
        'api.linkedin.com/v2/organizations/42*' => $organization,
    ];
}

it('imports an organization page with its logo', function () {
    Http::fake(linkedInExchangeFakes(Http::response([
        'id' => 42,
        'localizedName' => 'Zilfu',
        'logoV2' => [
            'original~' => [
                'elements' => [
                    [
                        'identifiers' => [['identifier' => 'https://media.licdn.com/logo-small.jpg']],
                        'data' => ['com.linkedin.digitalmedia.mediaartifact.StillImage' => ['storageSize' => ['width' => 200]]],
                    ],
                    [
                        'identifiers' => [['identifier' => 'https://media.licdn.com/logo-large.jpg']],
                        'data' => ['com.linkedin.digitalmedia.mediaartifact.StillImage' => ['storageSize' => ['width' => 800]]],
                    ],
                ],
            ],
        ],
    ])));

    $pages = $this->driver->exchange('auth-code')['pages'];

    expect($pages)->toHaveCount(2)
        ->and($pages[1]['id'])->toBe('urn:li:organization:42')
        ->and($pages[1]['name'])->toBe('Zilfu')
        ->and($pages[1]['picture'])->toBe('https://media.licdn.com/logo-large.jpg');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/v2/organizations/42')
        && str_contains(urldecode($request->url()), 'logoV2(original~:playableStreams)')
    );
});

it('still imports an organization page when the logo projection is refused', function () {
    $attempt = 0;

    Http::fake(linkedInExchangeFakes(function () use (&$attempt) {
        return ++$attempt === 1
            ? Http::response(['message' => 'Not enough permissions'], 403)
            : Http::response(['id' => 42, 'localizedName' => 'Zilfu']);
    }));

    $pages = $this->driver->exchange('auth-code')['pages'];

    expect($pages)->toHaveCount(2)
        ->and($pages[1]['name'])->toBe('Zilfu')
        ->and($pages[1]['picture'])->toBeNull()
        ->and($attempt)->toBe(2);
});

it('drops an organization page when the whole lookup fails', function () {
    Http::fake(linkedInExchangeFakes(Http::response(['message' => 'Gone'], 404)));

    expect($this->driver->exchange('auth-code')['pages'])->toHaveCount(1);
});
