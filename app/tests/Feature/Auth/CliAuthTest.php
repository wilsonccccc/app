<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;

function pkce(): array
{
    $verifier = str_repeat('a', 64);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    return [$verifier, $challenge];
}

function authorizeQuery(string $challenge, string $redirectUri = 'http://127.0.0.1:51789/callback'): array
{
    return [
        'redirect_uri' => $redirectUri,
        'state' => 'state-token',
        'code_challenge' => $challenge,
        'name' => 'zilfu-cli (laptop)',
    ];
}

it('redirects guests to sign in', function () {
    [, $challenge] = pkce();

    $this->get('/cli/authorize?'.http_build_query(authorizeQuery($challenge)))
        ->assertRedirect('/signin');
});

it('renders the consent screen for an authenticated user', function () {
    [, $challenge] = pkce();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/cli/authorize?'.http_build_query(authorizeQuery($challenge)))
        ->assertOk()
        ->assertSee('Authorize CLI access')
        ->assertSee('zilfu-cli (laptop)')
        ->assertSee($user->email);
});

it('rejects a non-loopback redirect uri', function () {
    [, $challenge] = pkce();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/cli/authorize?'.http_build_query(authorizeQuery($challenge, 'https://evil.example.com/callback')))
        ->assertStatus(400);
});

it('mints a token on approval and redirects with a one-time code', function () {
    [$verifier, $challenge] = pkce();
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->post('/cli/authorize', authorizeQuery($challenge) + ['decision' => 'approve']);

    $location = $response->headers->get('Location');
    expect($location)->toStartWith('http://127.0.0.1:51789/callback?');

    parse_str(parse_url($location, PHP_URL_QUERY), $query);
    expect($query['state'])->toBe('state-token');
    expect($query)->toHaveKey('code');

    $cliTokens = $user->tokens()->where('is_primary', false);

    expect($cliTokens->count())->toBe(1);
    expect($cliTokens->first()->name)->toBe('zilfu-cli (laptop)');

    $token = $this->postJson('/cli/token', [
        'code' => $query['code'],
        'code_verifier' => $verifier,
    ])->assertOk()->json('token');

    expect($token)->toContain('|');
});

it('does not mint a token when the request is denied', function () {
    [, $challenge] = pkce();
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->post('/cli/authorize', authorizeQuery($challenge) + ['decision' => 'deny']);

    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query['error'])->toBe('access_denied');
    expect($user->tokens()->where('is_primary', false)->count())->toBe(0);
});

it('consumes the code so it cannot be exchanged twice', function () {
    [$verifier, $challenge] = pkce();
    $user = User::factory()->create();

    parse_str(parse_url(
        $this->actingAs($user)
            ->post('/cli/authorize', authorizeQuery($challenge) + ['decision' => 'approve'])
            ->headers->get('Location'),
        PHP_URL_QUERY
    ), $query);

    $this->postJson('/cli/token', ['code' => $query['code'], 'code_verifier' => $verifier])->assertOk();
    $this->postJson('/cli/token', ['code' => $query['code'], 'code_verifier' => $verifier])->assertStatus(400);
});

it('rejects a mismatched pkce verifier', function () {
    [, $challenge] = pkce();
    $user = User::factory()->create();

    parse_str(parse_url(
        $this->actingAs($user)
            ->post('/cli/authorize', authorizeQuery($challenge) + ['decision' => 'approve'])
            ->headers->get('Location'),
        PHP_URL_QUERY
    ), $query);

    $this->postJson('/cli/token', [
        'code' => $query['code'],
        'code_verifier' => str_repeat('b', 64),
    ])->assertStatus(400);
});

it('rejects an unknown code', function () {
    [$verifier] = pkce();

    $this->postJson('/cli/token', [
        'code' => 'does-not-exist',
        'code_verifier' => $verifier,
    ])->assertStatus(400);
});

afterEach(function () {
    Cache::flush();
});
