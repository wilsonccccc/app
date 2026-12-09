<?php

use App\Enums\OrganizationRole;
use App\Models\Space;
use App\Models\User;
use App\Models\Webhook;
use Dedoc\Scramble\Scramble;

it('lists webhooks for a space', function () {
    $space = Space::factory()->create();
    $records = Webhook::factory()->count(3)->for($space)->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    Webhook::factory()->for($otherSpace)->create();

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/webhooks")
        ->assertSuccessful();

    expect($response->json('data.*.id'))->toEqualCanonicalizing($records->modelKeys());
});

it('returns 403 for another user space', function () {
    $space = Space::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->getJson("/api/spaces/{$space->id}/webhooks")
        ->assertForbidden();
});

it('creates a webhook and returns secret', function () {
    $space = Space::factory()->create();

    $response = $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/webhooks", [
            'url' => 'https://example.com/webhook',
            'events' => ['post.published', 'post.failed'],
        ])
        ->assertCreated()
        ->assertJsonPath('data.url', 'https://example.com/webhook')
        ->assertJsonPath('data.events', ['post.published', 'post.failed'])
        ->assertJsonPath('data.is_active', true);

    expect($response->json('secret'))->toBeString()->toHaveLength(32);

    $this->assertDatabaseHas('webhooks', [
        'space_id' => $space->id,
        'url' => 'https://example.com/webhook',
    ]);
});

it('does not return secret on list', function () {
    $space = Space::factory()->create();
    Webhook::factory()->for($space)->create();

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/webhooks")
        ->assertSuccessful();

    expect($response->json('data.0'))->not->toHaveKey('secret');
});

it('updates a webhook', function () {
    $space = Space::factory()->create();
    $webhook = Webhook::factory()->for($space)->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}", [
            'url' => 'https://updated.com/hook',
            'is_active' => false,
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.url', 'https://updated.com/hook')
        ->assertJsonPath('data.is_active', false);
});

it('keeps creators out of webhook management', function () {
    $space = Space::factory()->create();
    $webhook = Webhook::factory()->for($space)->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, [
        'permissions' => OrganizationRole::Creator->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->getJson("/api/spaces/{$space->id}/webhooks")
        ->assertForbidden();

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/webhooks", [
            'url' => 'https://member.example.com/hook',
            'events' => ['post.published'],
        ])->assertForbidden();

    $this->actingAs($member)
        ->putJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}", [
            'url' => 'https://hijacked.example.com/hook',
            'is_active' => false,
        ])->assertForbidden();

    $this->actingAs($member)
        ->deleteJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}")
        ->assertForbidden();

    $this->assertDatabaseHas('webhooks', ['id' => $webhook->id, 'url' => $webhook->url]);
});

it('lets managers manage webhooks', function () {
    $space = Space::factory()->create();
    $manager = User::factory()->create();
    $space->members()->attach($manager->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
    ]);

    $webhook = Webhook::factory()->for($space)->create();

    $this->actingAs($manager)
        ->getJson("/api/spaces/{$space->id}/webhooks")
        ->assertSuccessful();

    $this->actingAs($manager)
        ->putJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}", [
            'url' => 'https://manager.example.com/hook',
            'is_active' => false,
        ])
        ->assertSuccessful();

    $this->actingAs($manager)
        ->deleteJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('webhooks', ['id' => $webhook->id]);
});

it('rotates the signing secret and returns the new one', function () {
    $space = Space::factory()->create();
    $webhook = Webhook::factory()->for($space)->create();
    $original = $webhook->secret;

    $response = $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}/rotate")
        ->assertSuccessful()
        ->assertJsonPath('data.id', $webhook->id)
        ->assertJsonPath('data.url', $webhook->url);

    $rotated = $response->json('secret');

    expect($rotated)->toBeString()->toHaveLength(32)->not->toBe($original)
        ->and($webhook->fresh()->secret)->toBe($rotated);
});

