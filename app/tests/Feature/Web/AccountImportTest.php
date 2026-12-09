<?php

use App\Enums\OrganizationRole;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function stashImport(int $userId, int $spaceId, string $social = 'facebook', array $pages = []): string
{
    $token = 'tok-'.bin2hex(random_bytes(8));

    Cache::put("oauth_import:{$token}", [
        'user_id' => $userId,
        'space_id' => $spaceId,
        'social' => $social,
        'pages' => $pages !== [] ? $pages : [
            [
                'id' => 'page-aaa',
                'name' => 'Page Aaa',
                'access_token' => 'tok-aaa',
                'picture' => null,
                'expires_in' => 5184000,
            ],
            [
                'id' => 'page-bbb',
                'name' => 'Page Bbb',
                'access_token' => 'tok-bbb',
                'picture' => null,
                'expires_in' => 5184000,
            ],
        ],
        'redirect_to' => null,
    ], now()->addMinutes(10));

    return $token;
}

it('renders the import page with cached pages', function () {
    $space = Space::factory()->create();
    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->get("/oauth/import/{$token}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('accounts/import')
            ->where('social', 'facebook')
            ->has('pages', 2)
            ->where('pages.0.sid', 'page-aaa')
            ->where('pages.1.sid', 'page-bbb')
        );
});

it('marks already-imported pages', function () {
    $space = Space::factory()->create();
    Account::factory()->facebook()->create([
        'space_id' => $space->id,
        'sid' => 'page-aaa',
    ]);

    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->get("/oauth/import/{$token}")
        ->assertInertia(fn ($page) => $page
            ->where('already_imported_sids.0', 'page-aaa')
            ->has('already_imported_sids', 1)
        );
});

it('marks pages connected to another space as unavailable', function () {
    $space = Space::factory()->create();
    $otherSpace = Space::factory()->create();

    Account::factory()->facebook()->create([
        'space_id' => $otherSpace->id,
        'sid' => 'page-aaa',
    ]);

    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->get("/oauth/import/{$token}")
        ->assertInertia(fn ($page) => $page
            ->where('unavailable_sids.0', 'page-aaa')
            ->has('unavailable_sids', 1)
        );
});

it('does not import pages connected to another space', function () {
    Storage::fake('s3');
    Queue::fake();

    $space = Space::factory()->create();
    $otherSpace = Space::factory()->create();

    Account::factory()->facebook()->create([
        'space_id' => $otherSpace->id,
        'sid' => 'page-aaa',
    ]);

    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['page-aaa', 'page-bbb'],
        ])
        ->assertRedirect(SettingsPanel::accounts());

    $this->assertDatabaseMissing('accounts', [
        'sid' => 'page-aaa',
        'space_id' => $space->id,
    ]);
    $this->assertDatabaseHas('accounts', [
        'sid' => 'page-bbb',
        'space_id' => $space->id,
    ]);
});

it('rejects import page for another user', function () {
    $space = Space::factory()->create();
    $other = User::factory()->create();
    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($other)
        ->get("/oauth/import/{$token}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');
});

it('redirects when token expired', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->get('/oauth/import/missing-token')
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');
});

it('imports only selected pages on store', function () {
    Storage::fake('s3');
    Queue::fake();

    $space = Space::factory()->create();
    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['page-aaa'],
        ])
        ->assertRedirect(SettingsPanel::accounts());

    $this->assertDatabaseHas('accounts', [
        'sid' => 'page-aaa',
        'social' => 'facebook',
        'space_id' => $space->id,
        'is_active' => true,
    ]);
    $this->assertDatabaseMissing('accounts', ['sid' => 'page-bbb']);

    expect(Cache::get("oauth_import:{$token}"))->toBeNull();
});

it('soft-disconnects accounts absent from returned pages', function () {
    Storage::fake('s3');
    Queue::fake();

    $space = Space::factory()->create();

    Account::factory()->facebook()->create([
        'space_id' => $space->id,
        'sid' => 'page-gone',
    ]);

    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['page-aaa'],
        ]);

    $gone = Account::where('sid', 'page-gone')->first();
    expect($gone->disconnected_at)->not->toBeNull();
});

it('clears disconnected_at when re-importing a page', function () {
    Storage::fake('s3');
    Queue::fake();

    $space = Space::factory()->create();

    Account::factory()->facebook()->create([
        'space_id' => $space->id,
        'sid' => 'page-aaa',
        'disconnected_at' => now()->subDay(),
    ]);

    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['page-aaa'],
        ]);

    expect(Account::where('sid', 'page-aaa')->first()->disconnected_at)->toBeNull();
});

it('ignores unknown sids in selected list', function () {
    Storage::fake('s3');
    Queue::fake();

    $space = Space::factory()->create();
    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['page-aaa', 'unknown-sid'],
        ]);

    $this->assertDatabaseCount('accounts', 1);
    $this->assertDatabaseHas('accounts', ['sid' => 'page-aaa']);
});

