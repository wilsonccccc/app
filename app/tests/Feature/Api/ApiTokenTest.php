<?php

use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\Event;

it('creates a token and returns json', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/api-tokens', ['name' => 'My Token'])
        ->assertCreated()
        ->assertJsonStructure(['token']);
});

it('validates name is required', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/api-tokens', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

it('deletes a token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('Test Token');

    $this->actingAs($user)
        ->deleteJson("/api/api-tokens/{$token->accessToken->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $token->accessToken->id,
    ]);
});

it('returns 401 for unauthenticated requests', function () {
    $this->postJson('/api/api-tokens')->assertUnauthorized();
    $this->deleteJson('/api/api-tokens/1')->assertUnauthorized();
});

/**
 * The key is readable back in full, so it is reachable from a browser session
 * only. On the token mount a `['*']` bearer would otherwise trade itself for
 * the credential that outranks it.
 *
 * 405 rather than 404 because `/api/api-tokens/{token}` still claims the path
 * for DELETE — what matters is that no POST answers and no key comes back.
 */
it('keeps reveal and rotate off the token mount', function () {
    $user = User::factory()->create();
    $key = $user->ensurePrimaryApiToken()->secret;

    foreach (['reveal', 'rotate'] as $action) {
        $response = $this->withHeader('Authorization', "Bearer {$key}")
            ->postJson("/api/api-tokens/{$action}");

        expect($response->isSuccessful())->toBeFalse()
            ->and($response->json('value'))->toBeNull();
    }
});

it('requires a session to reveal or rotate', function () {
    $this->postJson('/api-tokens/reveal')->assertUnauthorized();
    $this->postJson('/api-tokens/rotate')->assertUnauthorized();
});

it('reveals the api key, minting one for an account that has none', function () {
    // Created without model events, so nothing has provisioned a key for it.
    $user = User::factory()->createQuietly();

    expect($user->primaryApiToken())->toBeNull();

    $response = $this->actingAs($user)
        ->postJson('/api-tokens/reveal')
        ->assertOk();

    $key = $user->refresh()->primaryApiToken();

    expect($response->json('value'))->toBe($key->secret)
        ->and($response->json('masked'))->toBe($key->maskedSecret());
});

it('reveals the same key every time', function () {
    $user = User::factory()->create();

    $first = $this->actingAs($user)->postJson('/api-tokens/reveal')->json('value');
    $second = $this->actingAs($user)->postJson('/api-tokens/reveal')->json('value');

    expect($second)->toBe($first)
        ->and($user->tokens()->where('is_primary', true)->count())->toBe(1);
});

/**
 * Bearer assertions never go through actingAs: a session left open by the
 * helper would answer for the guard and pass the test on its own.
 */
it('authenticates with the revealed key', function () {
    $user = User::factory()->create();
    $key = $user->ensurePrimaryApiToken()->secret;

    $this->withHeader('Authorization', "Bearer {$key}")
        ->getJson('/api/session')
        ->assertOk()
        ->assertJsonPath('data.email', $user->email);
});

it('rotates the api key and kills the old one', function () {
    $user = User::factory()->create();
    $old = $user->ensurePrimaryApiToken()->secret;
    $new = $user->rotatePrimaryApiToken()->secret;

    expect($new)->not->toBe($old)
        ->and($user->tokens()->where('is_primary', true)->count())->toBe(1);

    $this->withHeader('Authorization', "Bearer {$old}")->getJson('/api/session')->assertUnauthorized();
    $this->withHeader('Authorization', "Bearer {$new}")->getJson('/api/session')->assertOk();
});

it('returns the new key from the rotate endpoint', function () {
    $user = User::factory()->create();
    $old = $user->ensurePrimaryApiToken()->secret;

    $response = $this->actingAs($user)->postJson('/api-tokens/rotate')->assertOk();

    expect($response->json('value'))->not->toBe($old)
        ->and($response->json('value'))->toBe($user->refresh()->primaryApiToken()->secret);
});

it('leaves hand-made tokens alone when the key rotates', function () {
    $user = User::factory()->create();
    $other = $user->createToken('CI')->plainTextToken;

    $user->rotatePrimaryApiToken();

    $this->withHeader('Authorization', "Bearer {$other}")->getJson('/api/session')->assertOk();
});

it('refuses to delete the api key', function () {
    $user = User::factory()->create();
    $key = $user->ensurePrimaryApiToken();

    $this->actingAs($user)
        ->deleteJson("/api/api-tokens/{$key->id}")
        ->assertForbidden();

    $this->assertDatabaseHas('personal_access_tokens', ['id' => $key->id]);
});

it('never stores a hand-made token in cleartext', function () {
    $user = User::factory()->create();
    $token = $user->createToken('CI');

    expect($token->accessToken->refresh()->secret)->toBeNull()
        ->and($token->accessToken->is_primary)->toBeFalse();
});

/**
 * Rotating is a delete followed by a mint. If the mint fails after the delete
 * lands, an account that had a working key is left with none — so the pair has
 * to be atomic. The same transaction is what the row lock hangs off.
 */
it('keeps the old key when minting its replacement fails', function () {
    $user = User::factory()->create();
    $old = $user->primaryApiToken();

    Event::listen(
        'eloquent.creating: '.PersonalAccessToken::class,
        fn () => throw new RuntimeException('mint failed'),
    );

    expect(fn () => $user->rotatePrimaryApiToken())->toThrow(RuntimeException::class);

    expect($user->refresh()->primaryApiToken()?->id)->toBe($old->id)
        ->and($user->tokens()->where('is_primary', true)->count())->toBe(1);
});

it('leaves exactly one key behind however often it is rotated', function () {
    $user = User::factory()->create();

    $user->rotatePrimaryApiToken();
    $user->rotatePrimaryApiToken();
    $user->rotatePrimaryApiToken();

    expect($user->refresh()->tokens()->where('is_primary', true)->count())->toBe(1);
});
