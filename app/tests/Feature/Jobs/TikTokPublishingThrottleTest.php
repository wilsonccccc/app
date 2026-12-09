<?php

use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Models\Account;
use App\Models\Media;
use App\Models\PendingPostFailure;
use App\Models\Post;
use App\Services\Publishing\PublishManager;
use App\Services\Publishing\TikTokRateLimiter;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function attachTikTokThrottleImage(Post $post): Media
{
    $contents = fakeJpeg(1080, 1080);
    $media = Media::factory()->create([
        'post_id' => $post->id,
        'width' => 1080,
        'height' => 1080,
        'size' => strlen($contents),
    ]);
    Storage::disk($media->disk)->put($media->path, $contents);

    return $media;
}

beforeEach(function () {
    $this->freezeTime();
    Storage::fake('s3');
    $this->account = Account::factory()->tiktok()->create();
    $this->post = Post::factory()->create([
        'account_id' => $this->account->id,
        'scheduled_at' => now()->subMinute(),
    ]);
    attachTikTokThrottleImage($this->post);
    $this->work = fn () => app('queue.worker')->setCache(Cache::store())
        ->runNextJob('database', 'default', new WorkerOptions(sleep: 0));
});

it('survives more than three throttle releases and eventually publishes through the real queue worker', function () {
    Http::fake([
        '*/content/init/' => Http::sequence()
            ->push(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '61'])
            ->push(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '61'])
            ->push(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '61'])
            ->push(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '61'])
            ->push(['data' => ['publish_id' => 'accepted']]),
        '*/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE']]),
    ]);
    Queue::connection('database')->push(new PublishPost($this->post));

    for ($i = 0; $i < 4; $i++) {
        ($this->work)();
        expect($this->post->fresh()->status)->toBe(PostStatus::Processing)
            ->and(Queue::connection('database')->size())->toBe(1)
            ->and(PendingPostFailure::count())->toBe(0);
        $this->travel(65)->seconds();
    }

    ($this->work)();
    expect($this->post->fresh()->status)->toBe(PostStatus::Published)
        ->and(Queue::connection('database')->size())->toBe(0);
    Http::assertSentCount(6);
});

it('does not let the scheduler redispatch a throttled processing post', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429)]);
    $job = (new PublishPost($this->post))->withFakeQueueInteractions();
    $job->handle(app(PublishManager::class));
    $job->assertReleased();

    Queue::fake();
    $this->artisan('posts:schedule')->assertSuccessful();
    Queue::assertNotPushed(PublishPost::class);
    expect($this->post->fresh()->status)->toBe(PostStatus::Processing);
});

it('shares a 429 cooldown with other posts without making another initialization request', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '120'])]);
    $first = (new PublishPost($this->post))->withFakeQueueInteractions();
    $first->handle(app(PublishManager::class));

    $secondPost = Post::factory()->create(['account_id' => $this->account->id]);
    attachTikTokThrottleImage($secondPost);
    $second = (new PublishPost($secondPost))->withFakeQueueInteractions();
    $second->handle(app(PublishManager::class));

    $first->assertReleased();
    $second->assertReleased();
    Http::assertSentCount(1);
});

it('resumes a status 429 checkpoint even when the initialization budget is exhausted', function () {
    Http::fake([
        '*/content/init/' => Http::response(['data' => ['publish_id' => 'saved-id']]),
        '*/status/fetch/' => Http::sequence()
            ->push(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '1'])
            ->push(['data' => ['status' => 'PUBLISH_COMPLETE']]),
    ]);
    Queue::connection('database')->push(new PublishPost($this->post));
    ($this->work)();

    expect($this->post->fresh()->metadata['tiktok_publish_id'])->toBe('saved-id');
    for ($i = 0; $i < 5; $i++) {
        app(TikTokRateLimiter::class)->acquire($this->account, 'content/init');
    }

    $this->travel(5)->seconds();
    ($this->work)();
    expect($this->post->fresh()->status)->toBe(PostStatus::Published);
    Http::assertSentCount(3);
    Http::assertSent(fn ($request) => str_contains($request->url(), '/status/fetch/') && $request['publish_id'] === 'saved-id');
});