it('rejects import store for another user', function () {
    $space = Space::factory()->create();
    $other = User::factory()->create();
    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($other)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['page-aaa'],
        ])
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');

    $this->assertDatabaseCount('accounts', 0);
});

it('allows a manager with current account permissions to finish a cached import', function () {
    $owner = User::factory()->gifted()->create();
    $space = Space::factory()->for($owner)->create();
    $manager = User::factory()->create();
    $space->organization->allMembers()->attach($manager->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
    ]);
    $token = stashImport($manager->id, $space->id);

    $this->actingAs($manager)
        ->get("/oauth/import/{$token}")
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page->component('accounts/import'));
});

it('rejects a cached import after the member loses access to a directly owned space', function () {
    $organizationOwner = User::factory()->create();
    $member = User::factory()->create();
    $space = Space::factory()->for($member)->create([
        'organization_id' => $organizationOwner->currentOrganization()->id,
    ]);
    $space->organization->allMembers()->attach($member->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);
    $token = stashImport($member->id, $space->id);

    $this->actingAs($member)
        ->get("/oauth/import/{$token}")
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_error');

    $this->post("/oauth/import/{$token}", [
        'selected_sids' => ['page-aaa'],
    ])->assertRedirect(SettingsPanel::accounts());

    $this->assertDatabaseCount('accounts', 0);
});

it('rejects imports that exceed the plan account limit', function () {
    Storage::fake('s3');
    Queue::fake();

    $space = Space::factory()->create();
    $token = stashImport($space->user->id, $space->id, 'facebook', [
        ['id' => 'page-1', 'name' => 'One', 'access_token' => 't1', 'picture' => null, 'expires_in' => 5184000],
        ['id' => 'page-2', 'name' => 'Two', 'access_token' => 't2', 'picture' => null, 'expires_in' => 5184000],
        ['id' => 'page-3', 'name' => 'Three', 'access_token' => 't3', 'picture' => null, 'expires_in' => 5184000],
    ]);

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['page-1', 'page-2', 'page-3'],
        ])
        ->assertRedirect(route('oauth.import.show', $token))
        ->assertSessionHas('oauth_error');

    $this->assertDatabaseCount('accounts', 0);

    expect(Cache::get("oauth_import:{$token}"))->not->toBeNull();
});

it('re-importing existing accounts consumes no quota', function () {
    Storage::fake('s3');
    Queue::fake();

    $space = Space::factory()->create();

    Account::factory()->facebook()->create(['space_id' => $space->id, 'sid' => 'page-aaa']);
    Account::factory()->facebook()->create(['space_id' => $space->id, 'sid' => 'page-bbb']);

    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['page-aaa', 'page-bbb'],
        ])
        ->assertRedirect(SettingsPanel::accounts())
        ->assertSessionHas('oauth_success');

    $this->assertDatabaseCount('accounts', 2);
});

it('counts disconnected accounts against the import quota', function () {
    Storage::fake('s3');
    Queue::fake();

    $space = Space::factory()->create();

    Account::factory()->facebook()->create([
        'space_id' => $space->id,
        'sid' => 'page-old-1',
        'disconnected_at' => now()->subDay(),
    ]);
    Account::factory()->facebook()->create([
        'space_id' => $space->id,
        'sid' => 'page-old-2',
        'disconnected_at' => now()->subDay(),
    ]);

    $token = stashImport($space->user->id, $space->id, 'facebook', [
        ['id' => 'page-new', 'name' => 'New', 'access_token' => 't', 'picture' => null, 'expires_in' => 5184000],
    ]);

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['page-new'],
        ])
        ->assertRedirect(route('oauth.import.show', $token))
        ->assertSessionHas('oauth_error');

    $this->assertDatabaseMissing('accounts', ['sid' => 'page-new']);
});

it('shares remaining quota and existing sids with the import page', function () {
    $space = Space::factory()->create();

    Account::factory()->facebook()->create([
        'space_id' => $space->id,
        'sid' => 'page-aaa',
        'disconnected_at' => now()->subDay(),
    ]);

    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->get("/oauth/import/{$token}")
        ->assertInertia(fn ($page) => $page
            ->where('remaining_quota', 1)
            ->where('existing_sids.0', 'page-aaa')
            ->has('existing_sids', 1)
        );
});

it('allows multiple accounts of same social per space after import', function () {
    Storage::fake('s3');
    Queue::fake();

    $space = Space::factory()->create();
    $token = stashImport($space->user->id, $space->id);

    $this->actingAs($space->user)
        ->post("/oauth/import/{$token}", [
            'selected_sids' => ['page-aaa', 'page-bbb'],
        ]);

    expect(Account::where('space_id', $space->id)->where('social', 'facebook')->count())
        ->toBe(2);
});
