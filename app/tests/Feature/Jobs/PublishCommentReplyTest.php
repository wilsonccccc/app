<?php

use App\Enums\CommentReplyStatus;
use App\Enums\InboxCommentStatus;
use App\Jobs\PublishCommentReply;
use App\Mail\Alerts\CommentReplyPublishFailed;
use App\Models\Account;
use App\Models\CommentReply;
use App\Models\InboxComment;
use App\Services\Publishing\PublishManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->account = Account::factory()->threads()->create();
    $this->inbox = InboxComment::factory()->for($this->account)->create([
        'remote_comment_id' => 'parent-comment-1',
        'status' => InboxCommentStatus::Open,
    ]);
});

function draftReply(Account $account, InboxComment $inbox, array $overrides = []): CommentReply
{
    return CommentReply::factory()->create(array_merge([
        'inbox_comment_id' => $inbox->id,
        'account_id' => $account->id,
        'reply_to_remote_id' => $inbox->remote_comment_id,
        'status' => CommentReplyStatus::Draft,
    ], $overrides));
}

it('publishes a reply as a threads reply and marks the comment replied', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'r-container']),
        'graph.threads.net/v1.0/r-container*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'reply-pub-1']),
        'graph.threads.net/v1.0/reply-pub-1*' => Http::response(['permalink' => 'https://threads.net/t/r']),
    ]);

    $reply = draftReply($this->account, $this->inbox);

    (new PublishCommentReply($reply))->handle(app(PublishManager::class));

    expect($reply->fresh()->status)->toBe(CommentReplyStatus::Published)
        ->and($reply->fresh()->metadata['platform_id'])->toBe('reply-pub-1')
        ->and($this->inbox->fresh()->status)->toBe(InboxCommentStatus::Replied);

    Http::assertSent(fn ($request) => ($request->data()['reply_to_id'] ?? null) === 'parent-comment-1');
});

it('echoes the published reply into the inbox as an owned comment', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'r-container']),
        'graph.threads.net/v1.0/r-container*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'reply-pub-1']),
        'graph.threads.net/v1.0/reply-pub-1*' => Http::response(['permalink' => 'https://threads.net/t/r']),
    ]);

    $reply = draftReply($this->account, $this->inbox);

    (new PublishCommentReply($reply))->handle(app(PublishManager::class));

    $echo = InboxComment::where('remote_comment_id', 'reply-pub-1')->sole();

    expect($echo->is_owned_by_me)->toBeTrue()
        ->and($echo->remote_parent_id)->toBe('parent-comment-1')
        ->and($echo->thread_root_remote_id)->toBe($this->inbox->thread_root_remote_id)
        ->and($echo->author_username)->toBe($this->account->handler)
        ->and($echo->permalink)->toBe('https://threads.net/t/r');
});

it('does not re-publish a reply that already has a platform id', function () {
    Http::fake();

    $reply = draftReply($this->account, $this->inbox, [
        'status' => CommentReplyStatus::Processing,
        'metadata' => ['platform_id' => 'already-1'],
    ]);

    (new PublishCommentReply($reply))->handle(app(PublishManager::class));

    Http::assertNothingSent();
    expect($reply->fresh()->status)->toBe(CommentReplyStatus::Published);
});

it('errors without publishing when the target comment was removed', function () {
    Http::fake();

    $this->inbox->update(['removed_at' => now()]);
    $reply = draftReply($this->account, $this->inbox);

    (new PublishCommentReply($reply))->handle(app(PublishManager::class));

    Http::assertNothingSent();
    expect($reply->fresh()->status)->toBe(CommentReplyStatus::Error);
});

it('marks the reply errored and emails the author on failure', function () {
    Mail::fake();

    $reply = draftReply($this->account, $this->inbox);

    (new PublishCommentReply($reply))->failed(new RuntimeException('boom'));

    expect($reply->fresh()->status)->toBe(CommentReplyStatus::Error);
    Mail::assertSent(CommentReplyPublishFailed::class);
});

it('marks errored but suppresses the email when notifications are off', function () {
    Mail::fake();

    $reply = draftReply($this->account, $this->inbox);

    (new PublishCommentReply($reply, notifyOnFailure: false))->failed(new RuntimeException('boom'));

    expect($reply->fresh()->status)->toBe(CommentReplyStatus::Error);
    Mail::assertNotSent(CommentReplyPublishFailed::class);
});

it('persists the published state for a subsequent inbox refresh', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'r-container']),
        'graph.threads.net/v1.0/r-container*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'reply-pub-1']),
        'graph.threads.net/v1.0/reply-pub-1*' => Http::response(['permalink' => 'https://threads.net/t/r']),
    ]);

    $reply = draftReply($this->account, $this->inbox);

    (new PublishCommentReply($reply))->handle(app(PublishManager::class));

    expect($reply->fresh()->status)->toBe(CommentReplyStatus::Published)
        ->and($reply->fresh()->published_at)->not->toBeNull()
        ->and($reply->fresh()->metadata['permalink'])->toBe('https://threads.net/t/r');
});

it('persists the error details when the target comment was removed', function () {
    Http::fake();

    $this->inbox->update(['removed_at' => now()]);
    $reply = draftReply($this->account, $this->inbox);

    (new PublishCommentReply($reply))->handle(app(PublishManager::class));

    expect($reply->fresh()->status)->toBe(CommentReplyStatus::Error)
        ->and($reply->fresh()->metadata['error'])->toBe('The comment was removed before the reply could publish.')
        ->and($reply->fresh()->metadata['failed_at'])->not->toBeNull();

    Http::assertNothingSent();
});

it('persists the failure details from the failed hook', function () {
    Mail::fake();

    $reply = draftReply($this->account, $this->inbox);

    (new PublishCommentReply($reply))->failed(new RuntimeException('boom'));

    expect($reply->fresh()->status)->toBe(CommentReplyStatus::Error)
        ->and($reply->fresh()->metadata['error'])->toBe('boom')
        ->and($reply->fresh()->metadata['failed_at'])->not->toBeNull();
});

it('persists the published state on an idempotent re-publish', function () {
    Http::fake();

    $reply = draftReply($this->account, $this->inbox, [
        'status' => CommentReplyStatus::Processing,
        'metadata' => ['platform_id' => 'already-1'],
    ]);

    (new PublishCommentReply($reply))->handle(app(PublishManager::class));

    expect($reply->fresh()->status)->toBe(CommentReplyStatus::Published)
        ->and($reply->fresh()->published_at)->not->toBeNull()
        ->and($this->inbox->fresh()->status)->toBe(InboxCommentStatus::Replied)
        ->and(InboxComment::where('remote_comment_id', 'already-1')->count())->toBe(1);

    Http::assertNothingSent();
});
