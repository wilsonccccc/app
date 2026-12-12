<?php

use App\Enums\CommentReplyStatus;
use App\Enums\InboundWebhookEventKind;
use App\Enums\InboxCommentStatus;
use App\Jobs\SyncAccountComments;
use App\Models\Account;
use App\Models\CommentReply;
use App\Models\InboundWebhookEvent;
use App\Models\InboxComment;
use App\Models\Post;
use App\Services\Comments\CommentManager;
use App\Services\Comments\InboxCommentWriter;
use App\Services\OAuth\OAuthManager;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function runSync(Account $account): void
{
    (new SyncAccountComments($account))->handle(
        app(CommentManager::class),
        app(InboxCommentWriter::class),
        app(OAuthManager::class),
    );
}

it('upserts conversation replies from the poll', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [
                [
                    'id' => 'rc-1',
                    'username' => 'fan',
                    'text' => 'love it',
                    'timestamp' => '2026-06-27T09:00:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'is_reply_owned_by_me' => false,
                ],
                [
                    'id' => 'rc-2',
                    'username' => 'curious',
                    'text' => 'how much?',
                    'timestamp' => '2026-06-27T09:05:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'is_reply_owned_by_me' => false,
                ],
            ],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    Post::factory()->for($account)->published()->create([
        'metadata' => ['platform_id' => 'media-1'],
    ]);

    runSync($account);

    expect(InboxComment::count())->toBe(2)
        ->and(InboxComment::where('remote_comment_id', 'rc-1')->sole()->status)->toBe(InboxCommentStatus::Open)
        ->and(InboxComment::where('remote_comment_id', 'rc-2')->sole()->status)->toBe(InboxCommentStatus::Open);
});

it('collapses a multi-turn conversation into one thread rooted at the first comment', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [
                [
                    'id' => 'rc-1', 'username' => 'fan', 'text' => 'love it',
                    'timestamp' => '2026-06-27T09:00:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'media-1'], 'is_reply_owned_by_me' => false,
                ],
                [
                    'id' => 'ours-1', 'username' => 'me', 'text' => 'thank you!',
                    'timestamp' => '2026-06-27T09:05:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'rc-1'], 'is_reply_owned_by_me' => true,
                ],
                [
                    'id' => 'rc-2', 'username' => 'fan', 'text' => 'one more question',
                    'timestamp' => '2026-06-27T09:10:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'ours-1'], 'is_reply_owned_by_me' => false,
                ],
            ],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    Post::factory()->for($account)->published()->create(['metadata' => ['platform_id' => 'media-1']]);

    runSync($account);

    // Every turn — both sides — belongs to the one conversation rooted at rc-1.
    expect(InboxComment::where('thread_root_remote_id', 'rc-1')->count())->toBe(3);

    $root = InboxComment::where('remote_comment_id', 'rc-1')->sole();

    // The fan's follow-up (rc-2) is not a root, so it never becomes a second inbox
    // entry; it reopens the single conversation and bumps its activity time.
    expect($root->thread_root_remote_id)->toBe('rc-1')
        ->and($root->status)->toBe(InboxCommentStatus::Open)
        ->and($root->latest_activity_at->toIso8601String())->toBe('2026-06-27T09:10:00+00:00')
        ->and(InboxComment::where('remote_comment_id', 'rc-2')->sole()->thread_root_remote_id)->toBe('rc-1');
});

it('settles the conversation to replied when our reply is the latest turn', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [
                [
                    'id' => 'rc-1', 'username' => 'fan', 'text' => 'hi',
                    'timestamp' => '2026-06-27T09:00:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'media-1'], 'is_reply_owned_by_me' => false,
                ],
                [
                    'id' => 'ours-1', 'username' => 'me', 'text' => 'hello!',
                    'timestamp' => '2026-06-27T09:05:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'rc-1'], 'is_reply_owned_by_me' => true,
                ],
            ],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    Post::factory()->for($account)->published()->create(['metadata' => ['platform_id' => 'media-1']]);

    runSync($account);

    expect(InboxComment::where('remote_comment_id', 'rc-1')->sole()->status)
        ->toBe(InboxCommentStatus::Replied);
});

