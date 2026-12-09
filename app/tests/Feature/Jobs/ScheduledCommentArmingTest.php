<?php

use App\Enums\ScheduledCommentStatus;
use App\Jobs\PublishPost;
use App\Models\Account;
use App\Models\Post;
use App\Models\ScheduledComment;
use App\Services\Publishing\PublishManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->account = Account::factory()->threads()->create();
});

it('arms pending comments when the parent post publishes', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'c1']),
        'graph.threads.net/v1.0/c1*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'pub-1']),
        'graph.threads.net/v1.0/pub-1*' => Http::response(['permalink' => 'https://threads.net/t/1']),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $comment = ScheduledComment::factory()->create([
        'post_id' => $post->id,
        'account_id' => $this->account->id,
        'delay_minutes' => 30,
    ]);

    (new PublishPost($post))->handle(app(PublishManager::class));

    $comment->refresh();
    $publishedAt = $post->fresh()->published_at;

    expect($comment->status)->toBe(ScheduledCommentStatus::Scheduled)
        ->and($comment->reply_to_platform_id)->toBe('pub-1')
        ->and($comment->scheduled_at->toDateTimeString())
        ->toBe($publishedAt->copy()->addMinutes(30)->toDateTimeString());
});

it('skips pending comments when the parent post fails', function () {
    Mail::fake();

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $comment = ScheduledComment::factory()->create([
        'post_id' => $post->id,
        'account_id' => $this->account->id,
    ]);

    (new PublishPost($post))->failed(new RuntimeException('nope'));

    expect($comment->fresh()->status)->toBe(ScheduledCommentStatus::Skipped);
});
