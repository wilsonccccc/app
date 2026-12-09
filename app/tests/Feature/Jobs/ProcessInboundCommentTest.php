<?php

use App\Enums\WebhookEvent;
use App\Jobs\ProcessInboundComment;
use App\Models\Account;
use App\Models\InboxComment;
use App\Models\Post;
use App\Models\Space;
use App\Services\Comments\InboxCommentWriter;
use App\Services\WebhookDispatcher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

function inboundRow(array $overrides = []): array
{
    return array_merge([
        'remote_comment_id' => 'reply-1',
        'remote_parent_id' => 'media-1',
        'remote_post_id' => 'media-1',
        'target_id' => 'media-1',
        'remote_author_id' => null,
        'author_username' => 'commenter',
        'author_name' => null,
        'author_avatar' => null,
        'content' => 'Nice post!',
        'permalink' => 'https://threads.net/t/1',
        'is_owned_by_me' => false,
        'remote_created_at' => '2026-06-27T10:33:16+0000',
        'root_owner_id' => 'owner-1',
        'metadata' => [],
    ], $overrides);
}

function runInbound(array $row): void
{
    (new ProcessInboundComment($row))->handle(
        app(InboxCommentWriter::class),
        app(WebhookDispatcher::class),
    );
}

beforeEach(function () {
    // The job must make NO Threads API calls (enrichment was dropped).
    Http::fake();

    $this->space = Space::factory()->create();
    $this->account = Account::factory()->for($this->space)->threads()->create();
    $this->post = Post::factory()->for($this->account)->published()->create([
        'metadata' => ['platform_id' => 'media-1'],
    ]);
});

it('maps an inbound reply to the owning account and post via target_id without any API call', function () {
    runInbound(inboundRow());

    $comment = InboxComment::sole();

    expect($comment->account_id)->toBe($this->account->id)
        ->and($comment->post_id)->toBe($this->post->id)
        ->and($comment->author_username)->toBe('commenter')
        ->and($comment->author_avatar)->toBeNull()
        ->and($comment->is_owned_by_me)->toBeFalse();

    Http::assertNothingSent();
});

it('flags a comment authored by the connected account as owned by me', function () {
    $this->account->update(['handler' => 'commenter']);

    runInbound(inboundRow());

    expect(InboxComment::sole()->is_owned_by_me)->toBeTrue();
});

it('is idempotent under repeated delivery', function () {
    runInbound(inboundRow());
    runInbound(inboundRow());

    expect(InboxComment::count())->toBe(1);
});

it('dispatches CommentReceived exactly once for a new non-owned comment', function () {
    $dispatcher = Mockery::spy(WebhookDispatcher::class);
    app()->instance(WebhookDispatcher::class, $dispatcher);

    runInbound(inboundRow());
    runInbound(inboundRow());

    $dispatcher->shouldHaveReceived('dispatch')
        ->withArgs(fn ($event) => $event === WebhookEvent::CommentReceived)
        ->once();
});

it('marks the parent comment replied when we reply from outside the app', function () {
    $this->account->update(['handler' => 'me']);

    $parent = InboxComment::factory()->for($this->account)->create([
        'remote_comment_id' => 'parent-x',
        'post_id' => $this->post->id,
        'status' => App\Enums\InboxCommentStatus::Open,
        'remote_created_at' => '2026-06-27T10:00:00+0000',
    ]);

    // An owned reply (author handle matches the account) targeting that comment,
    // as it arrives via the webhook after replying in the Threads app.
    runInbound(inboundRow([
        'remote_comment_id' => 'my-reply-1',
        'author_username' => 'me',
        'remote_parent_id' => 'parent-x',
        'target_id' => 'unmapped-media',
        'remote_created_at' => '2026-06-27T10:33:16+0000',
    ]));

    expect($parent->fresh()->status)->toBe(App\Enums\InboxCommentStatus::Replied);
});

it('falls back to the parent comment when target_id is unknown', function () {
    InboxComment::factory()->for($this->account)->create([
        'remote_comment_id' => 'parent-1',
        'post_id' => $this->post->id,
    ]);

    runInbound(inboundRow([
        'remote_comment_id' => 'nested-1',
        'target_id' => 'unmapped-media',
        'remote_parent_id' => 'parent-1',
    ]));

    $nested = InboxComment::where('remote_comment_id', 'nested-1')->sole();

    expect($nested->account_id)->toBe($this->account->id)
        ->and($nested->post_id)->toBe($this->post->id);
});

it('queues an ancestry walk when the parent is unknown', function () {
    Queue::fake([App\Jobs\ResolveCommentAncestry::class]);

    runInbound(inboundRow([
        'remote_comment_id' => 'nested-1',
        'remote_parent_id' => 'never-seen-1',
    ]));

    Queue::assertPushed(App\Jobs\ResolveCommentAncestry::class);
});

it('does not queue an ancestry walk when the parent is resolvable', function () {
    Queue::fake([App\Jobs\ResolveCommentAncestry::class]);

    // Reply directly to the post…
    runInbound(inboundRow());

    // …and a nested reply whose parent is already ingested.
    runInbound(inboundRow([
        'remote_comment_id' => 'nested-1',
        'remote_parent_id' => 'reply-1',
    ]));

    Queue::assertNothingPushed();
});