it('stays open when their latest reply follows an answer we already sent', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [
                [
                    'id' => 'rc-1', 'username' => 'fan', 'text' => 'hi',
                    'timestamp' => '2026-06-27T09:00:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'media-1'], 'is_reply_owned_by_me' => false,
                ],
                [
                    'id' => 'ours-1', 'username' => 'me', 'text' => 'hello!',
                    'timestamp' => '2026-06-27T09:05:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'rc-1'], 'is_reply_owned_by_me' => true,
                ],
                [
                    'id' => 'rc-2', 'username' => 'fan', 'text' => 'one more thing',
                    'timestamp' => '2026-06-27T09:10:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'ours-1'], 'is_reply_owned_by_me' => false,
                ],
            ],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->for($account)->published()->create(['metadata' => ['platform_id' => 'media-1']]);

    // Our answer also exists as an in-app reply whose server publish time is much
    // later than the fan's follow-up; it must not be counted once echoed back.
    $lead = InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-1',
        'post_id' => $post->id,
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);
    CommentReply::factory()->for($account)->create([
        'inbox_comment_id' => $lead->id,
        'status' => CommentReplyStatus::Published,
        'metadata' => ['platform_id' => 'ours-1'],
        'published_at' => '2026-06-27T23:00:00+0000',
    ]);

    runSync($account);

    expect(InboxComment::where('remote_comment_id', 'rc-1')->sole()->status)
        ->toBe(InboxCommentStatus::Open);
});

it('reopens an archived conversation when a new inbound reply arrives', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [
                [
                    'id' => 'rc-1', 'username' => 'fan', 'text' => 'hi',
                    'timestamp' => '2026-06-27T09:00:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'media-1'], 'is_reply_owned_by_me' => false,
                ],
                [
                    'id' => 'rc-2', 'username' => 'fan', 'text' => 'still there?',
                    'timestamp' => '2026-06-27T09:30:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'rc-1'], 'is_reply_owned_by_me' => false,
                ],
            ],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->for($account)->published()->create(['metadata' => ['platform_id' => 'media-1']]);

    InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-1',
        'post_id' => $post->id,
        'status' => InboxCommentStatus::Archived,
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);

    runSync($account);

    expect(InboxComment::where('remote_comment_id', 'rc-1')->sole()->status)
        ->toBe(InboxCommentStatus::Open);
});

it('keeps a conversation archived on a reconcile with no new activity', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [[
                'id' => 'rc-1', 'username' => 'fan', 'text' => 'hi',
                'timestamp' => '2026-06-27T09:00:00+0000',
                'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                'replied_to' => ['id' => 'media-1'], 'is_reply_owned_by_me' => false,
            ]],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->for($account)->published()->create(['metadata' => ['platform_id' => 'media-1']]);

    InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-1',
        'post_id' => $post->id,
        'status' => InboxCommentStatus::Archived,
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);

    runSync($account);

    expect(InboxComment::where('remote_comment_id', 'rc-1')->sole()->status)
        ->toBe(InboxCommentStatus::Archived);
});

it('surfaces an inbound reply even when the conversation opens with our own comment', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [
                // Our own first comment on the post (e.g. a scheduled first comment).
                [
                    'id' => 'ours-first', 'username' => 'me', 'text' => 'thanks for reading',
                    'timestamp' => '2026-06-27T08:00:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'media-1'], 'is_reply_owned_by_me' => true,
                ],
                // A fan replies to it — this is the first inbound message.
                [
                    'id' => 'fan-1', 'username' => 'fan', 'text' => 'great post!',
                    'timestamp' => '2026-06-27T08:30:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'ours-first'], 'is_reply_owned_by_me' => false,
                ],
            ],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    Post::factory()->for($account)->published()->create(['metadata' => ['platform_id' => 'media-1']]);

    runSync($account);

    $lead = InboxComment::where('remote_comment_id', 'fan-1')->sole();

    // The conversation is rooted at our comment, but the fan's reply leads it and
    // is Open (awaiting our response) rather than being hidden behind the owned root.
    expect($lead->thread_root_remote_id)->toBe('ours-first')
        ->and($lead->status)->toBe(InboxCommentStatus::Open)
        ->and($lead->latest_activity_at->toIso8601String())->toBe('2026-06-27T08:30:00+00:00');
});

