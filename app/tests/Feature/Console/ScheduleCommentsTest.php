<?php

use App\Enums\ScheduledCommentStatus;
use App\Jobs\PublishComment;
use App\Models\Account;
use App\Models\Post;
use App\Models\ScheduledComment;
use Illuminate\Support\Facades\Queue;

it('arms a pending comment whose parent post already published, then dispatches it', function () {
    Queue::fake();

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'metadata' => ['platform_id' => 'parent-pub-9'],
        'published_at' => now()->subHour(),
    ]);

    $comment = ScheduledComment::factory()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'delay_minutes' => 30,
    ]);

    $this->artisan('comments:schedule')->assertSuccessful();

    $comment->refresh();

    expect($comment->status)->toBe(ScheduledCommentStatus::Scheduled)
        ->and($comment->reply_to_platform_id)->toBe('parent-pub-9')
        ->and($comment->scheduled_at->toDateTimeString())
        ->toBe($post->fresh()->published_at->copy()->addMinutes(30)->toDateTimeString());

    Queue::assertPushed(PublishComment::class, 1);
    Queue::assertPushedOn('publishing', PublishComment::class);
});

it('does not arm a pending comment whose post has not published', function () {
    Queue::fake();

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->create(['account_id' => $account->id]); // scheduled, not published

    $comment = ScheduledComment::factory()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
    ]);

    $this->artisan('comments:schedule')->assertSuccessful();

    expect($comment->fresh()->status)->toBe(ScheduledCommentStatus::Pending);
    Queue::assertNotPushed(PublishComment::class);
});

it('dispatches a publish job for each due armed comment', function () {
    Queue::fake();

    ScheduledComment::factory()->scheduled()->create([
        'scheduled_at' => now()->subMinute(),
        'reply_to_platform_id' => 'p1',
    ]);
    ScheduledComment::factory()->scheduled()->create([
        'scheduled_at' => now()->subHour(),
        'reply_to_platform_id' => 'p2',
    ]);

    $this->artisan('comments:schedule')
        ->expectsOutputToContain('Dispatched 2 comment(s)')
        ->assertSuccessful();

    Queue::assertPushed(PublishComment::class, 2);
    Queue::assertPushedOn('publishing', PublishComment::class);
    Queue::assertNotPushed(PublishComment::class, fn (PublishComment $job): bool => $job->queue !== 'publishing');
});

it('skips pending comments that are not yet armed', function () {
    Queue::fake();

    ScheduledComment::factory()->create(); // pending, no scheduled_at, no remote id

    $this->artisan('comments:schedule')
        ->expectsOutputToContain('Dispatched 0 comment(s)')
        ->assertSuccessful();

    Queue::assertNotPushed(PublishComment::class);
});

it('skips armed comments that are not yet due', function () {
    Queue::fake();

    ScheduledComment::factory()->scheduled()->create([
        'scheduled_at' => now()->addHour(),
        'reply_to_platform_id' => 'p1',
    ]);

    $this->artisan('comments:schedule')
        ->expectsOutputToContain('Dispatched 0 comment(s)')
        ->assertSuccessful();

    Queue::assertNotPushed(PublishComment::class);
});

it('does not queue a second publish job for a comment whose job is still pending', function () {
    Queue::fake();

    $account = Account::factory()->threads()->create();
    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'metadata' => ['platform_id' => 'parent-pub-1'],
    ]);

    ScheduledComment::factory()->scheduled()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'reply_to_platform_id' => 'parent-pub-1',
        'scheduled_at' => now()->subMinute(),
    ]);

    $this->artisan('comments:schedule')->assertSuccessful();
    $this->artisan('comments:schedule')->assertSuccessful();

    Queue::assertPushed(PublishComment::class, 1);
});
