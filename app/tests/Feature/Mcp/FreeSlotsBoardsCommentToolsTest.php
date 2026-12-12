<?php

use App\Enums\PostStatus;
use App\Enums\ScheduledCommentStatus;
use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Accounts\ListBoardsTool;
use App\Mcp\Tools\Comments\DeletePostCommentTool;
use App\Mcp\Tools\Comments\SetPostCommentTool;
use App\Mcp\Tools\Posts\GetPostTool;
use App\Mcp\Tools\Slots\ListFreeSlotsTool;
use App\Models\Account;
use App\Models\Post;
use App\Models\ScheduledComment;
use App\Models\Slot;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Cache::flush());

/**
 * @param  array<int, string>  $permissions
 */
function mcpGuest(Space $space, array $permissions): User
{
    $user = User::factory()->create();
    $space->members()->attach($user->id, ['permissions' => $permissions, 'joined_at' => now()]);

    return $user;
}

/**
 * A Threads post its space owner wrote.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{0: Space, 1: Post}
 */
function mcpThreadsPost(array $attributes = [], string $network = 'threads'): array
{
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->{$network}()->create();
    $post = Post::factory()->for($account)->for($space->user)->create($attributes);

    return [$space, $post];
}

function mcpComment(Post $post, array $attributes = []): ScheduledComment
{
    return ScheduledComment::factory()->create([
        'post_id' => $post->id,
        'account_id' => $post->account_id,
        'user_id' => $post->user_id,
        ...$attributes,
    ]);
}

describe('list-free-slots-tool', function () {
    it('lists the next free posting times and skips a taken one', function () {
        // A Monday, so the Tuesday and Wednesday slots are still ahead this week.
        Carbon::setTestNow('2031-06-02 08:00:00');

        $space = Space::factory()->create(['timezone' => 'UTC']);
        $account = Account::factory()->for($space)->threads()->create();
        Slot::factory()->for($space)->create(['day_of_week' => 2, 'time' => '09:00']);
        Slot::factory()->for($space)->create(['day_of_week' => 3, 'time' => '09:00']);
        Post::factory()->for($account)->for($space->user)->create(['scheduled_at' => '2031-06-03 09:00:00']);

        $free = Carbon::parse('2031-06-04 09:00:00', 'UTC');

        SocialMediaServer::actingAs($space->user)
            ->tool(ListFreeSlotsTool::class, ['space_id' => $space->id])
            ->assertOk()
            ->assertSee('"timestamp_ms":'.$free->getTimestampMs())
            ->assertDontSee('"timestamp_ms":'.Carbon::parse('2031-06-03 09:00:00', 'UTC')->getTimestampMs());
    });

    it('returns nothing for a space without posting times', function () {
        $space = Space::factory()->create();

        SocialMediaServer::actingAs($space->user)
            ->tool(ListFreeSlotsTool::class, ['space_id' => $space->id])
            ->assertOk()
            ->assertSee('{"data":[]}');
    });

    it('refuses someone outside the space', function () {
        $space = Space::factory()->create();

        SocialMediaServer::actingAs(User::factory()->create())
            ->tool(ListFreeSlotsTool::class, ['space_id' => $space->id])
            ->assertHasErrors(['You do not have access to this space.']);
    });
});