it('defers status polling locally once the shared status allowance is used', function () {
    for ($i = 0; $i < 30; $i++) {
        app(TikTokRateLimiter::class)->acquire($this->account, 'status/fetch');
    }
    Http::fake([
        '*/content/init/' => Http::response(['data' => ['publish_id' => 'saved-id']]),
        '*/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE']]),
    ]);
    Queue::connection('database')->push(new PublishPost($this->post));
    ($this->work)();
    Http::assertSentCount(1);
    expect($this->post->fresh()->metadata['tiktok_publish_id'])->toBe('saved-id');

    $this->travel(65)->seconds();
    ($this->work)();
    Http::assertSentCount(2);
    expect($this->post->fresh()->status)->toBe(PostStatus::Published);
});

it('prevents overlapping execution and refreshes a stale copy before initializing', function () {
    Http::fake([
        '*/content/init/' => Http::response(['data' => ['publish_id' => 'once']]),
        '*/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE']]),
    ]);
    $stale = new PublishPost($this->post->fresh());
    $job = new PublishPost($this->post);
    $middleware = collect($job->middleware())->first(fn ($item) => $item instanceof WithoutOverlapping);
    $lock = Cache::lock($middleware->getLockKey($job), 630);
    expect($lock->get())->toBeTrue();

    Queue::connection('database')->push($job);
    ($this->work)();
    Http::assertNothingSent();
    expect(Queue::connection('database')->size())->toBe(1);

    $lock->release();
    $this->travel(6)->seconds();
    ($this->work)();
    $stale->handle(app(PublishManager::class));
    Http::assertSentCount(2);
    expect($this->post->fresh()->status)->toBe(PostStatus::Published);
});

it('ends repeated throttling at the original deadline with a readable failure', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429)]);
    Queue::connection('database')->push(new PublishPost($this->post));
    ($this->work)();
    $this->travel(31)->minutes();
    ($this->work)();

    expect($this->post->fresh()->status)->toBe(PostStatus::Error)
        ->and($this->post->fresh()->metadata['error'])->toContain('30-minute retry window')
        ->and(PendingPostFailure::count())->toBe(1)
        ->and(Queue::connection('database')->size())->toBe(0);
    Http::assertSentCount(1);
});

it('checks the retry deadline even when TikTok asks for a much longer cooldown', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '7200'])]);
    Queue::connection('database')->push(new PublishPost($this->post));
    ($this->work)();
    $this->travel(1801)->seconds();
    ($this->work)();

    expect($this->post->fresh()->status)->toBe(PostStatus::Error)
        ->and(Queue::connection('database')->size())->toBe(0);
    Http::assertSentCount(1);
});

it('still ends genuine initialization failures after three exceptions', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 'internal_error']], 500)]);
    Queue::connection('database')->push(new PublishPost($this->post));

    for ($i = 0; $i < 3; $i++) {
        ($this->work)();
        $this->travel(301)->seconds();
    }

    expect($this->post->fresh()->status)->toBe(PostStatus::Error)
        ->and(PendingPostFailure::count())->toBe(1)
        ->and(Queue::connection('database')->size())->toBe(0);
    Http::assertSentCount(3);
});

it('does not report an expired duplicate as a failure after the post has published', function () {
    $job = new PublishPost($this->post->fresh());
    $this->post->update(['status' => PostStatus::Published]);
    $job->failed(new MaxAttemptsExceededException);

    expect($this->post->fresh()->status)->toBe(PostStatus::Published)
        ->and(PendingPostFailure::count())->toBe(0);
});

it('keeps other platforms on their existing attempt budget', function () {
    $post = Post::factory()->create(['account_id' => Account::factory()->threads()->create()->id]);
    $job = new PublishPost($post);
    expect($job->retryUntil())->toBeNull()
        ->and($job->tries)->toBe(3)
        ->and(collect($job->middleware())->whereInstanceOf(WithoutOverlapping::class))->toBeEmpty();
});

