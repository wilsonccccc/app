<?php

use App\Models\User;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * The whole handshake, in the order a connector performs it: register, send
 * the user to consent, trade the code for a token, then actually call the
 * server with it. The pieces are covered in ConnectorOAuthTest; this is here
 * because they have to work in sequence, against real Passport, or the
 * connector fails at a step no unit of it can see.
 */
function registerConnectorClient(string $redirectUri = 'https://claude.ai/api/mcp/auth_callback'): string
{
    return test()->postJson('/oauth/register', [
        'client_name' => 'Claude',
        'redirect_uris' => [$redirectUri],
    ])->assertCreated()->json('client_id');
}

function pkceChallenge(string $verifier): string
{
    return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
}

it('carries a connector from consent through to a working token', function () {
    $user = User::factory()->create();
    $clientId = registerConnectorClient();
    $verifier = str_repeat('a', 64);
    $redirectUri = 'https://claude.ai/api/mcp/auth_callback';

    $query = http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'state' => 'connector-state',
        'code_challenge' => pkceChallenge($verifier),
        'code_challenge_method' => 'S256',
    ]);

    /**
     * The consent screen. It has to name the scope in words a person can
     * weigh, which is why mcp:use carries a description rather than its id.
     */
    $this->actingAs($user)
        ->get('/oauth/authorize?'.$query)
        ->assertOk()
        ->assertSee('Claude')
        ->assertSee('Read and write your posts, accounts, schedule and analytics');

    $approval = $this->actingAs($user)->post('/oauth/authorize', [
        'auth_token' => session('authToken'),
    ])->assertRedirectContains($redirectUri);

    $location = $approval->headers->get('Location');
    parse_str(parse_url($location, PHP_URL_QUERY), $params);

    expect($params['state'])->toBe('connector-state')
        ->and($params)->toHaveKey('code');

    $tokens = $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'code_verifier' => $verifier,
        'code' => $params['code'],
    ])->assertOk()->json();

    expect($tokens)->toHaveKeys(['access_token', 'refresh_token', 'expires_in']);

    /**
     * The point of all of it: the token opens the MCP server, as the user who
     * approved it and nobody else.
     */
    expect(mcpSessionEmail(['Authorization' => 'Bearer '.$tokens['access_token']]))
        ->toBe($user->email);

    /**
     * And it can be renewed without sending the user back to consent —
     * otherwise the connector dies the day the access token expires.
     */
    $refreshed = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $clientId,
        'refresh_token' => $tokens['refresh_token'],
        'scope' => 'mcp:use',
    ])->assertOk()->json();

    expect(mcpSessionEmail(['Authorization' => 'Bearer '.$refreshed['access_token']]))
        ->toBe($user->email);
});

it('refuses the code to a caller that cannot prove it started the flow', function () {
    $user = User::factory()->create();
    $clientId = registerConnectorClient();
    $redirectUri = 'https://claude.ai/api/mcp/auth_callback';

    $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'code_challenge' => pkceChallenge(str_repeat('a', 64)),
        'code_challenge_method' => 'S256',
    ]))->assertOk();

    $location = $this->actingAs($user)->post('/oauth/authorize', [
        'auth_token' => session('authToken'),
    ])->headers->get('Location');

    parse_str(parse_url($location, PHP_URL_QUERY), $params);

    /**
     * PKCE is the only thing standing between a stolen authorization code and
     * a token, since the client is public and has no secret to withhold.
     */
    $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'code_verifier' => str_repeat('b', 64),
        'code' => $params['code'],
    ])->assertStatus(400);
});

it('sends a signed-out user to consent by way of sign-in', function () {
    $user = User::factory()->create();
    $clientId = registerConnectorClient();

    $authorizeUrl = '/oauth/authorize?'.http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'code_challenge' => pkceChallenge(str_repeat('a', 64)),
        'code_challenge_method' => 'S256',
    ]);

    $this->get($authorizeUrl)->assertRedirect('/signin');

    /**
     * Adding the connector on a device you are not signed in on is the common
     * case, not the edge one, so sign-in has to hand the user back rather than
     * dropping them on the posts page with the connector left hanging.
     */
    $response = $this->post('/signin', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirectContains('/oauth/authorize');

    /**
     * Compared by parts rather than as a string: Symfony sorts a query string
     * when it stores the intended URL, so asserting the literal one we built
     * would test the ordering and nothing else.
     */
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $params);

    expect($params['client_id'])->toBe($clientId)
        ->and($params['scope'])->toBe('mcp:use')
        ->and($params['redirect_uri'])->toBe('https://claude.ai/api/mcp/auth_callback');
});