describe('list-boards-tool', function () {
    it('lists the boards of a pinterest account', function () {
        Http::fake([
            'api.pinterest.com/v5/boards' => Http::response([
                'items' => [
                    ['id' => 'board-1', 'name' => 'Recipes', 'description' => 'Favorite recipes', 'media' => []],
                    ['id' => 'board-2', 'name' => 'Travel', 'description' => null, 'media' => []],
                ],
            ]),
        ]);

        $space = Space::factory()->create();
        $account = Account::factory()->for($space)->pinterest()->create();

        SocialMediaServer::actingAs($space->user)
            ->tool(ListBoardsTool::class, ['space_id' => $space->id, 'account_id' => $account->id])
            ->assertOk()
            ->assertSee('"id":"board-1","name":"Recipes"')
            ->assertSee('"id":"board-2","name":"Travel"');
    });

    it('refuses an account on another network without asking pinterest', function () {
        Http::fake();

        $space = Space::factory()->create();
        $account = Account::factory()->for($space)->threads()->create();

        SocialMediaServer::actingAs($space->user)
            ->tool(ListBoardsTool::class, ['space_id' => $space->id, 'account_id' => $account->id])
            ->assertHasErrors(['Only Pinterest accounts have boards.']);

        Http::assertNothingSent();
    });

    it('refuses an account from another space', function () {
        Http::fake();

        $space = Space::factory()->create();
        $other = Space::factory()->for($space->user)->create();
        $account = Account::factory()->for($other)->pinterest()->create();

        SocialMediaServer::actingAs($space->user)
            ->tool(ListBoardsTool::class, ['space_id' => $space->id, 'account_id' => $account->id])
            ->assertHasErrors(['Account not found in this space.']);

        Http::assertNothingSent();
    });

    it('refuses a member who cannot edit posts', function () {
        Http::fake();

        $space = Space::factory()->create();
        $account = Account::factory()->for($space)->pinterest()->create();

        SocialMediaServer::actingAs(mcpGuest($space, ['create_posts']))
            ->tool(ListBoardsTool::class, ['space_id' => $space->id, 'account_id' => $account->id])
            ->assertHasErrors(['You cannot edit posts in this space.']);

        Http::assertNothingSent();
    });

    it('says so when pinterest fails', function () {
        Http::fake(['api.pinterest.com/*' => Http::response([], 401)]);

        $space = Space::factory()->create();
        $account = Account::factory()->for($space)->pinterest()->create();

        SocialMediaServer::actingAs($space->user)
            ->tool(ListBoardsTool::class, ['space_id' => $space->id, 'account_id' => $account->id])
            ->assertHasErrors(['Pinterest did not return the boards. Try again, or reconnect the account in Zilfu.']);
    });
});