it('scopes owner resolution to the row social', function () {
    // An instagram post sharing the exact platform id of the threads post: the
    // instagram row must land on the instagram account, not the threads one.
    $igAccount = Account::factory()->for($this->space)->instagram()->create(['sid' => 'ig-user-1']);
    $igPost = Post::factory()->for($igAccount)->published()->create([
        'metadata' => ['platform_id' => 'media-1'],
    ]);

    runInbound(inboundRow([
        'social' => 'instagram',
        'remote_comment_id' => 'ig-comment-1',
        'remote_parent_id' => null,
        'remote_author_id' => 'commenter-1',
        'root_owner_id' => 'ig-user-1',
        'permalink' => null,
    ]));

    $comment = InboxComment::where('remote_comment_id', 'ig-comment-1')->sole();

    expect($comment->account_id)->toBe($igAccount->id)
        ->and($comment->post_id)->toBe($igPost->id);
});

it('trusts the remote author id over the handle for ownership', function () {
    $igAccount = Account::factory()->for($this->space)->instagram()->create([
        'sid' => 'ig-user-1',
        'handler' => 'my-ig-handle',
    ]);
    Post::factory()->for($igAccount)->published()->create([
        'metadata' => ['platform_id' => 'ig-media-1'],
    ]);

    runInbound(inboundRow([
        'social' => 'instagram',
        'remote_comment_id' => 'ig-own-1',
        'remote_parent_id' => null,
        'remote_post_id' => 'ig-media-1',
        'target_id' => 'ig-media-1',
        'remote_author_id' => 'ig-user-1',
        'author_username' => 'renamed-elsewhere',
        'root_owner_id' => 'ig-user-1',
        'permalink' => null,
    ]));

    expect(InboxComment::where('remote_comment_id', 'ig-own-1')->sole()->is_owned_by_me)->toBeTrue();
});

it('folds the webhook echo of our own instagram reply into the existing owned row', function () {
    $igAccount = Account::factory()->for($this->space)->instagram()->create([
        'sid' => 'ig-user-1',
        'handler' => 'me',
    ]);
    $igPost = Post::factory()->for($igAccount)->published()->create([
        'metadata' => ['platform_id' => 'ig-media-1'],
    ]);

    // Their comment, then our in-app reply as PublishCommentReply echoes it.
    runInbound(inboundRow([
        'social' => 'instagram',
        'remote_comment_id' => 'ig-c-1',
        'remote_parent_id' => null,
        'remote_post_id' => 'ig-media-1',
        'target_id' => 'ig-media-1',
        'remote_author_id' => 'fan-1',
        'root_owner_id' => 'ig-user-1',
        'permalink' => null,
    ]));

    app(InboxCommentWriter::class)->store($igAccount, $igPost, [
        'remote_comment_id' => 'ig-reply-1',
        'remote_parent_id' => 'ig-c-1',
        'remote_post_id' => 'ig-media-1',
        'author_username' => 'me',
        'content' => 'Thanks!',
        'permalink' => null,
        'is_owned_by_me' => true,
        'remote_created_at' => '2026-06-27T11:00:00+0000',
    ]);

    // Instagram, unlike Threads, webhooks our own reply back at us — the upsert
    // key must fold it into the echoed row instead of duplicating the turn.
    runInbound(inboundRow([
        'social' => 'instagram',
        'remote_comment_id' => 'ig-reply-1',
        'remote_parent_id' => 'ig-c-1',
        'remote_post_id' => 'ig-media-1',
        'target_id' => 'ig-media-1',
        'remote_author_id' => 'ig-user-1',
        'author_username' => 'me',
        'root_owner_id' => 'ig-user-1',
        'permalink' => null,
        'content' => 'Thanks!',
        'remote_created_at' => '2026-06-27T11:00:05+0000',
    ]));

    expect(InboxComment::where('remote_comment_id', 'ig-reply-1')->count())->toBe(1)
        ->and(InboxComment::where('remote_comment_id', 'ig-reply-1')->sole()->is_owned_by_me)->toBeTrue();
});

it('retries an unmappable comment instead of dropping it', function () {
    // Throwing is what activates tries/backoff so a webhook that beats its own
    // post write gets reprocessed rather than silently lost.
    expect(fn () => runInbound(inboundRow([
        'remote_comment_id' => 'orphan-1',
        'target_id' => 'unmapped-media',
        'remote_parent_id' => null,
        'root_owner_id' => 'someone-else',
    ])))->toThrow(RuntimeException::class);

    expect(InboxComment::where('remote_comment_id', 'orphan-1')->exists())->toBeFalse();
});

