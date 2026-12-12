<?php

use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Posts\DeletePostTool;
use App\Mcp\Tools\Posts\RetryPostTool;
use App\Mcp\Tools\Posts\UpdatePostTool;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Cache::flush();
    Queue::fake();
});

/**
 * A space, a Threads account in it, and a post its owner wrote.
 *
 * @param  array<string, mixed>  $attributes
 * @return array{0: Space, 1: Post}
 */
function mcpPost(array $attributes = [], string $social = 'threads'): array
{
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => $social]);
    $post = Post::factory()->for($account)->for($space->user)->create($attributes);

    return [$space, $post];
}

/**
 * @param  array<int, string>  $permissions
 */
function mcpTeammate(Space $space, array $permissions): User
{
    $user = User::factory()->create();
    $space->members()->attach($user->id, ['permissions' => $permissions, 'joined_at' => now()]);

    return $user;
}

describe('update-post-tool', function () {
    it('changes the content and leaves the schedule alone', function () {
        [$space, $post] = mcpPost(['content' => 'Before']);
        $scheduledAt = $post->scheduled_at;

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'After',
            ])
            ->assertOk()
            ->assertSee('"content":"After"');

        $post->refresh();
        expect($post->content)->toBe('After')
            ->and($post->status)->toBe(PostStatus::Scheduled)
            ->and($post->scheduled_at->getTimestamp())->toBe($scheduledAt->getTimestamp());
        Queue::assertNotPushed(PublishPost::class);
    });

    it('moves a scheduled post to a new time', function () {
        [$space, $post] = mcpPost();
        $at = now()->addDays(3)->startOfMinute();

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'at' => $at->getTimestampMs(),
            ])
            ->assertOk();

        expect($post->refresh()->scheduled_at->getTimestamp())->toBe($at->getTimestamp())
            ->and($post->status)->toBe(PostStatus::Scheduled);
    });

    it('schedules a draft', function () {
        [$space, $post] = mcpPost(['status' => PostStatus::Draft, 'scheduled_at' => null]);
        $at = now()->addDay()->startOfMinute();

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'is_draft' => false,
                'at' => $at->getTimestampMs(),
            ])
            ->assertOk();

        expect($post->refresh()->status)->toBe(PostStatus::Scheduled)
            ->and($post->scheduled_at->getTimestamp())->toBe($at->getTimestamp());
        Queue::assertNotPushed(PublishPost::class);
    });

    it('publishes a draft now when is_draft is false and there is no time', function () {
        [$space, $post] = mcpPost(['status' => PostStatus::Draft, 'scheduled_at' => null]);

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'is_draft' => false,
            ])
            ->assertOk();

        Queue::assertPushed(PublishPost::class, 1);
    });

    it('turns a scheduled post back into a draft', function () {
        [$space, $post] = mcpPost();

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'is_draft' => true,
            ])
            ->assertOk();

        expect($post->refresh()->status)->toBe(PostStatus::Draft)
            ->and($post->scheduled_at)->toBeNull();
    });

    it('replaces the thread replies', function () {
        [$space, $post] = mcpPost();
        Post::factory()->for($post->account)->for($space->user)->create([
            'parent_id' => $post->id,
            'cluster_id' => $post->cluster_id,
            'order' => 1,
            'content' => 'Old reply',
        ]);

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'children' => [['content' => 'First'], ['content' => 'Second']],
            ])
            ->assertOk();

        expect($post->children()->orderBy('order')->pluck('content')->all())->toBe(['First', 'Second']);
    });

    it('replaces the media', function () {
        Bus::fake();
        Storage::fake('s3');
        [$space, $post] = mcpPost();

        $path = "uploads/{$space->user->id}/abc.jpg";
        Storage::disk('s3')->put($path, fakeJpeg(1080, 1080));

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'media' => [['url' => Storage::disk('s3')->url($path), 'type' => 'image']],
            ])
            ->assertOk();

        expect($post->media()->count())->toBe(1);
    });

    it('replaces the settings and keeps what publishing wrote', function () {
        [$space, $post] = mcpPost([
            'status' => PostStatus::Error,
            'metadata' => ['topic_tag' => 'old', 'error' => 'Token expired'],
        ]);

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'metadata' => ['topic_tag' => 'new'],
            ])
            ->assertOk();

        expect($post->refresh()->metadata)->toBe(['error' => 'Token expired', 'topic_tag' => 'new']);
    });

    it('clears the settings when the bag is empty', function () {
        [$space, $post] = mcpPost(['metadata' => ['topic_tag' => 'old']]);

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'metadata' => [],
            ])
            ->assertOk();

        expect($post->refresh()->metadata)->toBeNull();
    });

    it('holds the content to the limit of the network', function () {
        [$space, $post] = mcpPost(social: 'x');

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => str_repeat('a', 281),
            ])
            ->assertHasErrors();

        expect($post->refresh()->content)->not->toBe(str_repeat('a', 281));
    });

    it('refuses a call with nothing to change', function () {
        [$space, $post] = mcpPost();

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['Send at least one field to change.']);
    });

    it('refuses a post that already went out', function (PostStatus $status) {
        [$space, $post] = mcpPost(['status' => $status, 'content' => 'Before']);

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'After',
            ])
            ->assertHasErrors(["This post is {$status->name} and can no longer be changed."]);

        expect($post->refresh()->content)->toBe('Before');
    })->with([PostStatus::Published, PostStatus::Processing, PostStatus::PendingApproval]);

    it('refuses a post someone else wrote', function () {
        [$space, $post] = mcpPost(['content' => 'Before']);
        $member = mcpTeammate($space, ['create_posts', 'edit_posts', 'publish_posts']);

        SocialMediaServer::actingAs($member)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'After',
            ])
            ->assertHasErrors(['Only the person who wrote a post can change it.']);

        expect($post->refresh()->content)->toBe('Before');
    });

    it('refuses a member who cannot edit posts', function () {
        $space = Space::factory()->create();
        $account = Account::factory()->for($space)->create(['social' => 'threads']);
        $member = mcpTeammate($space, ['create_posts']);
        $post = Post::factory()->for($account)->for($member)->create(['content' => 'Before']);

        SocialMediaServer::actingAs($member)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'After',
            ])
            ->assertHasErrors(['You cannot edit posts in this space.']);

        expect($post->refresh()->content)->toBe('Before');
    });

    it('lets a member who cannot publish edit a draft but not schedule it', function () {
        $space = Space::factory()->create();
        $account = Account::factory()->for($space)->create(['social' => 'threads']);
        $member = mcpTeammate($space, ['create_posts', 'edit_posts']);
        $post = Post::factory()->for($account)->for($member)->draft()->create();

        SocialMediaServer::actingAs($member)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'Edited',
            ])
            ->assertOk();

        SocialMediaServer::actingAs($member)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'is_draft' => false,
            ])
            ->assertHasErrors();

        expect($post->refresh()->content)->toBe('Edited')
            ->and($post->status)->toBe(PostStatus::Draft);
        Queue::assertNotPushed(PublishPost::class);
    });

    it('refuses a post from another space', function () {
        [$space] = mcpPost();
        $other = Space::factory()->for($space->user)->create();
        $post = Post::factory()
            ->for(Account::factory()->for($other)->create(['social' => 'threads']))
            ->for($space->user)
            ->create(['content' => 'Before']);

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, [
                'space_id' => $space->id,
                'post_id' => $post->id,
                'content' => 'After',
            ])
            ->assertHasErrors(['Post does not belong to this space.']);

        expect($post->refresh()->content)->toBe('Before');
    });

    it('shares the publish rate limit with the rest api', function () {
        [$space, $post] = mcpPost();

        for ($i = 0; $i < 30; $i++) {
            SocialMediaServer::actingAs($space->user)
                ->tool(UpdatePostTool::class, ['space_id' => $space->id, 'post_id' => $post->id, 'content' => "Edit {$i}"])
                ->assertOk();
        }

        SocialMediaServer::actingAs($space->user)
            ->tool(UpdatePostTool::class, ['space_id' => $space->id, 'post_id' => $post->id, 'content' => 'One too many'])
            ->assertHasErrors();

        expect($post->refresh()->content)->toBe('Edit 29');
    });
});

