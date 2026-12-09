<?php

use App\Enums\Plan;
use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Mail\Approvals\ApprovalRequested;
use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Posts\CreatePostsTool;
use App\Mcp\Tools\Posts\GetPostTool;
use App\Mcp\Tools\Posts\ListPostsTool;
use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostReview;
use App\Models\Space;
use App\Models\User;
use App\Services\PostQuota;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * Attach a member to a space with the given permission strings.
 *
 * @param  array<int, string>  $permissions
 */
function mcpMember(Space $space, array $permissions): User
{
    $user = User::factory()->create();
    $space->members()->attach($user->id, ['permissions' => $permissions, 'joined_at' => now()]);

    return $user;
}

it('creates a scheduled post', function () {
    Queue::fake();
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'Hello MCP'],
            ]],
        ])
        ->assertOk()
        ->assertSee('"content":"Hello MCP"')
        ->assertSee('"status":"Scheduled"');

    $this->assertDatabaseHas('posts', [
        'content' => 'Hello MCP',
        'status' => PostStatus::Scheduled->value,
        'account_id' => $account->id,
    ]);
    Queue::assertNotPushed(PublishPost::class);
});

it('creates a draft post with scheduled_at null', function () {
    Queue::fake();
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'is_draft' => true,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'Draft'],
            ]],
        ])
        ->assertOk()
        ->assertSee('"status":"Draft"');

    $this->assertDatabaseHas('posts', [
        'content' => 'Draft',
        'status' => PostStatus::Draft->value,
        'scheduled_at' => null,
    ]);
    Queue::assertNotPushed(PublishPost::class);
});

it('publishes immediately when not draft and no at', function () {
    Queue::fake();
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'is_draft' => false,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'Publish now'],
            ]],
        ])
        ->assertOk();

    Queue::assertPushed(PublishPost::class, 1);
});

it('routes a non-publisher into approval instead of publishing (mirrors the web/API)', function () {
    Mail::fake();
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);
    $member = mcpMember($space, ['create_posts', 'edit_posts']);

    SocialMediaServer::actingAs($member)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'at' => now()->addDay()->getTimestampMs(),
            'is_draft' => false,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'please review'],
            ]],
        ])
        ->assertOk()
        ->assertSee('"status":"PendingApproval"');

    $review = PostReview::where('space_id', $space->id)->first();
    expect($review)->not->toBeNull();
    expect($review->publish_now)->toBeFalse();
    expect(Post::whereKey($review->post_id)->where('status', PostStatus::PendingApproval)->count())->toBe(1);
    Mail::assertQueued(ApprovalRequested::class);
    Queue::assertNotPushed(PublishPost::class);
});

it('submits a non-publisher publish-now post for approval as publish-now', function () {
    Mail::fake();
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);
    $member = mcpMember($space, ['create_posts']);

    SocialMediaServer::actingAs($member)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'is_draft' => false,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'publish after review'],
            ]],
        ])
        ->assertOk()
        ->assertSee('"status":"PendingApproval"');

    $review = PostReview::where('space_id', $space->id)->first();
    expect($review->publish_now)->toBeTrue();
    Queue::assertNotPushed(PublishPost::class);
});

it('publishes directly for a member who can publish', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);
    $member = mcpMember($space, ['create_posts', 'publish_posts']);

    SocialMediaServer::actingAs($member)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'is_draft' => false,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'ship it'],
            ]],
        ])
        ->assertOk();

    Queue::assertPushed(PublishPost::class, 1);
    expect(PostReview::count())->toBe(0);
});

it('keeps a draft a draft for a non-publisher and never routes it to approval', function () {
    Mail::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);
    $member = mcpMember($space, ['create_posts']);

    SocialMediaServer::actingAs($member)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'is_draft' => true,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'just a draft'],
            ]],
        ])
        ->assertOk()
        ->assertSee('"status":"Draft"');

    expect(PostReview::count())->toBe(0);
    Mail::assertNotQueued(ApprovalRequested::class);
});

it('errors when a read-only member creates posts', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);
    $member = mcpMember($space, []);

    SocialMediaServer::actingAs($member)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'is_draft' => true,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'no perms'],
            ]],
        ])
        ->assertHasErrors(['You do not have access to this space.']);

    $this->assertDatabaseMissing('posts', ['content' => 'no perms']);
});

