<?php

use App\Enums\InboxCommentStatus;
use App\Models\Account;
use App\Models\InboxComment;

function runResettleMigration(): void
{
    (require base_path('database/migrations/2026_06_28_175539_resettle_inbox_conversation_threads.php'))->up();
}

it('regroups fragmented threads and re-derives their status', function () {
    $account = Account::factory()->threads()->create();

    // Simulate post-first-migration state: a conversation split across roots and
    // stuck on a stale Replied even though the fan's follow-up is the last word.
    InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-1',
        'remote_parent_id' => 'media-1',
        'remote_post_id' => 'media-1',
        'thread_root_remote_id' => 'rc-1',
        'status' => InboxCommentStatus::Replied,
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);
    InboxComment::factory()->for($account)->ownedByMe()->create([
        'remote_comment_id' => 'ours-1',
        'remote_parent_id' => 'rc-1',
        'remote_post_id' => 'media-1',
        'thread_root_remote_id' => 'ours-1',
        'remote_created_at' => '2026-06-27T09:05:00+0000',
    ]);
    InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-2',
        'remote_parent_id' => 'ours-1',
        'remote_post_id' => 'media-1',
        'thread_root_remote_id' => 'rc-2',
        'status' => InboxCommentStatus::Open,
        'remote_created_at' => '2026-06-27T09:10:00+0000',
    ]);

    runResettleMigration();

    expect(InboxComment::where('remote_comment_id', 'ours-1')->sole()->thread_root_remote_id)->toBe('rc-1')
        ->and(InboxComment::where('remote_comment_id', 'rc-2')->sole()->thread_root_remote_id)->toBe('rc-1')
        ->and(InboxComment::where('thread_root_remote_id', 'rc-1')->count())->toBe(3)
        // rc-1 leads and is Open again because the fan's reply is the latest turn.
        ->and(InboxComment::where('remote_comment_id', 'rc-1')->sole()->status)->toBe(InboxCommentStatus::Open);
});

it('leaves an archived conversation archived while still regrouping it', function () {
    $account = Account::factory()->threads()->create();

    InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'arc-1',
        'remote_parent_id' => 'media-1',
        'remote_post_id' => 'media-1',
        'thread_root_remote_id' => 'arc-1',
        'status' => InboxCommentStatus::Archived,
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);
    InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'arc-2',
        'remote_parent_id' => 'arc-1',
        'remote_post_id' => 'media-1',
        'thread_root_remote_id' => 'arc-2',
        'remote_created_at' => '2026-06-27T09:10:00+0000',
    ]);

    runResettleMigration();

    $lead = InboxComment::where('remote_comment_id', 'arc-1')->sole();

    expect($lead->status)->toBe(InboxCommentStatus::Archived)
        ->and(InboxComment::where('remote_comment_id', 'arc-2')->sole()->thread_root_remote_id)->toBe('arc-1');
});