describe('set-post-comment-tool', function () {
    it('adds a follow-up comment to a scheduled post', function () {
        [$space, $post] = mcpThreadsPost();

        SocialMediaServer::actingAs($space->user)
            ->tool(SetPostCommentTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'Book here: https://example.com',
                'delay_minutes' => 5,
            ])
            ->assertOk()
            ->assertSee('"delay_minutes":5');

        $comment = $post->scheduledComments()->sole();
        expect($comment->content)->toBe('Book here: https://example.com')
            ->and($comment->status)->toBe(ScheduledCommentStatus::Pending)
            ->and($comment->user_id)->toBe($space->user->id);
    });

    it('arms the comment at once on a post that is already published', function () {
        [$space, $post] = mcpThreadsPost([
            'status' => PostStatus::Published,
            'published_at' => now()->subMinutes(2),
            'metadata' => ['platform_id' => 'remote-1'],
        ]);

        SocialMediaServer::actingAs($space->user)
            ->tool(SetPostCommentTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'Thanks for reading',
                'delay_minutes' => 10,
            ])
            ->assertOk();

        $comment = $post->scheduledComments()->sole();
        expect($comment->status)->toBe(ScheduledCommentStatus::Scheduled)
            ->and($comment->reply_to_platform_id)->toBe('remote-1');
    });

    it('changes the comment a post already has instead of adding a second one', function () {
        [$space, $post] = mcpThreadsPost();
        $comment = mcpComment($post, ['content' => 'Before', 'delay_minutes' => 45]);

        SocialMediaServer::actingAs($space->user)
            ->tool(SetPostCommentTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'After',
            ])
            ->assertOk();

        expect($post->scheduledComments()->count())->toBe(1)
            ->and($comment->refresh()->content)->toBe('After')
            ->and($comment->delay_minutes)->toBe(45);
    });

    it('needs the content and the delay for a new comment', function () {
        [$space, $post] = mcpThreadsPost();

        SocialMediaServer::actingAs($space->user)
            ->tool(SetPostCommentTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'No delay',
            ])
            ->assertHasErrors();

        expect($post->scheduledComments()->count())->toBe(0);
    });

    it('refuses a delay outside one minute to seven days', function (int $delay) {
        [$space, $post] = mcpThreadsPost();

        SocialMediaServer::actingAs($space->user)
            ->tool(SetPostCommentTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'Hello',
                'delay_minutes' => $delay,
            ])
            ->assertHasErrors();

        expect($post->scheduledComments()->count())->toBe(0);
    })->with([0, 10081]);

    it('refuses a network without follow-up comments', function () {
        [$space, $post] = mcpThreadsPost(network: 'linkedin');

        SocialMediaServer::actingAs($space->user)
            ->tool(SetPostCommentTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'Hello',
                'delay_minutes' => 5,
            ])
            ->assertHasErrors(["Scheduled comments aren't supported on linkedin yet."]);
    });

    it('refuses a second comment once the first one went out', function () {
        [$space, $post] = mcpThreadsPost();
        mcpComment($post, ['status' => ScheduledCommentStatus::Published]);

        SocialMediaServer::actingAs($space->user)
            ->tool(SetPostCommentTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'Another',
                'delay_minutes' => 5,
            ])
            ->assertHasErrors(['This post already has a scheduled comment.']);
    });

    it('refuses a post someone else wrote', function () {
        [$space, $post] = mcpThreadsPost();

        SocialMediaServer::actingAs(mcpGuest($space, ['create_posts', 'edit_posts']))
            ->tool(SetPostCommentTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'Hello',
                'delay_minutes' => 5,
            ])
            ->assertHasErrors(['Only the person who wrote a post can add a comment to it.']);

        expect($post->scheduledComments()->count())->toBe(0);
    });

    it('refuses a member who cannot edit posts', function () {
        [$space, $post] = mcpThreadsPost();

        SocialMediaServer::actingAs(mcpGuest($space, ['create_posts']))
            ->tool(SetPostCommentTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'Hello',
                'delay_minutes' => 5,
            ])
            ->assertHasErrors(['You cannot edit posts in this space.']);
    });

    it('shows the comment when the post is read', function () {
        [$space, $post] = mcpThreadsPost();
        mcpComment($post, ['content' => 'Visible follow-up']);

        SocialMediaServer::actingAs($space->user)
            ->tool(GetPostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertOk()
            ->assertSee('Visible follow-up');
    });
});

describe('delete-post-comment-tool', function () {
    it('cancels the comment and leaves the post alone', function () {
        [$space, $post] = mcpThreadsPost();
        $comment = mcpComment($post);

        SocialMediaServer::actingAs($space->user)
            ->tool(DeletePostCommentTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertOk()
            ->assertSee('Comment cancelled.');

        expect($comment->refresh()->status)->toBe(ScheduledCommentStatus::Cancelled)
            ->and($post->refresh()->status)->toBe(PostStatus::Scheduled);
    });

    it('refuses a comment that already went out', function () {
        [$space, $post] = mcpThreadsPost();
        $comment = mcpComment($post, ['status' => ScheduledCommentStatus::Published]);

        SocialMediaServer::actingAs($space->user)
            ->tool(DeletePostCommentTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['This comment can no longer be cancelled.']);

        expect($comment->refresh()->status)->toBe(ScheduledCommentStatus::Published);
    });

    it('refuses a comment someone else wrote', function () {
        [$space, $post] = mcpThreadsPost();
        $comment = mcpComment($post);

        SocialMediaServer::actingAs(mcpGuest($space, ['create_posts', 'edit_posts']))
            ->tool(DeletePostCommentTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['Only the person who wrote a comment can cancel it.']);

        expect($comment->refresh()->status)->toBe(ScheduledCommentStatus::Pending);
    });

    it('says so when the post has no comment', function () {
        [$space, $post] = mcpThreadsPost();

        SocialMediaServer::actingAs($space->user)
            ->tool(DeletePostCommentTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['This post has no follow-up comment.']);
    });
});
