<?php

use App\Models\User;

it('renders the api page with tokens', function () {
    $user = User::factory()->create();
    $user->createToken('Test Token');

    $this->actingAs($user)
        ->get('/settings/api')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/api')
            ->has('tokens', 1)
            ->where('tokens.0.name', 'Test Token')
        );
});

it('serves the same key to the agents page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/settings/ai-agents')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/ai-agents')
            ->has('apiKey.masked')
            ->where('mcpUrl', url('/mcp/social-media'))
        );
});

/** Every doc page written before the split still points at the old path. */
it('sends the old combined path to the api page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/settings/api-tokens')
        ->assertRedirect('/settings/api');
});

it('provisions the api key when the account is created', function () {
    $user = User::factory()->create();

    expect($user->primaryApiToken())->not->toBeNull();

    $this->actingAs($user)
        ->get('/settings/api')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('apiKey.masked'));
});

/**
 * The screen used to mint the key, which made this GET write — it cannot be
 * served from a read replica and is not safe to replay. Signup and a backfill
 * migration now put the key there first, so the page has nothing left to create.
 */
it('does not mint a key when the settings page is viewed', function () {
    $user = User::factory()->createQuietly();

    expect($user->primaryApiToken())->toBeNull();

    $this->actingAs($user)
        ->get('/settings/api')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('apiKey', null));

    expect($user->refresh()->primaryApiToken())->toBeNull();
});

it('keeps the api key out of the token list', function () {
    $user = User::factory()->create();
    $user->createToken('CI');

    $this->actingAs($user)
        ->get('/settings/api')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('tokens', 1)
            ->where('tokens.0.name', 'CI')
        );
});

it('never ships the key itself in the page props', function () {
    $user = User::factory()->create();
    $key = $user->ensurePrimaryApiToken();

    $response = $this->actingAs($user)->get('/settings/api')->assertOk();

    expect($response->getContent())->not->toContain($key->secret);
});

it('masks all but the tail of the key', function () {
    $user = User::factory()->create();
    $key = $user->ensurePrimaryApiToken();

    expect($key->maskedSecret())
        ->toContain('•')
        ->toEndWith(substr($key->secret, -5))
        ->not->toContain(substr($key->secret, 10, 20));
});

it('shows no prefix on a key that was minted without one', function () {
    config()->set('sanctum.token_prefix', '');
    $user = User::factory()->create();
    $key = $user->ensurePrimaryApiToken();

    config()->set('sanctum.token_prefix', 'zlf_');

    expect($key->maskedSecret())->not->toContain('zlf_')
        ->and($key->maskedSecret())->toStartWith("{$key->id}|•");
});
