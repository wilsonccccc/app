<?php

use App\Models\Account;
use App\Models\Space;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('redirects to linkedin oauth url', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=linkedin')
        ->assertRedirect()
        ->assertRedirectContains('linkedin.com/oauth/v2/authorization');
});

it('redirects to import page with personal and organization pages cached', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'li-access-token',
            'expires_in' => 5184000,
            'refresh_token' => 'li-refresh-token',
            'refresh_token_expires_in' => 31536000,
        ]),
        'api.linkedin.com/v2/userinfo' => Http::response([
            'sub' => 'person-abc',
            'name' => 'Jane Doe',
            'picture' => 'https://example.com/jane.jpg',
            'email' => 'jane@example.com',
        ]),
        'api.linkedin.com/v2/organizationAcls*' => Http::response([
            'elements' => [
                ['organization' => 'urn:li:organization:111', 'role' => 'ADMINISTRATOR', 'state' => 'APPROVED'],
                ['organization' => 'urn:li:organization:222', 'role' => 'ADMINISTRATOR', 'state' => 'APPROVED'],
            ],
        ]),
        'api.linkedin.com/v2/organizations/111' => Http::response([
            'id' => 111,
            'localizedName' => 'Acme Inc',
            'vanityName' => 'acme',
        ]),
        'api.linkedin.com/v2/organizations/222' => Http::response([
            'id' => 222,
            'localizedName' => 'Globex Corp',
            'vanityName' => 'globex',
        ]),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('linkedin', $space->id, $space->user->id);

    $response = $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect();

    $token = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
    $payload = Cache::get("oauth_import:{$token}");

    expect($payload['social'])->toBe('linkedin')
        ->and(collect($payload['pages'])->pluck('id')->all())->toBe([
            'urn:li:person:person-abc',
            'urn:li:organization:111',
            'urn:li:organization:222',
        ]);

    $this->assertDatabaseCount('accounts', 0);
});

it('auto-imports the single page when falling back to /v2/me', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'li-access-token',
            'expires_in' => 5184000,
            'refresh_token' => 'li-refresh-token',
        ]),
        'api.linkedin.com/v2/userinfo' => Http::response(['serviceErrorCode' => 100], 403),
        'api.linkedin.com/v2/me*' => Http::response([
            'id' => 'legacy-person-id',
            'localizedFirstName' => 'Legacy',
            'localizedLastName' => 'User',
        ]),
        'api.linkedin.com/v2/organizationAcls*' => Http::response(['elements' => []]),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('linkedin', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->assertDatabaseHas('accounts', [
        'sid' => 'urn:li:person:legacy-person-id',
        'social' => 'linkedin',
        'space_id' => $space->id,
        'is_active' => true,
    ]);
});

it('auto-imports personal-only page when org admin scope is missing', function () {
    Storage::fake('s3');
    Queue::fake();

    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'li-access-token',
            'expires_in' => 5184000,
            'refresh_token' => 'li-refresh-token',
        ]),
        'api.linkedin.com/v2/userinfo' => Http::response([
            'sub' => 'person-only',
            'name' => 'Solo User',
        ]),
        'api.linkedin.com/v2/organizationAcls*' => Http::response(['serviceErrorCode' => 100], 403),
    ]);

    $space = Space::factory()->create();
    $state = OAuthState::encode('linkedin', $space->id, $space->user->id);

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->assertDatabaseHas('accounts', [
        'sid' => 'urn:li:person:person-only',
        'social' => 'linkedin',
        'space_id' => $space->id,
        'display_name' => 'Solo User',
    ]);
});

it('rebinds a disconnected personal profile to its new app-scoped id during app migration', function () {
    Storage::fake('s3');
    Queue::fake();
    config(['services.linkedin.app_migration_mode' => true]);

    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'new-app-access-token',
            'expires_in' => 5184000,
            'refresh_token' => 'new-app-refresh-token',
        ]),
        'api.linkedin.com/v2/userinfo' => Http::response([
            'sub' => 'new-app-person-id',
            'name' => 'Sam Rivera',
        ]),
        'api.linkedin.com/v2/organizationAcls*' => Http::response(['elements' => []]),
    ]);

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->linkedin()->create([
        'sid' => 'urn:li:person:old-app-person-id',
        'display_name' => 'Sam Rivera',
        'handler' => 'Sam Rivera',
        'disconnected_at' => now()->subMinute(),
    ]);
    $state = OAuthState::encode(
        'linkedin',
        $space->id,
        $space->user->id,
        reconnectSid: 'urn:li:person:old-app-person-id',
    );

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $account->refresh();
    $session = json_decode($account->session, true);

    expect($account->sid)->toBe('urn:li:person:new-app-person-id')
        ->and($account->disconnected_at)->toBeNull()
        ->and($session['access_token'])->toBe('new-app-access-token')
        ->and($session['refresh_token'])->toBe('new-app-refresh-token')
        ->and($space->accounts()->count())->toBe(1);
});