it('creates thread replies with order', function () {
    Queue::fake();
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'at' => now()->addHour()->getTimestampMs(),
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'Thread parent'],
                'children' => [
                    ['content' => 'Reply 1'],
                    ['content' => 'Reply 2'],
                ],
            ]],
        ])
        ->assertOk();

    $parent = Post::whereNull('parent_id')->where('content', 'Thread parent')->first();
    expect($parent->children)->toHaveCount(2);
    expect($parent->children->first()->order)->toBe(1);
    expect($parent->children->last()->order)->toBe(2);
});

it('creates a cluster across multiple accounts with a shared cluster_id', function () {
    Queue::fake();
    $space = Space::factory()->create();
    $a1 = Account::factory()->for($space)->create(['social' => 'threads']);
    $a2 = Account::factory()->for($space)->facebook()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'at' => now()->addHour()->getTimestampMs(),
            'items' => [
                ['account_id' => $a1->id, 'social' => 'threads', 'main' => ['content' => 'A1']],
                ['account_id' => $a2->id, 'social' => 'facebook', 'main' => ['content' => 'A2']],
            ],
        ])
        ->assertOk();

    $posts = Post::whereNull('parent_id')->latest('id')->take(2)->get();
    expect($posts)->toHaveCount(2);
    expect($posts->first()->cluster_id)->toBe($posts->last()->cluster_id);
});

it('attaches media to the post', function () {
    Queue::fake();
    Bus::fake();
    Storage::fake('s3');

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    $sourcePath = "uploads/{$space->user->id}/abc.jpg";
    Storage::disk('s3')->put($sourcePath, fakeJpeg(1080, 1080));
    $url = Storage::disk('s3')->url($sourcePath);

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'at' => now()->addHour()->getTimestampMs(),
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => [
                    'content' => 'With media',
                    'media' => [['url' => $url, 'type' => 'image']],
                ],
            ]],
        ])
        ->assertOk();

    $post = Post::where('content', 'With media')->first();
    expect($post->media)->toHaveCount(1);
});

it('replicates media when sharing across multiple accounts in one cluster', function () {
    Queue::fake();
    Bus::fake();
    Storage::fake('s3');

    $space = Space::factory()->create();
    $a1 = Account::factory()->for($space)->create(['social' => 'threads']);
    $a2 = Account::factory()->for($space)->create(['social' => 'instagram']);

    $sourcePath = "uploads/{$space->user->id}/shared.jpg";
    Storage::disk('s3')->put($sourcePath, fakeJpeg(1080, 1080));
    $url = Storage::disk('s3')->url($sourcePath);

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'at' => now()->addHour()->getTimestampMs(),
            'items' => [
                [
                    'account_id' => $a1->id,
                    'social' => 'threads',
                    'main' => ['content' => 'A1', 'media' => [['url' => $url, 'type' => 'image']]],
                ],
                [
                    'account_id' => $a2->id,
                    'social' => 'instagram',
                    'main' => ['content' => 'A2', 'media' => [['url' => $url, 'type' => 'image']]],
                ],
            ],
        ])
        ->assertOk();

    $resolved = Post::where('content', 'A1')->first()->media->first();

    // Each account's post gets its own replicated row, and the uploaded asset is
    // also retained once in the space library (post_id null).
    expect(Media::where('path', $resolved->path)->whereNotNull('post_id')->count())->toBe(2);
    expect(Media::where('path', $resolved->path)->whereNull('post_id')->count())->toBe(1);
});

it('stores metadata on the post', function () {
    Queue::fake();
    Bus::fake();
    Storage::fake('s3');
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->tiktok()->create();
    $sourcePath = "uploads/{$space->user->id}/tiktok-metadata.jpg";
    Storage::disk('s3')->put($sourcePath, fakeJpeg(1080, 1080));
    $url = Storage::disk('s3')->url($sourcePath);

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'at' => now()->addHour()->getTimestampMs(),
            'items' => [[
                'account_id' => $account->id,
                'social' => 'tiktok',
                'main' => [
                    'content' => 'Tik',
                    'media' => [['url' => $url, 'type' => 'image']],
                ],
                'metadata' => [
                    'privacy_level' => 'PUBLIC_TO_EVERYONE',
                    'allow_comments' => true,
                ],
            ]],
        ])
        ->assertOk();

    $post = Post::where('content', 'Tik')->first();
    expect($post->metadata)->toHaveKey('privacy_level', 'PUBLIC_TO_EVERYONE');
    expect($post->metadata)->toHaveKey('allow_comments', true);
});

