<?php

use App\Actions\ImportPost;
use App\Enums\PostCreatedWith;
use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Posts\CreatePostsTool;
use App\Mcp\Tools\Posts\GetPostTool;
use App\Mcp\Tools\Posts\ListPostsTool;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->space = Space::factory()->create();
    $this->account = Account::factory()->for($this->space)->create(['social' => 'threads']);
    $this->payload = [
        'space_id' => $this->space->id,
        'is_draft' => true,
        'created_with' => 'import',
        'items' => [[
            'account_id' => $this->account->id,
            'social' => 'threads',
            'main' => ['content' => 'Source test'],
            'children' => [['content' => 'Reply']],
        ]],
    ];
});

it('assigns creation source from the entry point and preserves it on edits', function (string $prefix, string $header, string $expected) {
    $response = $this->actingAs($this->space->user)
        ->withHeader('X-Zilfu-Client', $header)
        ->postJson("{$prefix}/spaces/{$this->space->id}/posts", $this->payload)
        ->assertCreated()
        ->assertJsonPath('data.0.created_with', $expected)
        ->assertJsonPath('data.0.children.0.created_with', $expected);

    $post = Post::findOrFail($response->json('data.0.id'));
    expect($post->created_with)->toBe(PostCreatedWith::from($expected));

    $this->putJson("/spaces/{$this->space->id}/posts/{$post->id}", [
        'content' => 'Edited on Web',
        'created_with' => 'web',
        'children' => [['content' => 'Replacement reply']],
    ])->assertSuccessful()->assertJsonPath('data.created_with', $expected);

    expect($post->fresh()->created_with->value)->toBe($expected)
        ->and($post->children()->sole()->created_with->value)->toBe($expected);
})->with([
    'web ignores client header' => ['', 'cli', 'web'],
    'api' => ['/api', '', 'api'],
    'cli' => ['/api', 'cli', 'cli'],
    'unsupported client falls back to api' => ['/api', 'mcp', 'api'],
]);

it('records MCP on parents and replies and returns it from all post tools', function () {
    SocialMediaServer::actingAs($this->space->user)
        ->tool(CreatePostsTool::class, $this->payload)
        ->assertOk()
        ->assertSee('"created_with":"mcp"');

    expect(Post::all()->every(fn (Post $post) => $post->created_with === PostCreatedWith::Mcp))->toBeTrue();
    $post = Post::whereNull('parent_id')->sole();

    SocialMediaServer::actingAs($this->space->user)
        ->tool(GetPostTool::class, ['space_id' => $this->space->id, 'post_id' => $post->id])
        ->assertOk()->assertSee('"created_with":"mcp"');
    SocialMediaServer::actingAs($this->space->user)
        ->tool(ListPostsTool::class, ['space_id' => $this->space->id])
        ->assertOk()->assertSee('"created_with":"mcp"');
});

it('marks new imports and preserves an existing source when refreshing', function () {
    $payload = [
        'platform_id' => 'platform-123',
        'text' => 'Imported text',
        'permalink' => 'https://example.com/post',
        'published_at' => now(),
        'media' => [],
    ];
    $import = app(ImportPost::class);
    $post = $import($this->account, $payload);
    expect($post->created_with)->toBe(PostCreatedWith::Import);

    $post->update(['created_with' => PostCreatedWith::Cli]);
    $refreshed = $import($this->account, $payload);
    expect($refreshed->id)->toBe($post->id)
        ->and($refreshed->created_with)->toBe(PostCreatedWith::Cli);
});

it('returns null for unknown historical origins', function () {
    $post = Post::factory()->for($this->space->user)->for($this->account)->create();
    $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/posts/{$post->id}")
        ->assertSuccessful()->assertJsonPath('data.created_with', null);
});
