<?php

use App\Enums\PostStatus;
use App\Jobs\SendPostFailureDigest;
use App\Mail\Alerts\PostFailureDigest;
use App\Models\Account;
use App\Models\PendingPostFailure;
use App\Models\Post;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

function pendingDigestPost(?Account $account = null, string $error = 'Publishing quota reached'): Post
{
    $account ??= Account::factory()->tiktok()->create();
    $post = Post::factory()->error()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['error' => $error],
    ]);
    PendingPostFailure::record($post);

    return $post;
}

it('sends one grouped digest per user and acknowledges it only once', function () {
    Mail::fake();
    $first = pendingDigestPost();
    pendingDigestPost($first->account);
    pendingDigestPost($first->account, 'Connection expired');
    $other = pendingDigestPost();

    (new SendPostFailureDigest($first->user_id))->handle();
    (new SendPostFailureDigest($first->user_id))->handle();

    Mail::assertSent(PostFailureDigest::class, fn ($mail) => $mail->hasTo($first->user->email)
        && $mail->total === 3 && $mail->groups->count() === 2
        && $mail->groups->first()['count'] === 2);
    Mail::assertSentCount(1);
    expect(PendingPostFailure::query()->pluck('post_id')->all())->toBe([$other->id]);
});

it('collapses repeated failures of a post within a digest', function () {
    Mail::fake();
    $post = pendingDigestPost();
    PendingPostFailure::record($post);
    PendingPostFailure::record($post);

    expect(PendingPostFailure::query()->count())->toBe(1);
    (new SendPostFailureDigest($post->user_id))->handle();
    Mail::assertSent(PostFailureDigest::class, fn ($mail) => $mail->total === 1);
});

it('skips recovered rescheduled and deleted posts', function () {
    Mail::fake();
    $post = pendingDigestPost();
    $retry = pendingDigestPost($post->account);
    $deleted = pendingDigestPost($post->account);
    $post->update(['status' => PostStatus::Published]);
    $retry->update(['status' => PostStatus::Scheduled]);
    $deleted->delete();

    (new SendPostFailureDigest($post->user_id))->handle();

    Mail::assertNothingSent();
    expect(PendingPostFailure::query()->count())->toBe(0);
});

it('does not disclose posts after the recipient loses space access', function () {
    Mail::fake();
    $post = pendingDigestPost();
    $post->account->forceFill(['space_id' => Account::factory()->create()->space_id])->save();

    (new SendPostFailureDigest($post->user_id))->handle();

    Mail::assertNothingSent();
    expect(PendingPostFailure::query()->count())->toBe(0);
});

it('retains pending failures when mail delivery fails', function () {
    $post = pendingDigestPost();
    $mailer = Mail::getFacadeRoot();
    Mail::shouldReceive('to')->once()->andReturnSelf();
    Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('Mail unavailable'));

    expect(fn () => (new SendPostFailureDigest($post->user_id))->handle())->toThrow(RuntimeException::class);
    expect(PendingPostFailure::query()->count())->toBe(1);

    Mail::swap($mailer);
    Mail::fake();
    (new SendPostFailureDigest($post->user_id))->handle();
    Mail::assertSentCount(1);
    expect(PendingPostFailure::query()->count())->toBe(0);
});

it('preserves failures recorded during delivery for the next digest', function () {
    $post = pendingDigestPost();
    Mail::shouldReceive('to')->once()->andReturnSelf();
    Mail::shouldReceive('send')->once()->andReturnUsing(function () use ($post) {
        PendingPostFailure::record($post);
        pendingDigestPost($post->account);
    });

    (new SendPostFailureDigest($post->user_id))->handle();

    expect(PendingPostFailure::query()->count())->toBe(2);
});

it('queues one job per recipient even when the scheduler runs twice', function () {
    Queue::fake();
    $post = pendingDigestPost();
    pendingDigestPost($post->account);
    pendingDigestPost();

    $this->artisan('posts:send-failure-digests')->assertSuccessful();
    $this->artisan('posts:send-failure-digests')->assertSuccessful();

    Queue::assertPushed(SendPostFailureDigest::class, 2);
});

it('renders a bounded digest with a working errors link', function (string $displayName) {
    $post = pendingDigestPost(Account::factory()->tiktok()->create(['display_name' => $displayName]));
    $posts = collect([$post]);
    for ($i = 0; $i < 21; $i++) {
        $posts->push(pendingDigestPost($post->account, 'Error '.$i));
    }
    $mail = new PostFailureDigest($posts);

    $mail->assertSeeInHtml('22 posts need your attention')
        ->assertSeeInHtml('2 more groups of failures')
        ->assertSeeInHtml('Publishing quota reached')
        ->assertSeeInHtml('View Failed Posts')
        ->assertSeeInHtml('href="'.e(route('posts', ['tab' => 'errors'])).'"', false)
        ->assertDontSeeInHtml('Error 20');

    // Markdown normalizes entities, so compare the account name as displayed.
    expect(html_entity_decode(strip_tags($mail->render()), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
        ->toContain($displayName);
})->with(['Atlas Coffee', "Felix O'Kon", 'Atlas & Co <studio>']);

it('batches hundreds of failures into a single email', function () {
    Mail::fake();
    $first = pendingDigestPost();
    $posts = Post::factory()->count(299)->error()->create([
        'account_id' => $first->account_id,
        'user_id' => $first->user_id,
        'metadata' => ['error' => 'Publishing quota reached'],
    ]);
    $posts->each(fn ($post) => PendingPostFailure::record($post));

    (new SendPostFailureDigest($first->user_id))->handle();

    Mail::assertSent(PostFailureDigest::class, fn ($mail) => $mail->total === 300
        && $mail->groups->count() === 1 && $mail->groups->first()['count'] === 300);
    Mail::assertSentCount(1);
    expect(PendingPostFailure::query()->count())->toBe(0);
});

it('schedules digests every fifteen minutes with overlap protection', function () {
    $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'posts:send-failure-digests'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/15 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('recovers a stranded uniqueness lock after queue dispatch fails', function () {
    $post = pendingDigestPost();
    $dispatcher = Illuminate\Support\Facades\Bus::getFacadeRoot();
    Illuminate\Support\Facades\Bus::shouldReceive('dispatch')->once()
        ->andThrow(new RuntimeException('Queue unavailable'));

    expect(fn () => SendPostFailureDigest::dispatch($post->user_id))
        ->toThrow(RuntimeException::class, 'Queue unavailable');

    Illuminate\Support\Facades\Bus::swap($dispatcher);
    Queue::fake();
    $this->travel(14)->minutes();
    SendPostFailureDigest::dispatch($post->user_id);
    Queue::assertNothingPushed();

    $this->travel(2)->minutes();
    SendPostFailureDigest::dispatch($post->user_id);
    Queue::assertPushed(SendPostFailureDigest::class, 1);
    expect(PendingPostFailure::query()->count())->toBe(1);
});

it('prevents overlapping deliveries after the dispatch lock expires and recovers a stale execution lock', function () {
    $post = pendingDigestPost();
    $job = new SendPostFailureDigest($post->user_id);
    $middleware = $job->middleware()[0];
    $lock = Illuminate\Support\Facades\Cache::lock($middleware->getLockKey($job), 180);
    expect($lock->get())->toBeTrue();
    $calls = 0;
    $deliver = function () use (&$calls) {
        $calls++;
    };

    $middleware->handle($job, $deliver);
    expect($calls)->toBe(0);

    $this->travel(181)->seconds();
    $middleware->handle($job, $deliver);
    expect($calls)->toBe(1)
        ->and($lock->get())->toBeTrue();
    $lock->release();
});