it('errors when creating posts in another user space', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);
    $otherUser = User::factory()->create();

    SocialMediaServer::actingAs($otherUser)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'at' => now()->addHour()->getTimestampMs(),
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'Nope'],
            ]],
        ])
        ->assertHasErrors(['You do not have access to this space.']);

    $this->assertDatabaseMissing('posts', ['content' => 'Nope']);
});

it('refuses an MCP fan-out that needs more posts than the owner has left, creating nothing', function () {
    Queue::fake();
    $space = Space::factory()->create();
    $accounts = Account::factory()->count(3)->for($space)->create(['social' => 'threads']);

    // Limit-minus-one posts are already spent, so a three-account call cannot fit.
    Post::factory()->count(Plan::Free->monthlyPostLimit() - 1)->for($space->user)->for($accounts->first())->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'items' => $accounts->map(fn (Account $account) => [
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'Over the cap'],
            ])->all(),
        ])
        ->assertHasErrors(['This counts as 3 posts (one per account) but only 1 is left on your Free plan this month. Upgrade to create more.']);

    $this->assertDatabaseMissing('posts', ['content' => 'Over the cap']);
    expect(app(PostQuota::class)->postsUsedThisMonth($space->user))->toBe(Plan::Free->monthlyPostLimit() - 1);
    Queue::assertNotPushed(PublishPost::class);
});

it('errors when posting to an account from another space', function () {
    Queue::fake();
    $space = Space::factory()->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    $foreignAccount = Account::factory()->for($otherSpace)->create(['social' => 'threads']);

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'at' => now()->addHour()->getTimestampMs(),
            'items' => [[
                'account_id' => $foreignAccount->id,
                'social' => 'threads',
                'main' => ['content' => 'Leak'],
            ]],
        ])
        ->assertHasErrors(['Account not found.']);

    $this->assertDatabaseMissing('posts', ['content' => 'Leak']);
});

it('errors when creating posts for a missing space', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(CreatePostsTool::class, [
            'space_id' => 999999,
            'is_draft' => true,
            'items' => [[
                'account_id' => 1,
                'social' => 'threads',
                'main' => ['content' => 'X'],
            ]],
        ])
        ->assertHasErrors(['Space not found.']);
});

it('errors when items are missing', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
        ])
        ->assertHasErrors(['Select at least one account.']);
});

it('errors when main content exceeds the threads limit', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'is_draft' => true,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => str_repeat('a', 501)],
            ]],
        ])
        ->assertHasErrors(['Content for threads cannot exceed 500 characters.']);
});

it('rejects unknown media type', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);
    $media = Media::factory()->for($space->user)->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(CreatePostsTool::class, [
            'space_id' => $space->id,
            'is_draft' => true,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => [
                    'content' => 'bad media',
                    'media' => [['id' => $media->id, 'type' => 'audio']],
                ],
            ]],
        ])
        ->assertHasErrors(['type']);
});

it('lists top-level posts and excludes thread children', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $parent = Post::factory()->for($space->user)->for($account)->create([
        'content' => 'Parent post',
        'parent_id' => null,
    ]);
    Post::factory()->for($space->user)->for($account)->create([
        'content' => 'Child reply',
        'parent_id' => $parent->id,
        'cluster_id' => $parent->cluster_id,
    ]);

    SocialMediaServer::actingAs($space->user)
        ->tool(ListPostsTool::class, ['space_id' => $space->id])
        ->assertOk()
        ->assertSee('"content":"Parent post"')
        ->assertSee('"total":1');
});

it('excludes posts from accounts in other spaces', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    $otherAccount = Account::factory()->for($otherSpace)->create();

    Post::factory()->for($space->user)->for($account)->create(['content' => 'Mine']);
    Post::factory()->for($space->user)->for($otherAccount)->create(['content' => 'Other space']);

    SocialMediaServer::actingAs($space->user)
        ->tool(ListPostsTool::class, ['space_id' => $space->id])
        ->assertOk()
        ->assertSee('"content":"Mine"')
        ->assertDontSee('"content":"Other space"')
        ->assertSee('"total":1');
});

it('filters posts by status', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create(['content' => 'Sched']);
    Post::factory()->for($space->user)->for($account)->draft()->create(['content' => 'Drafted']);

    SocialMediaServer::actingAs($space->user)
        ->tool(ListPostsTool::class, ['space_id' => $space->id, 'status' => 'Draft'])
        ->assertOk()
        ->assertSee('"content":"Drafted"')
        ->assertDontSee('"content":"Sched"');
});

