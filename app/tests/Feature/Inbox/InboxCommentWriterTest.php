<?php

use App\Enums\CommentReplyStatus;
use App\Models\Account;
use App\Models\CommentReply;
use App\Models\InboxComment;
use App\Models\Post;
use App\Services\Comments\InboxCommentWriter;

function ingest(Account $account, array $row): void
{
    app(InboxCommentWriter::class)->store($account, null, $row);
}

it('pulls a self-rooted reply into its thread once the parent arrives', function () {
    $account = Account::factory()->threads()->create();

    // A fan answers a reply we only have as a pending in-app reply, so its parent
    // (ours-1) is not an inbox comment yet and it self-roots.
    ingest($account, [
        'remote_comment_id' => 'rc-2',
        'remote_parent_id' => 'ours-1',
        'remote_post_id' => 'media-1',
        'is_owned_by_me' => false,
        'remote_created_at' => '2026-06-27T09:10:00+0000',
    ]);

    expect(InboxComment::where('remote_comment_id', 'rc-2')->sole()->thread_root_remote_id)->toBe('rc-2');

    // The original comment and our (now ingested) reply arrive.
    ingest($account, [
        'remote_comment_id' => 'rc-1',
        'remote_parent_id' => 'media-1',
        'remote_post_id' => 'media-1',
        'is_owned_by_me' => false,
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);
    ingest($account, [
        'remote_comment_id' => 'ours-1',
        'remote_parent_id' => 'rc-1',
        'remote_post_id' => 'media-1',
        'is_owned_by_me' => true,
        'remote_created_at' => '2026-06-27T09:05:00+0000',
    ]);

    // rc-2 is regrouped under rc-1, so the conversation is whole again.
    expect(InboxComment::where('remote_comment_id', 'rc-2')->sole()->thread_root_remote_id)->toBe('rc-1')
        ->and(InboxComment::where('remote_comment_id', 'ours-1')->sole()->thread_root_remote_id)->toBe('rc-1')
        ->and(InboxComment::where('thread_root_remote_id', 'rc-1')->count())->toBe(3);
});

it('anchors a reply to an in-app reply into the original conversation', function () {
    $account = Account::factory()->threads()->create();

    // The fan's opening comment on our post.
    ingest($account, [
        'remote_comment_id' => 'rc-1',
        'remote_parent_id' => 'media-1',
        'remote_post_id' => 'media-1',
        'is_owned_by_me' => false,
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);

    // Answered from the app: only a comment_replies row exists — Threads sends
    // no webhook for our own replies, so there is no owned inbox comment.
    CommentReply::factory()->create([
        'account_id' => $account->id,
        'inbox_comment_id' => InboxComment::where('remote_comment_id', 'rc-1')->sole()->id,
        'reply_to_remote_id' => 'rc-1',
        'status' => CommentReplyStatus::Published,
        'metadata' => ['platform_id' => 'ours-1'],
    ]);

    // The fan answers our reply; its parent resolves through comment_replies.
    ingest($account, [
        'remote_comment_id' => 'rc-2',
        'remote_parent_id' => 'ours-1',
        'remote_post_id' => 'media-1',
        'is_owned_by_me' => false,
        'remote_created_at' => '2026-06-27T09:10:00+0000',
    ]);

    expect(InboxComment::where('remote_comment_id', 'rc-2')->sole()->thread_root_remote_id)->toBe('rc-1');
});

it('anchors a batched reply to an in-app reply into the original conversation', function () {
    $account = Account::factory()->threads()->create();
    $post = Post::factory()->for($account)->published()->create([
        'metadata' => ['platform_id' => 'media-1'],
    ]);
    $lead = InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-1',
        'post_id' => $post->id,
        'remote_parent_id' => 'media-1',
        'remote_post_id' => 'media-1',
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);
    CommentReply::factory()->create([
        'account_id' => $account->id,
        'inbox_comment_id' => $lead->id,
        'reply_to_remote_id' => 'rc-1',
        'status' => CommentReplyStatus::Published,
        'metadata' => ['platform_id' => 'ours-1'],
    ]);

    app(InboxCommentWriter::class)->storeMany($account, $post, [[
        'remote_comment_id' => 'rc-2',
        'remote_parent_id' => 'ours-1',
        'remote_post_id' => 'media-1',
        'is_owned_by_me' => false,
        'remote_created_at' => '2026-06-27T09:10:00+0000',
    ]]);

    expect(InboxComment::where('remote_comment_id', 'rc-2')->sole()->thread_root_remote_id)->toBe('rc-1');
});

it('repairs batched rows whose missing timestamp puts a child before its parent', function () {
    $account = Account::factory()->threads()->create();
    $post = Post::factory()->for($account)->published()->create([
        'metadata' => ['platform_id' => 'media-1'],
    ]);

    app(InboxCommentWriter::class)->storeMany($account, $post, [
        [
            'remote_comment_id' => 'rc-2',
            'remote_parent_id' => 'rc-1',
            'remote_post_id' => 'media-1',
            'is_owned_by_me' => false,
            'remote_created_at' => null,
        ],
        [
            'remote_comment_id' => 'rc-1',
            'remote_parent_id' => 'media-1',
            'remote_post_id' => 'media-1',
            'is_owned_by_me' => false,
            'remote_created_at' => '2026-06-27T09:00:00+0000',
        ],
    ]);

    expect(InboxComment::where('remote_comment_id', 'rc-2')->sole()->thread_root_remote_id)->toBe('rc-1')
        ->and(InboxComment::where('thread_root_remote_id', 'rc-1')->count())->toBe(2);
});