it('returns a new Google user to consent with their free trial started', function () {
    $clientId = registerConnectorClient();
    $authorizeUrl = '/oauth/authorize?'.http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'code_challenge' => pkceChallenge(str_repeat('a', 64)),
        'code_challenge_method' => 'S256',
    ]);

    $this->get($authorizeUrl)->assertRedirect('/signin');

    Socialite::fake('google', (new SocialiteUser)->map([
        'id' => 'connector-google-user',
        'name' => 'Connector User',
        'email' => 'connector@example.com',
    ]));

    $this->get('/auth/google/callback')->assertRedirect('/paywall');

    $user = User::query()->where('email', 'connector@example.com')->firstOrFail();
    $this->assertAuthenticatedAs($user);

    /**
     * Google already verified the address, so the paywall sends them into the
     * app, where the trial offer waits; consent stays saved for after it.
     */
    $this->get('/paywall')->assertRedirect(route('posts', ['upgrade' => 'pro']));

    Illuminate\Support\Facades\Queue::fake();
    fakeStripeTrials();
    config(['stripe.prices.pro' => 'price_pro_connector']);

    /**
     * Started from the in-app offer, an Inertia request: the consent screen is
     * not an Inertia page, so the answer is a full page visit to it.
     */
    $location = $this->post('/paywall/trial', [], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->headers->get('X-Inertia-Location');

    expect($location)->toContain('/oauth/authorize')
        ->and($user->fresh()->subscription('default')->onTrial())->toBeTrue();

    parse_str(parse_url($location, PHP_URL_QUERY), $params);

    expect($params['client_id'])->toBe($clientId)
        ->and($params['scope'])->toBe('mcp:use')
        ->and($params['redirect_uri'])->toBe('https://claude.ai/api/mcp/auth_callback');
});

it('exchanges a code sent as a form post, the way a connector sends it', function () {
    $user = User::factory()->create();
    $clientId = registerConnectorClient();
    $verifier = str_repeat('a', 64);
    $redirectUri = 'https://claude.ai/api/mcp/auth_callback';

    $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'code_challenge' => pkceChallenge($verifier),
        'code_challenge_method' => 'S256',
    ]))->assertOk();

    $location = $this->actingAs($user)->post('/oauth/authorize', [
        'auth_token' => session('authToken'),
    ])->headers->get('Location');

    parse_str(parse_url($location, PHP_URL_QUERY), $params);

    /**
     * Deliberately not postJson. RFC 6749 says the token endpoint takes
     * application/x-www-form-urlencoded and connectors send exactly that, so a
     * JSON-only body parser here is a 415 that only ever shows up in
     * production. Registration, by contrast, really is JSON.
     */
    $this->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'code_verifier' => $verifier,
        'code' => $params['code'],
    ], ['Content-Type' => 'application/x-www-form-urlencoded'])
        ->assertOk()
        ->assertJsonStructure(['access_token', 'refresh_token']);
});

it('rotates the refresh token and retires the one it replaces', function () {
    $user = User::factory()->create();
    $clientId = registerConnectorClient();
    $verifier = str_repeat('a', 64);
    $redirectUri = 'https://claude.ai/api/mcp/auth_callback';

    $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'code_challenge' => pkceChallenge($verifier),
        'code_challenge_method' => 'S256',
    ]))->assertOk();

    $location = $this->actingAs($user)->post('/oauth/authorize', [
        'auth_token' => session('authToken'),
    ])->headers->get('Location');

    parse_str(parse_url($location, PHP_URL_QUERY), $params);

    $first = $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'redirect_uri' => $redirectUri,
        'code_verifier' => $verifier,
        'code' => $params['code'],
    ])->assertOk()->json();

    $second = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $clientId,
        'refresh_token' => $first['refresh_token'],
    ])->assertOk()->json();

    expect($second['refresh_token'])->not->toBe($first['refresh_token']);

    /**
     * The client is public and holds no secret, so a leaked refresh token is
     * the whole account. OAuth 2.1 requires rotation for exactly that reason:
     * spending one has to retire it.
     */
    $replayed = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $clientId,
        'refresh_token' => $first['refresh_token'],
    ]);

    $replayed->assertStatus(400);

    /**
     * The code matters as much as the refusal: a connector reads
     * `invalid_grant` as "start over", and anything else as a transient fault
     * worth retrying with the same dead token.
     */
    expect($replayed->json('error'))->toBe('invalid_grant');
});