it('resumes throttled TikTok children without publishing or charging the parent again', function () {
    $this->partialMock(\App\Services\PostQuota::class)
        ->shouldReceive('recordPublished')->once()->passthru();

    $child = Post::factory()->create([
        'account_id' => $this->account->id,
        'parent_id' => $this->post->id,
        'cluster_id' => $this->post->cluster_id,
    ]);
    attachTikTokThrottleImage($child);
    Http::fake([
        '*/content/init/' => Http::sequence()
            ->push(['data' => ['publish_id' => 'parent-id']])
            ->push(['error' => ['code' => 'rate_limit_exceeded']], 429)
            ->push(['data' => ['publish_id' => 'child-id']]),
        '*/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE']]),
    ]);
    Queue::connection('database')->push(new PublishPost($this->post));
    ($this->work)();
    expect($this->post->fresh()->status)->toBe(PostStatus::Published)
        ->and($child->fresh()->status)->toBe(PostStatus::Processing);

    $this->travel(65)->seconds();
    ($this->work)();
    expect($child->fresh()->status)->toBe(PostStatus::Published)
        ->and($this->post->fresh()->metadata['tiktok_publish_id'])->toBe('parent-id')
        ->and($child->fresh()->metadata['tiktok_publish_id'])->toBe('child-id');
    Http::assertSentCount(5);
});

it('records an unfinished child when its parent has published but the queue deadline expires', function () {
    $this->post->update(['status' => PostStatus::Published]);
    $child = Post::factory()->create([
        'account_id' => $this->account->id,
        'parent_id' => $this->post->id,
        'status' => PostStatus::Processing,
    ]);
    (new PublishPost($this->post))->failed(new MaxAttemptsExceededException);

    expect($child->fresh()->status)->toBe(PostStatus::Error)
        ->and(PendingPostFailure::count())->toBe(1);
});

it('does not let an expired duplicate mark a post failed while another worker owns it', function () {
    Http::fake([
        '*/content/init/' => Http::response(['data' => ['publish_id' => 'accepted']]),
        '*/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE']]),
    ]);
    Queue::connection('database')->push(new PublishPost($this->post));
    $this->travel(29)->minutes();
    $job = new PublishPost($this->post);
    Queue::connection('database')->push($job);
    $this->post->update(['status' => PostStatus::Processing]);
    $middleware = collect($job->middleware())->first(fn ($item) => $item instanceof WithoutOverlapping);
    $lock = Cache::lock($middleware->getLockKey($job), 630);
    expect($lock->get())->toBeTrue();

    $this->travel(2)->minutes();
    ($this->work)();
    expect($this->post->fresh()->status)->toBe(PostStatus::Processing)
        ->and(PendingPostFailure::count())->toBe(0);
    Http::assertNothingSent();

    $lock->release();
    ($this->work)();
    expect($this->post->fresh()->status)->toBe(PostStatus::Published);
});

it('records terminal timeouts while the worker still owns its post lock', function (bool $parentPublished) {
    /** Keep Laravel's timeout rollback from removing the RefreshDatabase fixtures. */
    config(['queue.failed.driver' => null]);

    $this->post->update([
        'status' => $parentPublished ? PostStatus::Published : PostStatus::Processing,
        'metadata' => ['tiktok_publish_id' => 'accepted-before-timeout'],
    ]);
    $child = Post::factory()->create([
        'account_id' => $this->account->id,
        'parent_id' => $this->post->id,
        'status' => PostStatus::Processing,
    ]);
    $job = new PublishPost($this->post);
    Queue::connection('database')->push($job);
    $queued = Queue::connection('database')->pop();
    $middleware = collect($job->middleware())->first(fn ($item) => $item instanceof WithoutOverlapping);
    $lock = Cache::lock($middleware->getLockKey($job), 630);
    expect($lock->get())->toBeTrue();

    try {
        $queued->fail(TimeoutExceededException::forJob($queued));

        expect($this->post->fresh()->status)->toBe($parentPublished ? PostStatus::Published : PostStatus::Error)
            ->and($this->post->fresh()->metadata['tiktok_publish_id'])->toBe('accepted-before-timeout')
            ->and($child->fresh()->status)->toBe(PostStatus::Error)
            ->and($child->fresh()->metadata['error'])->toContain('timed out')->not->toContain('30-minute')
            ->and(PendingPostFailure::count())->toBe($parentPublished ? 1 : 2)
            ->and(Queue::connection('database')->size())->toBe(0)
            ->and($lock->isOwnedByCurrentProcess())->toBeTrue();
    } finally {
        $lock->release();
    }
})->with(['parent still processing' => false, 'parent already published' => true]);