it('filters posts by account_id', function () {
    $space = Space::factory()->create();
    $a1 = Account::factory()->for($space)->create();
    $a2 = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($a1)->create(['content' => 'On A1']);
    Post::factory()->for($space->user)->for($a2)->create(['content' => 'On A2']);

    SocialMediaServer::actingAs($space->user)
        ->tool(ListPostsTool::class, ['space_id' => $space->id, 'account_id' => $a1->id])
        ->assertOk()
        ->assertSee('"content":"On A1"')
        ->assertDontSee('"content":"On A2"');
});

it('filters posts by from/to date range as ms timestamps', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create([
        'content' => 'Old',
        'scheduled_at' => now()->subDays(10),
    ]);
    Post::factory()->for($space->user)->for($account)->create([
        'content' => 'In range',
        'scheduled_at' => now()->addDay(),
    ]);
    Post::factory()->for($space->user)->for($account)->published()->create([
        'content' => 'Published in range',
        'scheduled_at' => now()->subDays(20),
        'published_at' => now()->addDays(2),
    ]);

    SocialMediaServer::actingAs($space->user)
        ->tool(ListPostsTool::class, [
            'space_id' => $space->id,
            'from' => now()->getTimestampMs(),
            'to' => now()->addDays(3)->getTimestampMs(),
        ])
        ->assertOk()
        ->assertSee('"content":"In range"')
        ->assertSee('"content":"Published in range"')
        ->assertDontSee('"content":"Old"');
});

it('paginates with per_page and exposes meta', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    Post::factory()->count(5)->for($space->user)->for($account)->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(ListPostsTool::class, ['space_id' => $space->id, 'per_page' => 2])
        ->assertOk()
        ->assertSee('"current_page":1')
        ->assertSee('"per_page":2')
        ->assertSee('"last_page":3')
        ->assertSee('"total":5');

    SocialMediaServer::actingAs($space->user)
        ->tool(ListPostsTool::class, ['space_id' => $space->id, 'per_page' => 2, 'page' => 3])
        ->assertOk()
        ->assertSee('"current_page":3');
});

it('caps per_page at 200', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(ListPostsTool::class, ['space_id' => $space->id, 'per_page' => 5000])
        ->assertOk()
        ->assertSee('"per_page":200');
});

it('errors when listing posts in another user space', function () {
    $space = Space::factory()->create();
    $otherUser = User::factory()->create();

    SocialMediaServer::actingAs($otherUser)
        ->tool(ListPostsTool::class, ['space_id' => $space->id])
        ->assertHasErrors(['You do not have access to this space.']);
});

it('errors when filtering by an account from another space', function () {
    $space = Space::factory()->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    $foreignAccount = Account::factory()->for($otherSpace)->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(ListPostsTool::class, [
            'space_id' => $space->id,
            'account_id' => $foreignAccount->id,
        ])
        ->assertHasErrors(['Account does not belong to this space.']);
});

it('rejects an unknown status enum name', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(ListPostsTool::class, ['space_id' => $space->id, 'status' => 'Bogus'])
        ->assertHasErrors(['Status must be one of']);
});

it('gets a single post with account, children, and media', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $parent = Post::factory()->for($space->user)->for($account)->create([
        'content' => 'Parent here',
    ]);
    Post::factory()->for($space->user)->for($account)->create([
        'content' => 'Reply here',
        'parent_id' => $parent->id,
        'cluster_id' => $parent->cluster_id,
    ]);

    SocialMediaServer::actingAs($space->user)
        ->tool(GetPostTool::class, ['space_id' => $space->id, 'post_id' => $parent->id])
        ->assertOk()
        ->assertSee('"content":"Parent here"')
        ->assertSee('"content":"Reply here"');
});

it('errors on get-post when caller cannot view the space', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();
    $otherUser = User::factory()->create();

    SocialMediaServer::actingAs($otherUser)
        ->tool(GetPostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
        ->assertHasErrors(['You do not have access to this space.']);
});

it('errors on get-post when post belongs to another space', function () {
    $space = Space::factory()->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    $foreignAccount = Account::factory()->for($otherSpace)->create();
    $foreignPost = Post::factory()->for($space->user)->for($foreignAccount)->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(GetPostTool::class, ['space_id' => $space->id, 'post_id' => $foreignPost->id])
        ->assertHasErrors(['Post does not belong to this space.']);
});

it('errors on get-post when post does not exist', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(GetPostTool::class, ['space_id' => $space->id, 'post_id' => 999999])
        ->assertHasErrors(['Post not found.']);
});
