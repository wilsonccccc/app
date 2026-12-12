<?php

use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use League\OAuth2\Server\Exception\OAuthServerException;

it('tells an unauthenticated caller where to go and authorize', function () {
    $response = mcpCall()->assertUnauthorized();

    /**
     * The discovery hint is the whole handshake: a connector reads
     * resource_metadata off this header and follows it, so a bare 401 leaves
     * it with nowhere to start.
     */
    expect($response->headers->get('WWW-Authenticate'))
        ->toContain('resource_metadata=')
        ->toContain('/.well-known/oauth-protected-resource/mcp/social-media');
});

it('publishes protected resource metadata for the MCP endpoint', function () {
    $this->getJson('/.well-known/oauth-protected-resource/mcp/social-media')
        ->assertOk()
        ->assertJson([
            'resource' => url('/mcp/social-media'),
            'authorization_servers' => [url('/')],
            'scopes_supported' => ['mcp:use'],
        ]);
});

it('publishes authorization server metadata pointing at Passport', function () {
    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJson([
            'issuer' => url('/'),
            'authorization_endpoint' => url('/oauth/authorize'),
            'token_endpoint' => url('/oauth/token'),
            'registration_endpoint' => url('/oauth/register'),
            'code_challenge_methods_supported' => ['S256'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'scopes_supported' => ['mcp:use'],
        ]);
});

it('registers a public client for a connector that asks', function () {
    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Claude',
        'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
    ])->assertCreated();

    /**
     * No secret comes back on purpose: the client is public and proves itself
     * with PKCE instead, which is what a connector can actually keep.
     */
    $response->assertJson([
        'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        'scope' => 'mcp:use',
        'token_endpoint_auth_method' => 'none',
    ]);

    expect(Client::query()->find($response->json('client_id')))
        ->not->toBeNull()
        ->name->toBe('Claude');
});

it('registers a client for the claude.com callback Anthropic is moving to', function () {
    $this->postJson('/oauth/register', [
        'client_name' => 'Claude',
        'redirect_uris' => ['https://claude.com/api/mcp/auth_callback'],
    ])->assertCreated();
});

it('refuses to register a client pointing anywhere we do not serve', function () {
    /**
     * The allow-list is what keeps an open registration endpoint from being
     * worth attacking: a client can only ever hand a code back to a host we
     * named, so registering one buys an attacker nothing.
     */
    $this->postJson('/oauth/register', [
        'client_name' => 'Not Claude',
        'redirect_uris' => ['https://attacker.example/callback'],
    ])
        ->assertStatus(400)
        ->assertJson(['error' => 'invalid_redirect_uri']);

    expect(Client::query()->count())->toBe(0);
});

it('still accepts the personal access tokens every existing client uses', function () {
    /**
     * The regression that matters. The CLI, the SDK and the editor clients in
     * settings all paste a Sanctum token at this endpoint, and adding OAuth
     * must not have moved that door.
     */
    $user = User::factory()->create();
    $token = $user->createToken('cli')->plainTextToken;

    mcpCall(['Authorization' => 'Bearer '.$token])->assertOk();

    expect(mcpSessionEmail(['Authorization' => 'Bearer '.$token]))->toBe($user->email);
    expect($user->fresh()->last_activity_at)->not->toBeNull();
});

it('accepts an OAuth access token', function () {
    $user = User::factory()->create();

    Passport::actingAs($user, ['mcp:use']);

    mcpCall()->assertOk();

    expect(mcpSessionEmail())->toBe($user->email);
    expect($user->fresh()->last_activity_at)->not->toBeNull();
});

it('refuses an OAuth access token without the MCP scope', function () {
    Passport::actingAs(User::factory()->create());

    mcpCall()->assertForbidden();
});

it('refuses a malformed token without reporting it as an error', function () {
    /**
     * Passport reports every bearer token it rejects. A client stuck on a bad
     * token retries all day, and each retry became an error report.
     */
    Exceptions::fake();

    mcpCall(['Authorization' => 'Bearer not-a-token'])->assertUnauthorized();

    Exceptions::assertNotReported(OAuthServerException::class);
});

it('still reports an OAuth failure on our side', function () {
    Exceptions::fake();

    report(OAuthServerException::serverError('Signing key unreadable'));

    Exceptions::assertReported(OAuthServerException::class);
});

it('knows the mcp:use scope without reading the route file', function () {
    /**
     * Registered in AppServiceProvider rather than left to Mcp::oauthRoutes(),
     * because a box with cached routes never runs routes/ai.php — and then the
     * consent screen would ask for a scope it cannot describe.
     */
    expect(Passport::scopes()->pluck('id')->all())->toContain('mcp:use');
});