it('tombstones comments that vanished from the conversation', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [[
                'id' => 'present-1',
                'username' => 'fan',
                'text' => 'still here',
                'timestamp' => '2026-06-27T09:00:00+0000',
                'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                'is_reply_owned_by_me' => false,
            ]],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->for($account)->published()->create(['metadata' => ['platform_id' => 'media-1']]);

    InboxComment::factory()->for($account)->create(['remote_comment_id' => 'present-1', 'post_id' => $post->id]);
    $gone = InboxComment::factory()->for($account)->create(['remote_comment_id' => 'gone-1', 'post_id' => $post->id]);

    runSync($account);

    expect($gone->fresh()->removed_at)->not->toBeNull()
        ->and($gone->fresh()->status)->toBe(InboxCommentStatus::Archived)
        ->and(InboxComment::where('remote_comment_id', 'present-1')->sole()->removed_at)->toBeNull();
});

it('does not tombstone a comment ingested after the reconciliation snapshot', function () {
    $account = Account::factory()->threads()->create();
    $firstPost = Post::factory()->for($account)->published()->create([
        'published_at' => now()->subHour(),
        'metadata' => ['platform_id' => 'media-1'],
    ]);
    Post::factory()->for($account)->published()->create([
        'published_at' => now()->subHours(2),
        'metadata' => ['platform_id' => 'media-2'],
    ]);
    InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'present-1',
        'post_id' => $firstPost->id,
    ]);
    $lateComment = null;

    Http::fake(function ($request) use ($account, $firstPost, &$lateComment) {
        if (str_contains($request->url(), 'media-1')) {
            return Http::response([
                'data' => [[
                    'id' => 'present-1',
                    'username' => 'fan',
                    'text' => 'already in the snapshot',
                    'timestamp' => '2026-06-27T09:00:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'is_reply_owned_by_me' => false,
                ]],
            ]);
        }

        $lateComment = InboxComment::factory()->for($account)->create([
            'remote_comment_id' => 'late-webhook-1',
            'post_id' => $firstPost->id,
        ]);

        return Http::response(['data' => []]);
    });

    runSync($account);

    expect($lateComment)->not->toBeNull()
        ->and($lateComment->fresh()->removed_at)->toBeNull()
        ->and($lateComment->fresh()->status)->toBe(InboxCommentStatus::Open);
});

it('restores a tombstoned comment that reappears in the conversation', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [[
                'id' => 'back-1',
                'username' => 'fan',
                'text' => 'i am back',
                'timestamp' => '2026-06-27T09:00:00+0000',
                'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                'is_reply_owned_by_me' => false,
            ]],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->for($account)->published()->create(['metadata' => ['platform_id' => 'media-1']]);

    $comment = InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'back-1',
        'post_id' => $post->id,
        'removed_at' => now(),
        'status' => InboxCommentStatus::Archived,
    ]);

    runSync($account);

    expect($comment->fresh()->removed_at)->toBeNull()
        ->and($comment->fresh()->status)->toBe(InboxCommentStatus::Open);
});

it('flags the account for reconnection and stops when the token is revoked', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'error' => [
                'message' => 'Invalid OAuth 2.0 Access Token',
                'type' => 'THApiException',
                'code' => 190,
            ],
        ], 400),
    ]);

    $account = Account::factory()->threads()->create();
    // Explicit publish times: the job polls newest-first and stops on the
    // first refusal, so which post is "the second one" must not be left to
    // the factory's random published_at.
    Post::factory()->for($account)->published()->create(['published_at' => now()->subHour(), 'metadata' => ['platform_id' => 'media-1']]);
    Post::factory()->for($account)->published()->create(['published_at' => now()->subDay(), 'metadata' => ['platform_id' => 'media-2']]);

    runSync($account);

    // Flagged for reconnection, and the second post is never polled — one dead
    // token must not fan out into a report (or request) per post every cycle.
    expect($account->fresh()->disconnected_at)->not->toBeNull();
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'media-2'));
});

