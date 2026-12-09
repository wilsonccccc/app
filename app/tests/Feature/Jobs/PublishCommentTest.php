<?php

use App\Enums\ScheduledCommentStatus;
use App\Jobs\PublishComment;
use App\Mail\Alerts\CommentPublishFailed;
use App\Models\Account;
use App\Models\Post;
use App\Models\ScheduledComment;
use App\Models\Space;
use App\Models\User;
use App\Services\Publishing\PublishManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->account = Account::factory()->threads()->create();
    $this->post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'metadata' => ['platform_id' => 'parent-pub-1'],
    ]);
});

it('publishes an armed comment as a threads reply', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'c-container']),
        'graph.threads.net/v1.0/c-container*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'comment-pub-1']),
        'graph.threads.net/v1.0/comment-pub-1*' => Http::response(['permalink' => 'https://threads.net/t/comment']),
    ]);

    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $this->post->id,
        'account_id' => $this->account->id,
        'reply_to_platform_id' => 'parent-pub-1',
    ]);

    (new PublishComment($comment))->handle(app(PublishManager::class));

    $comment->refresh();

    expect($comment->status)->toBe(ScheduledCommentStatus::Published)
        ->and($comment->published_at)->not->toBeNull()
        ->and($comment->metadata['platform_id'])->toBe('comment-pub-1')
        ->and($comment->metadata['permalink'])->toBe('https://threads.net/t/comment')
        ->and($comment->metadata['reply_kind'])->toBe('thread');

    Http::assertSent(fn ($request) => ($request->data()['reply_to_id'] ?? null) === 'parent-pub-1');
});

it('publishes an armed comment as an instagram comment', function () {
    Http::fake([
        'graph.instagram.com/v22.0/media-1/comments' => Http::response(['id' => 'ig-comment-1']),
    ]);

    $account = Account::factory()->instagram()->create();
    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'metadata' => ['platform_id' => 'media-1'],
    ]);

    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'reply_to_platform_id' => 'media-1',
    ]);

    (new PublishComment($comment))->handle(app(PublishManager::class));

    $comment->refresh();

    expect($comment->status)->toBe(ScheduledCommentStatus::Published)
        ->and($comment->metadata['platform_id'])->toBe('ig-comment-1')
        ->and($comment->metadata['permalink'])->toBeNull()
        ->and($comment->metadata['reply_kind'])->toBe('comment');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/media-1/comments')
        && ($request->data()['message'] ?? null) === $comment->content
    );
});

it('publishes an armed comment as a facebook comment', function () {
    Http::fake([
        'graph.facebook.com/v22.0/page-post-1/comments' => Http::response(['id' => 'fb-comment-1']),
        'graph.facebook.com/v22.0/fb-comment-1*' => Http::response(['permalink_url' => 'https://facebook.com/c/fb-comment-1']),
    ]);

    $account = Account::factory()->facebook()->create();
    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'metadata' => ['platform_id' => 'page-post-1'],
    ]);

    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'reply_to_platform_id' => 'page-post-1',
    ]);

    (new PublishComment($comment))->handle(app(PublishManager::class));

    $comment->refresh();

    expect($comment->status)->toBe(ScheduledCommentStatus::Published)
        ->and($comment->metadata['platform_id'])->toBe('fb-comment-1')
        ->and($comment->metadata['permalink'])->toBe('https://facebook.com/c/fb-comment-1')
        ->and($comment->metadata['reply_kind'])->toBe('comment');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/page-post-1/comments')
        && ($request->data()['message'] ?? null) === $comment->content
    );
});

it('errors a facebook comment when facebook is rolled back off the list', function () {
    config(['publishing.reply_enabled' => ['threads']]);
    Http::fake();

    $account = Account::factory()->facebook()->create();
    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'metadata' => ['platform_id' => 'page-post-1'],
    ]);

    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'reply_to_platform_id' => 'page-post-1',
    ]);

    (new PublishComment($comment))->handle(app(PublishManager::class));

    Http::assertNothingSent();
    expect($comment->fresh()->status)->toBe(ScheduledCommentStatus::Error);
});