it('carries a rebound personal profile through the organization import screen', function () {
    Storage::fake('s3');
    Queue::fake();
    config(['services.linkedin.app_migration_mode' => true]);

    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'new-app-access-token',
            'expires_in' => 5184000,
            'refresh_token' => 'new-app-refresh-token',
        ]),
        'api.linkedin.com/v2/userinfo' => Http::response([
            'sub' => 'new-app-person-id',
            'name' => 'Sam Rivera',
        ]),
        'api.linkedin.com/v2/organizationAcls*' => Http::response([
            'elements' => [
                ['organization' => 'urn:li:organization:111', 'role' => 'ADMINISTRATOR', 'state' => 'APPROVED'],
            ],
        ]),
        'api.linkedin.com/v2/organizations/111*' => Http::response([
            'id' => 111,
            'localizedName' => 'Acme Inc',
        ]),
    ]);

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->linkedin()->create([
        'sid' => 'urn:li:person:old-app-person-id',
        'display_name' => 'Sam Rivera',
        'handler' => 'Sam Rivera',
        'disconnected_at' => now()->subMinute(),
    ]);
    $state = OAuthState::encode(
        'linkedin',
        $space->id,
        $space->user->id,
        reconnectSid: 'urn:li:person:old-app-person-id',
    );

    $response = $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect();

    $token = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));

    expect($account->fresh()->sid)->toBe('urn:li:person:new-app-person-id')
        ->and($account->fresh()->disconnected_at)->not->toBeNull();

    $this->actingAs($space->user)
        ->get("/oauth/import/{$token}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('existing_sids.0', 'urn:li:person:new-app-person-id')
            ->has('existing_sids', 1));

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['urn:li:person:new-app-person-id'],
        ])
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    expect($account->fresh()->disconnected_at)->toBeNull()
        ->and($space->accounts()->count())->toBe(1);
});

it('keeps rejecting a different linkedin member while app migration mode is enabled', function () {
    Storage::fake('s3');
    Queue::fake();
    config(['services.linkedin.app_migration_mode' => true]);

    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'new-app-access-token',
            'expires_in' => 5184000,
        ]),
        'api.linkedin.com/v2/userinfo' => Http::response([
            'sub' => 'different-person-id',
            'name' => 'Someone Else',
        ]),
        'api.linkedin.com/v2/organizationAcls*' => Http::response(['elements' => []]),
    ]);

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->linkedin()->create([
        'sid' => 'urn:li:person:old-app-person-id',
        'display_name' => 'Sam Rivera',
        'handler' => 'Sam Rivera',
        'disconnected_at' => now()->subMinute(),
    ]);
    $state = OAuthState::encode(
        'linkedin',
        $space->id,
        $space->user->id,
        reconnectSid: 'urn:li:person:old-app-person-id',
    );

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');

    expect($account->fresh()->sid)->toBe('urn:li:person:old-app-person-id')
        ->and($account->fresh()->disconnected_at)->not->toBeNull()
        ->and($space->accounts()->count())->toBe(1);
});

it('keeps app-scoped linkedin person rebinding disabled outside migration mode', function () {
    Storage::fake('s3');
    Queue::fake();
    config(['services.linkedin.app_migration_mode' => false]);

    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response([
            'access_token' => 'new-app-access-token',
            'expires_in' => 5184000,
        ]),
        'api.linkedin.com/v2/userinfo' => Http::response([
            'sub' => 'new-app-person-id',
            'name' => 'Sam Rivera',
        ]),
        'api.linkedin.com/v2/organizationAcls*' => Http::response(['elements' => []]),
    ]);

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->linkedin()->create([
        'sid' => 'urn:li:person:old-app-person-id',
        'display_name' => 'Sam Rivera',
        'handler' => 'Sam Rivera',
        'disconnected_at' => now()->subMinute(),
    ]);
    $state = OAuthState::encode(
        'linkedin',
        $space->id,
        $space->user->id,
        reconnectSid: 'urn:li:person:old-app-person-id',
    );

    $this->actingAs($space->user)
        ->get("/oauth/callback?code=test-code&state={$state}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');

    expect($account->fresh()->sid)->toBe('urn:li:person:old-app-person-id')
        ->and($account->fresh()->disconnected_at)->not->toBeNull();
});