it('keeps the account connected when an auth-shaped body arrives with a 5xx', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'error' => [
                'message' => 'Invalid OAuth 2.0 Access Token',
                'type' => 'THApiException',
                'code' => 190,
            ],
        ], 500),
        'graph.threads.net/v1.0/media-2/conversation*' => Http::response(['data' => []]),
    ]);

    $account = Account::factory()->threads()->create();
    Post::factory()->for($account)->published()->create(['published_at' => now()->subHour(), 'metadata' => ['platform_id' => 'media-1']]);
    Post::factory()->for($account)->published()->create(['published_at' => now()->subDay(), 'metadata' => ['platform_id' => 'media-2']]);

    runSync($account);

    // Reported and skipped, not fatal: the rest of the account still syncs.
    expect($account->fresh()->disconnected_at)->toBeNull();
    Http::assertSent(fn ($request) => str_contains($request->url(), 'media-2'));
});

it('flags the account for reconnection and stops on the threads authentication error', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'error' => [
                'message' => 'Authentication Error',
                'code' => 100,
                'type' => 'THApiException',
                'fbtrace_id' => 'A9Rt0z3DJ7Be_ERhGzR1gBT',
            ],
        ], 400),
    ]);

    $account = Account::factory()->threads()->create();
    // Explicit publish times: the job polls newest-first and stops on the
    // first refusal, so which post is "the second one" must not be left to
    // the factory's random published_at.
    Post::factory()->for($account)->published()->create(['published_at' => now()->subHour(), 'metadata' => ['platform_id' => 'media-1']]);
    Post::factory()->for($account)->published()->create(['published_at' => now()->subDay(), 'metadata' => ['platform_id' => 'media-2']]);

    runSync($account);

    expect($account->fresh()->disconnected_at)->not->toBeNull();
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'media-2'));
});

it('does nothing for an account with no recent published posts', function () {
    Http::fake();

    $account = Account::factory()->threads()->create();

    runSync($account);

    Http::assertNothingSent();
    expect(InboxComment::count())->toBe(0);
});

it('polls stale posts but skips quiet posts synced within the day', function () {
    Http::fake(['graph.threads.net/*' => Http::response(['data' => []])]);

    $account = Account::factory()->threads()->create();

    $stale = Post::factory()->for($account)->published()->create([
        'published_at' => now()->subDays(10),
        'comments_synced_at' => null,
        'metadata' => ['platform_id' => 'media-stale'],
    ]);

    Post::factory()->for($account)->published()->create([
        'published_at' => now()->subDays(10),
        'comments_synced_at' => now()->subHour(),
        'metadata' => ['platform_id' => 'media-synced'],
    ]);

    runSync($account);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'media-stale'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'media-synced'));

    expect($stale->fresh()->comments_synced_at)->not->toBeNull();
});

it('records a sync_caught event when the poll finds comments the webhook missed', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [[
                'id' => 'missed-1',
                'username' => 'fan',
                'text' => 'the webhook never delivered this',
                'timestamp' => now()->subHours(2)->format('Y-m-d\TH:i:sO'),
                'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                'is_reply_owned_by_me' => false,
            ]],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    Post::factory()->for($account)->published()->create([
        'published_at' => now()->subHour(),
        'comments_synced_at' => now()->subHours(2),
        'metadata' => ['platform_id' => 'media-1'],
    ]);

    runSync($account);

    $event = InboundWebhookEvent::sole();

    expect($event->platform)->toBe('threads')
        ->and($event->kind)->toBe(InboundWebhookEventKind::SyncCaught)
        ->and($event->events_count)->toBe(1)
        ->and($event->payload['remote_comment_ids'])->toBe(['missed-1'])
        ->and($event->payload['account_id'])->toBe($account->id);
});

it('does not record sync_caught on a first sync backfill', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [[
                'id' => 'old-1',
                'username' => 'fan',
                'text' => 'from before we synced',
                'timestamp' => now()->subHours(2)->format('Y-m-d\TH:i:sO'),
                'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                'is_reply_owned_by_me' => false,
            ]],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    Post::factory()->for($account)->published()->create([
        'comments_synced_at' => null,
        'metadata' => ['platform_id' => 'media-1'],
    ]);

    runSync($account);

    expect(InboxComment::count())->toBe(1)
        ->and(InboundWebhookEvent::count())->toBe(0);
});