/**
 * The route is shared between web and API, and the webhooks page reveals the
 * new secret from flash data — so the Inertia branch has to redirect back with
 * it rather than answer in JSON.
 */
it('flashes the new secret back to the webhooks page', function () {
    $space = Space::factory()->create();
    $webhook = Webhook::factory()->for($space)->create();

    $this->actingAs($space->user)
        ->from('/webhooks')
        ->post("/spaces/{$space->id}/webhooks/{$webhook->id}/rotate")
        ->assertRedirect('/webhooks')
        ->assertSessionHas('new_webhook_secret', fn (string $secret) => $secret === $webhook->fresh()->secret);
});

it('does not return the rotated secret on a later list', function () {
    $space = Space::factory()->create();
    $webhook = Webhook::factory()->for($space)->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}/rotate")
        ->assertSuccessful();

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/webhooks")
        ->assertSuccessful();

    expect($response->json('data.0'))->not->toHaveKey('secret');
});

it('forbids a member from rotating the signing secret', function () {
    $space = Space::factory()->create();
    $webhook = Webhook::factory()->for($space)->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => ['create_posts'], 'joined_at' => now()]);

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}/rotate")
        ->assertForbidden();

    expect($webhook->fresh()->secret)->toBe($webhook->secret);
});

it('forbids another user from rotating the signing secret', function () {
    $space = Space::factory()->create();
    $webhook = Webhook::factory()->for($space)->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->postJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}/rotate")
        ->assertForbidden();

    expect($webhook->fresh()->secret)->toBe($webhook->secret);
});

it('deletes a webhook', function () {
    $space = Space::factory()->create();
    $webhook = Webhook::factory()->for($space)->create();

    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('webhooks', ['id' => $webhook->id]);
});

it('rejects invalid url', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/webhooks", [
            'url' => 'not-a-url',
            'events' => ['post.published'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['url']);
});

it('rejects invalid events', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/webhooks", [
            'url' => 'https://example.com/webhook',
            'events' => ['invalid.event'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['events.0']);
});

it('rejects empty events', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/webhooks", [
            'url' => 'https://example.com/webhook',
            'events' => [],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['events']);
});

it('forbids another user from updating webhook', function () {
    $space = Space::factory()->create();
    $webhook = Webhook::factory()->for($space)->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->putJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}", [
            'url' => 'https://evil.com/hook',
        ])
        ->assertForbidden();
});

/**
 * The secret is attached with `->additional()`, which Scramble cannot see, so
 * without the response attributes it silently drops out of openapi.json — and
 * with it, out of the generated SDK. An integrator reading only the types would
 * conclude signature verification is impossible.
 */
it('documents the signing secret on every response that returns one', function () {
    $generator = app(Dedoc\Scramble\Generator::class);
    $spec = $generator(Scramble::getGeneratorConfig('default'));

    $bodies = collect([
        'create 201' => $spec['paths']['/spaces/{space}/webhooks']['post']['responses'][201],
        'rotate 200' => $spec['paths']['/spaces/{space}/webhooks/{webhook}/rotate']['post']['responses'][200],
    ])->map(fn (array $response) => $response['content']['application/json']['schema']);

    $bodies->each(function (array $schema) {
        expect($schema['properties']['secret'])->toBe(['type' => 'string'])
            ->and($schema['properties']['data'])->toBe(['$ref' => '#/components/schemas/WebhookResource'])
            ->and($schema['required'])->toBe(['data', 'secret']);
    });
});

it('keeps the signing secret out of the webhook resource itself', function () {
    $generator = app(Dedoc\Scramble\Generator::class);
    $spec = $generator(Scramble::getGeneratorConfig('default'));

    expect($spec['components']['schemas']['WebhookResource']['properties'])->not->toHaveKey('secret');
});

it('forbids another user from deleting webhook', function () {
    $space = Space::factory()->create();
    $webhook = Webhook::factory()->for($space)->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->deleteJson("/api/spaces/{$space->id}/webhooks/{$webhook->id}")
        ->assertForbidden();
});