it('publishes an armed comment as a linkedin comment for the app owner', function () {
    Http::fake([
        'api.linkedin.com/rest/socialActions/*/comments' => Http::response('', 201, [
            'x-restli-id' => 'urn:li:comment:(urn:li:activity:123,456)',
        ]),
    ]);

    $space = Space::factory()->for(User::factory()->appOwner())->create();
    $account = Account::factory()->for($space)->linkedin()->create();
    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'metadata' => ['platform_id' => 'urn:li:share:123'],
    ]);

    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'reply_to_platform_id' => 'urn:li:share:123',
    ]);

    (new PublishComment($comment))->handle(app(PublishManager::class));

    $comment->refresh();

    expect($comment->status)->toBe(ScheduledCommentStatus::Published)
        ->and($comment->metadata['platform_id'])->toBe('urn:li:comment:(urn:li:activity:123,456)')
        ->and($comment->metadata['permalink'])->toBeNull()
        ->and($comment->metadata['reply_kind'])->toBe('comment');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/rest/socialActions/')
        && ($request->data()['object'] ?? null) === 'urn:li:share:123'
        && ($request->data()['message']['text'] ?? null) === $comment->content
    );
});

it('errors a linkedin comment on a non-owner account instead of calling the api', function () {
    Http::fake();

    $account = Account::factory()->linkedin()->create();
    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'metadata' => ['platform_id' => 'urn:li:share:123'],
    ]);

    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'reply_to_platform_id' => 'urn:li:share:123',
    ]);

    (new PublishComment($comment))->handle(app(PublishManager::class));

    Http::assertNothingSent();
    expect($comment->fresh()->status)->toBe(ScheduledCommentStatus::Error);
});

it('errors an instagram comment when instagram is rolled back off the list', function () {
    config(['publishing.reply_enabled' => ['threads']]);
    Http::fake();

    $account = Account::factory()->instagram()->create();
    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'metadata' => ['platform_id' => 'media-1'],
    ]);

    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'reply_to_platform_id' => 'media-1',
    ]);

    (new PublishComment($comment))->handle(app(PublishManager::class));

    Http::assertNothingSent();
    expect($comment->fresh()->status)->toBe(ScheduledCommentStatus::Error);
});

it('does not re-publish a comment that already has a platform id', function () {
    Http::fake();

    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $this->post->id,
        'account_id' => $this->account->id,
        'reply_to_platform_id' => 'parent-pub-1',
        'status' => ScheduledCommentStatus::Processing,
        'metadata' => ['platform_id' => 'already-posted-1'],
    ]);

    (new PublishComment($comment))->handle(app(PublishManager::class));

    Http::assertNothingSent();
    expect($comment->fresh()->status)->toBe(ScheduledCommentStatus::Published)
        ->and($comment->fresh()->metadata['platform_id'])->toBe('already-posted-1');
});

it('errors when the parent post has not published', function () {
    $post = Post::factory()->create(['account_id' => $this->account->id]);

    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $post->id,
        'account_id' => $this->account->id,
    ]);

    (new PublishComment($comment))->handle(app(PublishManager::class));

    expect($comment->fresh()->status)->toBe(ScheduledCommentStatus::Error);
});

it('does not publish an already published comment twice', function () {
    Http::fake();

    $comment = ScheduledComment::factory()->published()->create([
        'post_id' => $this->post->id,
        'account_id' => $this->account->id,
    ]);

    (new PublishComment($comment))->handle(app(PublishManager::class));

    Http::assertNothingSent();
    expect($comment->fresh()->status)->toBe(ScheduledCommentStatus::Published);
});

it('marks the comment errored and emails the author on failure', function () {
    Mail::fake();

    $comment = ScheduledComment::factory()->scheduled()->create([
        'post_id' => $this->post->id,
        'account_id' => $this->account->id,
        'reply_to_platform_id' => 'parent-pub-1',
    ]);

    (new PublishComment($comment))->failed(new RuntimeException('boom'));

    expect($comment->fresh()->status)->toBe(ScheduledCommentStatus::Error);
    Mail::assertSent(CommentPublishFailed::class);
});