it('does not record sync_caught for comments still within the webhook grace window', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [[
                'id' => 'fresh-1',
                'username' => 'fan',
                'text' => 'webhook may still be in flight',
                'timestamp' => now()->subMinutes(5)->format('Y-m-d\TH:i:sO'),
                'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                'is_reply_owned_by_me' => false,
            ]],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    Post::factory()->for($account)->published()->create([
        'published_at' => now()->subHour(),
        'comments_synced_at' => now()->subHours(2),
        'metadata' => ['platform_id' => 'media-1'],
    ]);

    runSync($account);

    expect(InboxComment::count())->toBe(1)
        ->and(InboundWebhookEvent::count())->toBe(0);
});

it('backfills the avatar of a webhook-created comment that had none', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [[
                'id' => 'rc-1',
                'username' => 'fan',
                'text' => 'love it',
                'timestamp' => '2026-06-27T09:00:00+0000',
                'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                'is_reply_owned_by_me' => false,
                'profile_picture_url' => 'https://cdn.example/avatar.jpg',
                'is_verified' => true,
            ]],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->for($account)->published()->create([
        'metadata' => ['platform_id' => 'media-1'],
    ]);

    // Simulate the webhook ingest path: row exists, no avatar yet.
    InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-1',
        'post_id' => $post->id,
        'author_avatar' => null,
        'metadata' => [],
    ]);

    runSync($account);

    $comment = InboxComment::where('remote_comment_id', 'rc-1')->sole();

    expect(InboxComment::count())->toBe(1)
        ->and($comment->author_avatar)->toBe('https://cdn.example/avatar.jpg')
        ->and($comment->metadata['is_verified'])->toBeTrue();
});

