<?php

use App\Exceptions\OAuthScopeDeniedException;
use App\Services\OAuth\Drivers\InstagramDriver;
use App\Services\OAuth\Drivers\LinkedInDriver;
use App\Services\OAuth\Drivers\PinterestDriver;
use App\Services\OAuth\Drivers\TikTokDriver;
use App\Services\OAuth\Drivers\XDriver;
use App\Services\OAuth\Drivers\YouTubeDriver;
use Illuminate\Support\Facades\Http;

it('rejects a tiktok token missing requested scopes', function () {
    config(['services.tiktok.scopes' => 'user.info.basic,user.info.profile,video.publish']);

    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'access_token' => 'tiktok-token',
            'expires_in' => 86400,
            'refresh_token' => 'tiktok-refresh',
            'scope' => 'user.info.basic,video.publish',
        ]),
    ]);

    try {
        (new TikTokDriver)->exchange('auth-code');
        $this->fail('Expected OAuthScopeDeniedException');
    } catch (OAuthScopeDeniedException $e) {
        expect($e->missingScopes)->toBe(['user.info.profile']);
    }
});

it('rejects an x token missing requested scopes', function () {
    config(['services.x.scopes' => 'tweet.read tweet.write users.read offline.access media.write']);

    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'access_token' => 'x-token',
            'expires_in' => 7200,
            'scope' => 'tweet.read users.read offline.access',
        ]),
    ]);

    try {
        (new XDriver)->exchange('auth-code', ['code_verifier' => 'verifier']);
        $this->fail('Expected OAuthScopeDeniedException');
    } catch (OAuthScopeDeniedException $e) {
        expect($e->missingScopes)->toBe(['tweet.write', 'media.write']);
    }
});

it('rejects a pinterest token missing requested scopes', function () {
    config(['services.pinterest.scopes' => 'pins:read,pins:write,boards:read,user_accounts:read']);

    Http::fake([
        'api.pinterest.com/v5/oauth/token' => Http::response([
            'access_token' => 'pinterest-token',
            'expires_in' => 2592000,
            'refresh_token' => 'pinterest-refresh',
            'scope' => 'pins:read boards:read user_accounts:read',
        ]),
    ]);

    try {
        (new PinterestDriver)->exchange('auth-code');
        $this->fail('Expected OAuthScopeDeniedException');
    } catch (OAuthScopeDeniedException $e) {
        expect($e->missingScopes)->toBe(['pins:write']);
    }
});

it('rejects a linkedin token missing requested scopes', function () {
    config(['services.linkedin.scopes' => 'r_basicprofile w_member_social w_organization_social']);

    Http::fake([
        'linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'linkedin-token',
            'expires_in' => 5184000,
            'scope' => 'r_basicprofile,w_member_social',
        ]),
    ]);

    try {
        (new LinkedInDriver)->exchange('auth-code');
        $this->fail('Expected OAuthScopeDeniedException');
    } catch (OAuthScopeDeniedException $e) {
        expect($e->missingScopes)->toBe(['w_organization_social']);
    }
});

it('rejects an instagram token missing requested permissions', function () {
    config(['services.instagram.scopes' => 'instagram_business_basic,instagram_business_content_publish,instagram_business_manage_insights']);

    Http::fake([
        'api.instagram.com/oauth/access_token' => Http::response([
            'access_token' => 'ig-short-lived',
            'user_id' => '17841400000000000',
            'permissions' => 'instagram_business_basic,instagram_business_content_publish',
        ]),
    ]);

    try {
        (new InstagramDriver)->exchange('auth-code');
        $this->fail('Expected OAuthScopeDeniedException');
    } catch (OAuthScopeDeniedException $e) {
        expect($e->missingScopes)->toBe(['instagram_business_manage_insights']);
    }
});

it('reads instagram permissions from the nested data shape', function () {
    config(['services.instagram.scopes' => 'instagram_business_basic,instagram_business_content_publish']);

    Http::fake([
        'api.instagram.com/oauth/access_token' => Http::response([
            'data' => [
                [
                    'access_token' => 'ig-short-lived',
                    'user_id' => '17841400000000000',
                    'permissions' => 'instagram_business_basic',
                ],
            ],
            'access_token' => 'ig-short-lived',
        ]),
    ]);

    try {
        (new InstagramDriver)->exchange('auth-code');
        $this->fail('Expected OAuthScopeDeniedException');
    } catch (OAuthScopeDeniedException $e) {
        expect($e->missingScopes)->toBe(['instagram_business_content_publish']);
    }
});

it('ignores scopes granted beyond the configured set', function () {
    config(['services.tiktok.scopes' => 'user.info.basic']);

    Http::fake([
        'open.tiktokapis.com/v2/oauth/token/' => Http::response([
            'access_token' => 'tiktok-token',
            'expires_in' => 86400,
            'refresh_token' => 'tiktok-refresh',
            'scope' => 'user.info.basic,video.publish',
        ]),
    ]);

    $tokens = (new TikTokDriver)->exchange('auth-code');

    expect($tokens['access_token'])->toBe('tiktok-token');
});

it('connects when the platform returns no scope signal', function () {
    config(['services.x.scopes' => 'tweet.read tweet.write']);

    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'access_token' => 'x-token',
            'expires_in' => 7200,
        ]),
    ]);

    $tokens = (new XDriver)->exchange('auth-code', ['code_verifier' => 'verifier']);

    expect($tokens['access_token'])->toBe('x-token');
});

/**
 * Google names scopes as full URLs and reports the grant the same way, which is
 * why config('oauth.scope_labels') keys its YouTube entries on the whole URL —
 * the connect error reads the missing scope straight out of this exception.
 */
it('rejects a youtube token missing requested scopes', function () {
    config([
        'services.youtube.client_id' => 'youtube-client',
        'services.youtube.client_secret' => 'youtube-secret',
        'services.youtube.redirect_uri' => 'https://zilfu.test/oauth/callback',
        'services.youtube.scopes' => 'https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/youtube.upload',
    ]);

    Http::fake([
        'oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'youtube-token',
            'expires_in' => 3599,
            'refresh_token' => 'youtube-refresh',
            'scope' => 'https://www.googleapis.com/auth/youtube.readonly',
        ]),
    ]);

    try {
        (new YouTubeDriver)->exchange('auth-code');
        $this->fail('Expected OAuthScopeDeniedException');
    } catch (OAuthScopeDeniedException $e) {
        expect($e->missingScopes)->toBe(['https://www.googleapis.com/auth/youtube.upload'])
            ->and(config('oauth.scope_labels')[$e->missingScopes[0]])->toBe('Upload videos');
    }
});