describe('delete-post-tool', function () {
    it('deletes a post and its thread replies', function () {
        [$space, $post] = mcpPost();
        $reply = Post::factory()->for($post->account)->for($space->user)->create([
            'parent_id' => $post->id,
            'cluster_id' => $post->cluster_id,
            'order' => 1,
        ]);

        SocialMediaServer::actingAs($space->user)
            ->tool(DeletePostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertOk()
            ->assertSee('Post deleted.');

        expect(Post::find($post->id))->toBeNull()
            ->and(Post::find($reply->id))->toBeNull();
    });

    it('refuses a member who cannot delete posts', function () {
        [$space, $post] = mcpPost();
        $member = mcpTeammate($space, ['create_posts', 'edit_posts', 'publish_posts']);

        SocialMediaServer::actingAs($member)
            ->tool(DeletePostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['You cannot delete this post.']);

        expect(Post::find($post->id))->not->toBeNull();
    });

    it('refuses someone outside the space', function () {
        [$space, $post] = mcpPost();

        SocialMediaServer::actingAs(User::factory()->create())
            ->tool(DeletePostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['You cannot delete this post.']);

        expect(Post::find($post->id))->not->toBeNull();
    });

    it('refuses a post from another space', function () {
        [$space] = mcpPost();
        $other = Space::factory()->for($space->user)->create();
        $post = Post::factory()
            ->for(Account::factory()->for($other)->create(['social' => 'threads']))
            ->for($space->user)
            ->create();

        SocialMediaServer::actingAs($space->user)
            ->tool(DeletePostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['Post does not belong to this space.']);

        expect(Post::find($post->id))->not->toBeNull();
    });

    it('reports a post that does not exist', function () {
        [$space] = mcpPost();

        SocialMediaServer::actingAs($space->user)
            ->tool(DeletePostTool::class, ['space_id' => $space->id, 'post_id' => 999999])
            ->assertHasErrors(['Post not found.']);
    });
});

describe('retry-post-tool', function () {
    it('sends a failed post out again and clears the error', function () {
        [$space, $post] = mcpPost([
            'status' => PostStatus::Error,
            'metadata' => ['error' => 'Token expired', 'failed_at' => now()->toIso8601String(), 'topic_tag' => 'news'],
        ]);

        SocialMediaServer::actingAs($space->user)
            ->tool(RetryPostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertOk();

        expect($post->refresh()->status)->toBe(PostStatus::Scheduled)
            ->and($post->metadata)->toBe(['topic_tag' => 'news']);
        Queue::assertPushed(PublishPost::class, 1);
    });

    it('refuses a post that did not fail', function () {
        [$space, $post] = mcpPost();

        SocialMediaServer::actingAs($space->user)
            ->tool(RetryPostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['Only failed posts can be retried. This post is Scheduled.']);

        Queue::assertNotPushed(PublishPost::class);
    });

    it('refuses a disconnected account', function () {
        [$space, $post] = mcpPost(['status' => PostStatus::Error]);
        $post->account->update(['disconnected_at' => now()]);

        SocialMediaServer::actingAs($space->user)
            ->tool(RetryPostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['Account is disconnected. Reconnect before retrying.']);

        expect($post->refresh()->status)->toBe(PostStatus::Error);
        Queue::assertNotPushed(PublishPost::class);
    });

    it('refuses a member who cannot publish', function () {
        $space = Space::factory()->create();
        $account = Account::factory()->for($space)->create(['social' => 'threads']);
        $member = mcpTeammate($space, ['create_posts', 'edit_posts']);
        $post = Post::factory()->for($account)->for($member)->create(['status' => PostStatus::Error]);

        SocialMediaServer::actingAs($member)
            ->tool(RetryPostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['You cannot publish posts in this space.']);

        Queue::assertNotPushed(PublishPost::class);
    });

    it('refuses a post someone else wrote', function () {
        [$space, $post] = mcpPost(['status' => PostStatus::Error]);
        $member = mcpTeammate($space, ['create_posts', 'edit_posts', 'publish_posts']);

        SocialMediaServer::actingAs($member)
            ->tool(RetryPostTool::class, ['space_id' => $space->id, 'post_id' => $post->id])
            ->assertHasErrors(['Only the person who wrote a post can retry it.']);

        Queue::assertNotPushed(PublishPost::class);
    });
});