it('batches reconciliation reads and dirty comment updates', function () {
    $remoteIds = collect(range(1, 12))->map(fn (int $index): string => "rc-{$index}");
    $rows = $remoteIds->map(function (string $remoteId, int $index): array {
        $minute = str_pad((string) $index, 2, '0', STR_PAD_LEFT);

        return [
            'id' => $remoteId,
            'username' => "fan-{$index}",
            'text' => "comment {$index}",
            'timestamp' => "2026-06-27T09:{$minute}:00+0000",
            'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
            'is_reply_owned_by_me' => false,
            'profile_picture_url' => "https://cdn.example/avatar-{$index}.jpg",
            'is_verified' => true,
        ];
    })->all();

    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response(['data' => $rows]),
    ]);

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->for($account)->published()->create([
        'metadata' => ['platform_id' => 'media-1'],
    ]);

    foreach ($remoteIds as $index => $remoteId) {
        $minute = str_pad((string) $index, 2, '0', STR_PAD_LEFT);

        InboxComment::factory()->for($account)->create([
            'remote_comment_id' => $remoteId,
            'post_id' => $post->id,
            'remote_post_id' => 'media-1',
            'author_username' => "fan-{$index}",
            'author_avatar' => null,
            'content' => "comment {$index}",
            'remote_created_at' => "2026-06-27T09:{$minute}:00+0000",
            'metadata' => ['is_verified' => true],
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    runSync($account);

    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $singleCommentReads = $queries->filter(
        fn (string $query): bool => str_contains($query, '"remote_comment_id" = ?) limit 1'),
    );
    $singleDescendantReads = $queries->filter(
        fn (string $query): bool => str_contains($query, '"remote_parent_id" = ?')
            && str_contains($query, '"thread_root_remote_id" != ?'),
    );
    $individualAvatarUpdates = $queries->filter(
        fn (string $query): bool => str_starts_with($query, 'update "inbox_comments" set "author_avatar"'),
    );
    $batchedCommentWrites = $queries->filter(
        fn (string $query): bool => str_starts_with($query, 'insert into "inbox_comments"')
            && str_contains($query, 'on conflict'),
    );
    $batchedDescendantReads = $queries->filter(
        fn (string $query): bool => str_contains($query, '"remote_parent_id" in ('),
    );
    $batchedThreadReads = $queries->filter(
        fn (string $query): bool => str_contains($query, 'from "inbox_comments"')
            && str_contains($query, '"thread_root_remote_id" in ('),
    );
    $batchedReplyReads = $queries->filter(
        fn (string $query): bool => str_contains($query, 'from "comment_replies"')
            && str_contains($query, '"inbox_comment_id" in ('),
    );

    expect($singleCommentReads)->toBeEmpty()
        ->and($singleDescendantReads)->toBeEmpty()
        ->and($individualAvatarUpdates)->toBeEmpty()
        ->and($batchedCommentWrites)->toHaveCount(1)
        ->and($batchedDescendantReads)->toHaveCount(1)
        ->and($batchedThreadReads)->toHaveCount(1)
        ->and($batchedReplyReads)->toHaveCount(1)
        ->and(InboxComment::whereNotNull('author_avatar')->count())->toBe(12);
});

it('batches comment reconciliation across posts', function () {
    $account = Account::factory()->threads()->create();
    $responses = [];

    foreach (range(1, 6) as $index) {
        $remotePostId = "media-{$index}";
        $remoteCommentId = "comment-{$index}";
        $post = Post::factory()->for($account)->published()->create([
            'metadata' => ['platform_id' => $remotePostId],
        ]);
        InboxComment::factory()->for($account)->create([
            'remote_comment_id' => $remoteCommentId,
            'post_id' => $post->id,
            'remote_post_id' => $remotePostId,
            'author_username' => "fan-{$index}",
            'author_avatar' => null,
            'content' => "comment {$index}",
            'remote_created_at' => '2026-06-27T09:00:00+0000',
            'metadata' => ['is_verified' => true],
        ]);
        $responses["graph.threads.net/v1.0/{$remotePostId}/conversation*"] = Http::response([
            'data' => [[
                'id' => $remoteCommentId,
                'username' => "fan-{$index}",
                'text' => "comment {$index}",
                'timestamp' => '2026-06-27T09:00:00+0000',
                'root_post' => ['id' => $remotePostId, 'owner_id' => 'owner-1'],
                'is_reply_owned_by_me' => false,
                'profile_picture_url' => "https://cdn.example/avatar-{$index}.jpg",
                'is_verified' => true,
            ]],
        ]);
    }

    Http::fake($responses);
    DB::flushQueryLog();
    DB::enableQueryLog();

    runSync($account);

    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $commentPreloads = $queries->filter(
        fn (string $query): bool => str_contains($query, 'from "inbox_comments"')
            && str_contains($query, '"remote_comment_id" in ('),
    );
    $descendantReads = $queries->filter(
        fn (string $query): bool => str_contains($query, '"remote_parent_id" in ('),
    );
    $threadReads = $queries->filter(
        fn (string $query): bool => str_contains($query, 'from "inbox_comments"')
            && str_contains($query, '"thread_root_remote_id" in ('),
    );
    $batchedCommentWrites = $queries->filter(
        fn (string $query): bool => str_starts_with($query, 'insert into "inbox_comments"')
            && str_contains($query, 'on conflict'),
    );

    expect($commentPreloads)->toHaveCount(1)
        ->and($descendantReads)->toHaveCount(1)
        ->and($threadReads)->toHaveCount(1)
        ->and($batchedCommentWrites)->toHaveCount(1)
        ->and(InboxComment::whereNotNull('author_avatar')->count())->toBe(6);
});

it('bounds concurrent threads conversation requests after an authorization probe', function () {
    $account = Account::factory()->threads()->create();

    foreach (range(1, 6) as $index) {
        Post::factory()->for($account)->published()->create([
            'published_at' => now()->subMinutes($index),
            'metadata' => ['platform_id' => "media-{$index}"],
        ]);
    }

    $originalFactory = Http::getFacadeRoot();
    $factory = new class extends HttpFactory
    {
        public ?int $requestedConcurrency = null;

        /** @return array<array-key, mixed> */
        public function pool(callable $callback, ?int $concurrency = null): array
        {
            $this->requestedConcurrency = $concurrency;

            return $this->createPendingRequest()->pool($callback, $concurrency);
        }
    };

    Http::swap($factory);

    try {
        $factory->fake([
            'graph.threads.net/v1.0/*/conversation*' => HttpFactory::response(['data' => []]),
        ]);

        runSync($account);

        $factory->assertSentCount(6);
    } finally {
        Http::swap($originalFactory);
    }

    expect($factory->requestedConcurrency)->toBe(5)
        ->and(Post::whereNotNull('comments_synced_at')->count())->toBe(6);
});

it('updates successful post sync timestamps in one query', function () {
    Http::fake(['graph.threads.net/*' => Http::response(['data' => []])]);

    $account = Account::factory()->threads()->create();

    foreach (range(1, 8) as $index) {
        Post::factory()->for($account)->published()->create([
            'metadata' => ['platform_id' => "media-{$index}"],
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    runSync($account);

    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $syncTimestampUpdates = $queries->filter(
        fn (string $query): bool => str_starts_with($query, 'update "posts"')
            && str_contains($query, '"comments_synced_at"'),
    );

    expect($syncTimestampUpdates)->toHaveCount(1)
        ->and(Post::whereNotNull('comments_synced_at')->count())->toBe(8);
});

it('persists successful post timestamps before an account-wide failure stops the batch', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-success/conversation*' => Http::response(['data' => []]),
        'graph.threads.net/v1.0/media-revoked/conversation*' => Http::response([
            'error' => [
                'message' => 'Invalid OAuth 2.0 Access Token',
                'type' => 'THApiException',
                'code' => 190,
            ],
        ], 400),
    ]);

    $account = Account::factory()->threads()->create();
    $successful = Post::factory()->for($account)->published()->create([
        'published_at' => now()->subHour(),
        'metadata' => ['platform_id' => 'media-success'],
    ]);
    $failed = Post::factory()->for($account)->published()->create([
        'published_at' => now()->subHours(2),
        'metadata' => ['platform_id' => 'media-revoked'],
    ]);

    runSync($account);

    expect($successful->fresh()->comments_synced_at)->not->toBeNull()
        ->and($failed->fresh()->comments_synced_at)->toBeNull()
        ->and($account->fresh()->disconnected_at)->not->toBeNull();
});

it('repairs a pre-existing fragment after batched reconciliation ingests its parent', function () {
    Http::fake([
        'graph.threads.net/v1.0/media-1/conversation*' => Http::response([
            'data' => [
                [
                    'id' => 'rc-1', 'username' => 'fan', 'text' => 'hello',
                    'timestamp' => '2026-06-27T09:00:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'media-1'], 'is_reply_owned_by_me' => false,
                ],
                [
                    'id' => 'ours-1', 'username' => 'me', 'text' => 'hello back',
                    'timestamp' => '2026-06-27T09:05:00+0000',
                    'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1'],
                    'replied_to' => ['id' => 'rc-1'], 'is_reply_owned_by_me' => true,
                ],
            ],
        ]),
    ]);

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->for($account)->published()->create([
        'metadata' => ['platform_id' => 'media-1'],
    ]);
    InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-1',
        'remote_parent_id' => 'media-1',
        'remote_post_id' => 'media-1',
        'post_id' => $post->id,
        'remote_created_at' => '2026-06-27T09:00:00+0000',
    ]);
    $fragment = InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-2',
        'remote_parent_id' => 'ours-1',
        'thread_root_remote_id' => 'rc-2',
        'remote_post_id' => 'media-1',
        'post_id' => null,
        'remote_created_at' => '2026-06-27T09:10:00+0000',
    ]);
    $nestedFragment = InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-3',
        'remote_parent_id' => 'rc-2',
        'thread_root_remote_id' => 'rc-3',
        'remote_post_id' => 'media-1',
        'post_id' => null,
        'remote_created_at' => '2026-06-27T09:15:00+0000',
    ]);

    runSync($account);

    expect($fragment->fresh()->thread_root_remote_id)->toBe('rc-1')
        ->and($nestedFragment->fresh()->thread_root_remote_id)->toBe('rc-1')
        ->and(InboxComment::where('thread_root_remote_id', 'rc-1')->count())->toBe(4);
});

it('no-ops an already queued sync once its social is disabled', function () {
    disableSocial('threads');

    Http::fake();

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'media-1'],
        'comments_synced_at' => null,
    ]);

    runSync($account);

    Http::assertNothingSent();

    expect($post->fresh()->comments_synced_at)->toBeNull();
});