it('releases orphan recipient notifications and finishes quietly on the last attempt', function (string $social, int $attempt, ?int $delay) {
    $queueJob = Mockery::mock(Illuminate\Contracts\Queue\Job::class);
    $queueJob->shouldReceive('attempts')->andReturn($attempt);
    if ($delay !== null) {
        $queueJob->shouldReceive('release')->once()->with($delay);
    } else {
        $queueJob->shouldNotReceive('release');
    }
    $queueJob->shouldNotReceive('fail');
    $dispatcher = Mockery::spy(WebhookDispatcher::class);
    $job = new ProcessInboundComment(inboundRow([
        'social' => $social,
        'target_id' => 'unknown',
        'remote_parent_id' => null,
        'root_owner_id' => 'removed-account',
    ]));
    $job->setJob($queueJob);

    $job->handle(app(InboxCommentWriter::class), $dispatcher);

    expect(InboxComment::count())->toBe(0);
    $dispatcher->shouldNotHaveReceived('dispatch');
    Http::assertNothingSent();
})->with(['facebook', 'instagram'])->with([
    'first attempt' => [1, 30],
    'second attempt' => [2, 120],
    'last attempt' => [3, null],
]);

it('ingests a recipient notification when the connection appears before retry', function (string $social) {
    $job = new ProcessInboundComment(inboundRow([
        'social' => $social,
        'target_id' => 'outside-zilfu',
        'remote_post_id' => 'outside-zilfu',
        'remote_parent_id' => null,
        'root_owner_id' => 'connecting-account',
    ]));
    $job->withFakeQueueInteractions();
    $job->handle(app(InboxCommentWriter::class), app(WebhookDispatcher::class));
    $job->assertReleased(30);

    $account = Account::factory()->for($this->space)->create([
        'social' => $social,
        'sid' => 'connecting-account',
    ]);
    $job->handle(app(InboxCommentWriter::class), app(WebhookDispatcher::class));

    expect(InboxComment::sole()->account_id)->toBe($account->id)
        ->and(InboxComment::sole()->post_id)->toBeNull();
})->with(['facebook', 'instagram']);

it('keeps malformed recipient notifications visible as failures', function (string $social) {
    expect(fn () => runInbound(inboundRow([
        'social' => $social,
        'target_id' => 'unknown',
        'remote_parent_id' => null,
        'root_owner_id' => null,
    ])))->toThrow(RuntimeException::class);
})->with(['facebook', 'instagram']);

it('treats a disconnected recipient as unconnected until it reconnects', function (string $social) {
    $account = Account::factory()->create([
        'social' => $social,
        'disconnected_at' => now(),
    ]);
    $job = new ProcessInboundComment(inboundRow([
        'social' => $social,
        'target_id' => 'unknown',
        'remote_parent_id' => null,
        'root_owner_id' => $account->sid,
    ]));
    $job->withFakeQueueInteractions();

    $job->handle(app(InboxCommentWriter::class), app(WebhookDispatcher::class));

    $job->assertReleased(30);
    expect(InboxComment::count())->toBe(0);

    $account->update(['disconnected_at' => null]);
    $job->handle(app(InboxCommentWriter::class), app(WebhookDispatcher::class));

    expect(InboxComment::sole()->account_id)->toBe($account->id)
        ->and(InboxComment::sole()->post_id)->toBeNull();
})->with(['facebook', 'instagram']);

it('keeps a disconnected recipient notification as a quiet failure for replay', function (string $social) {
    $account = Account::factory()->create([
        'social' => $social,
        'disconnected_at' => now(),
    ]);
    $job = new ProcessInboundComment(inboundRow([
        'social' => $social,
        'target_id' => 'unknown',
        'remote_parent_id' => null,
        'root_owner_id' => $account->sid,
    ]));
    $job->withFakeQueueInteractions();
    $job->job->attempts = 3;

    $job->handle(app(InboxCommentWriter::class), app(WebhookDispatcher::class));

    $job->assertFailed();
    $job->assertNotReleased();
    expect(InboxComment::count())->toBe(0);
})->with(['facebook', 'instagram']);

it('stores the new comment and preserves its outgoing webhook payload exactly once', function () {
    $dispatcher = Mockery::spy(WebhookDispatcher::class);
    app()->instance(WebhookDispatcher::class, $dispatcher);

    runInbound(inboundRow());
    runInbound(inboundRow());

    $comment = InboxComment::sole();

    expect($comment->author_username)->toBe('commenter')
        ->and($comment->content)->toBe('Nice post!');

    $dispatcher->shouldHaveReceived('dispatch')
        ->with(WebhookEvent::CommentReceived, Mockery::on(fn (Space $space) => $space->is($this->space)), [
            'inbox_comment_id' => $comment->id,
            'account_id' => $this->account->id,
            'post_id' => $this->post->id,
            'remote_comment_id' => 'reply-1',
            'author_username' => 'commenter',
            'content' => 'Nice post!',
            'permalink' => 'https://threads.net/t/1',
        ])
        ->once();
});

it('stores our own comment without sending an incoming-comment webhook', function () {
    $dispatcher = Mockery::spy(WebhookDispatcher::class);
    app()->instance(WebhookDispatcher::class, $dispatcher);

    runInbound(inboundRow(['author_username' => $this->account->handler]));

    expect(InboxComment::sole()->is_owned_by_me)->toBeTrue();
    $dispatcher->shouldNotHaveReceived('dispatch');
});
