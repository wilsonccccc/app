<?php

use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Posts\CreatePostsTool;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Cache::flush();
    Queue::fake();
});

function throttledPostPayload(Space $space, Account $account): array
{
    return [
        'space_id' => $space->id,
        'at' => now()->addHour()->getTimestampMs(),
        'is_draft' => false,
        'items' => [[
            'account_id' => $account->id,
            'social' => 'threads',
            'main' => ['content' => 'Threads post'],
        ]],
    ];
}

it('allows 120 mcp requests per user before throttling and isolates other users', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    for ($i = 0; $i < 120; $i++) {
        $this->actingAs($user, 'sanctum');
        mcpCall()->assertOk();
    }

    $this->actingAs($user, 'sanctum');
    mcpCall()->assertTooManyRequests()->assertHeader('Retry-After');

    $this->actingAs($otherUser, 'sanctum');
    mcpCall()->assertOk();
});

it('counts mcp requests apart from api requests', function () {
    $user = User::factory()->create();

    for ($i = 0; $i < 120; $i++) {
        $this->actingAs($user, 'sanctum')->getJson('/api/spaces')->assertSuccessful();
    }

    $this->actingAs($user, 'sanctum');
    mcpCall()->assertOk();
});

it('does not spend the mcp budget on requests without a valid token', function () {
    for ($i = 0; $i < 121; $i++) {
        mcpCall()->assertUnauthorized();
    }
});

it('allows 30 post creations per user through mcp before refusing and isolates other users', function () {
    // Keep the monthly Free quota from masking the per-minute limit.
    $space = Space::factory()->for(User::factory()->gifted())->create();
    $account = Account::factory()->for($space)->threads()->create();
    $otherSpace = Space::factory()->create();
    $otherAccount = Account::factory()->for($otherSpace)->threads()->create();

    for ($i = 0; $i < 30; $i++) {
        SocialMediaServer::actingAs($space->user)
            ->tool(CreatePostsTool::class, throttledPostPayload($space, $account))
            ->assertOk();
    }

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, throttledPostPayload($space, $account))
        ->assertHasErrors(['Too many posts created.']);

    expect(Post::query()->where('account_id', $account->id)->count())->toBe(30);

    SocialMediaServer::actingAs($otherSpace->user)
        ->tool(CreatePostsTool::class, throttledPostPayload($otherSpace, $otherAccount))
        ->assertOk();
});

it('shares the post creation budget between the api and mcp', function () {
    $space = Space::factory()->for(User::factory()->gifted())->create();
    $account = Account::factory()->for($space)->threads()->create();

    for ($i = 0; $i < 30; $i++) {
        SocialMediaServer::actingAs($space->user)
            ->tool(CreatePostsTool::class, throttledPostPayload($space, $account))
            ->assertOk();
    }

    $this->actingAs($space->user, 'sanctum')
        ->postJson("/api/spaces/{$space->id}/posts", throttledPostPayload($space, $account))
        ->assertTooManyRequests();
});
