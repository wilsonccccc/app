<?php

use App\Enums\MediaType;
use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Services\Publishing\Drivers\ThreadsPublishDriver;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->account = Account::factory()->threads()->create();
    $this->driver = new ThreadsPublishDriver;
});

it('publishes a text-only post', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'container-1']),
        'graph.threads.net/v1.0/container-1*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'published-1']),
        'graph.threads.net/v1.0/published-1*' => Http::response(['permalink' => 'https://threads.net/t/123']),
    ]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Hello Threads!',
        'media' => collect(),
        'topic_tag' => 'tech',
    ]);

    expect($result['id'])->toBe('published-1')
        ->and($result['permalink'])->toBe('https://threads.net/t/123');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/threads')
        && ($request->data()['media_type'] ?? null) === 'TEXT'
        && ($request->data()['text'] ?? null) === 'Hello Threads!'
        && ($request->data()['topic_tag'] ?? null) === 'tech'
    );
});

it('publishes a post with a single image', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'container-img']),
        'graph.threads.net/v1.0/container-img*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'published-img']),
        'graph.threads.net/v1.0/published-img*' => Http::response(['permalink' => 'https://threads.net/t/img']),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Image post',
        'media' => collect([$media]),
        'topic_tag' => 'tech',
    ]);

    expect($result['id'])->toBe('published-img');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/threads')
        && ! str_contains($request->url(), '/threads_publish')
        && ($request->data()['media_type'] ?? null) === 'IMAGE'
        && ($request->data()['topic_tag'] ?? null) === 'tech'
    );
});

it('publishes a post with a single video', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'container-vid']),
        'graph.threads.net/v1.0/container-vid*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'published-vid']),
        'graph.threads.net/v1.0/published-vid*' => Http::response(['permalink' => 'https://threads.net/t/vid']),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Video post',
        'media' => collect([$media]),
    ]);

    expect($result['id'])->toBe('published-vid');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/threads')
        && ($request->data()['media_type'] ?? null) === 'VIDEO'
    );
});

it('publishes a carousel post with multiple media', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::sequence()
            ->push(['id' => 'item-1'])
            ->push(['id' => 'item-2'])
            ->push(['id' => 'carousel-container']),
        'graph.threads.net/v1.0/item-1*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/item-2*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/carousel-container*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'published-carousel']),
        'graph.threads.net/v1.0/published-carousel*' => Http::response(['permalink' => 'https://threads.net/t/carousel']),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media1 = Media::factory()->create(['post_id' => $post->id, 'order' => 0]);
    $media2 = Media::factory()->create(['post_id' => $post->id, 'order' => 1]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Carousel post',
        'media' => collect([$media1, $media2]),
        'topic_tag' => 'tech',
    ]);

    expect($result['id'])->toBe('published-carousel');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/threads')
        && ! str_contains($request->url(), '/threads_publish')
        && ($request->data()['media_type'] ?? null) === 'CAROUSEL'
        && ($request->data()['topic_tag'] ?? null) === 'tech'
    );
});

it('publishes a reply with reply_to_id', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'reply-container']),
        'graph.threads.net/v1.0/reply-container*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'published-reply']),
        'graph.threads.net/v1.0/published-reply*' => Http::response(['permalink' => 'https://threads.net/t/reply']),
    ]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Reply post',
        'media' => collect(),
    ], 'parent-post-id');

    expect($result['id'])->toBe('published-reply');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/threads')
        && ($request->data()['reply_to_id'] ?? null) === 'parent-post-id'
    );
});

it('retries a finished container until the publish endpoint can find it', function () {
    Sleep::fake();

    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'container-propagating']),
        'graph.threads.net/v1.0/container-propagating*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::sequence()
            ->push([
                'error' => [
                    'message' => 'The requested resource does not exist',
                    'type' => 'OAuthException',
                    'code' => 24,
                    'error_subcode' => 4279009,
                ],
            ], 400)
            ->push(['id' => 'published-after-propagation']),
        'graph.threads.net/v1.0/published-after-propagation*' => Http::response([
            'permalink' => 'https://threads.net/t/propagated',
        ]),
    ]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Propagation test',
        'media' => collect(),
    ]);

    $requests = collect(Http::recorded())->pluck(0);
    $containerRequests = $requests->filter(fn ($request) => str_ends_with($request->url(), '/threads'));
    $publishRequests = $requests->filter(fn ($request) => str_ends_with($request->url(), '/threads_publish'));

    expect($result)->toBe([
        'id' => 'published-after-propagation',
        'permalink' => 'https://threads.net/t/propagated',
    ])->and($containerRequests)->toHaveCount(1)
        ->and($publishRequests)->toHaveCount(2)
        ->and($publishRequests->map(fn ($request) => $request->data()['creation_id'])->values()->all())->toBe([
            'container-propagating',
            'container-propagating',
        ]);

    Sleep::assertSlept(fn (CarbonInterval $duration) => (int) $duration->totalSeconds === 5);
    Sleep::assertSleptTimes(1);
});

it('does not retry a different Threads publish rejection', function () {
    Sleep::fake();

    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'container-refused']),
        'graph.threads.net/v1.0/container-refused*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response([
            'error' => [
                'message' => 'Invalid parameter',
                'type' => 'OAuthException',
                'code' => 100,
            ],
        ], 400),
    ]);

    expect(fn () => $this->driver->publish($this->account, [
        'content' => 'Rejected post',
        'media' => collect(),
    ]))->toThrow(RequestException::class);

    $publishRequests = collect(Http::recorded())
        ->pluck(0)
        ->filter(fn ($request) => str_ends_with($request->url(), '/threads_publish'));

    expect($publishRequests)->toHaveCount(1);

    Sleep::assertNeverSlept();
});

it('returns a persistent propagation failure to the queue after local retries', function () {
    Sleep::fake();

    $propagationError = [
        'error' => [
            'message' => 'The requested resource does not exist',
            'type' => 'OAuthException',
            'code' => 24,
            'error_subcode' => 4279009,
        ],
    ];

    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'container-still-propagating']),
        'graph.threads.net/v1.0/container-still-propagating*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::sequence()
            ->push($propagationError, 400)
            ->push($propagationError, 400)
            ->push($propagationError, 400),
    ]);

    expect(fn () => $this->driver->publish($this->account, [
        'content' => 'Still propagating',
        'media' => collect(),
    ]))->toThrow(RequestException::class);

    $publishRequests = collect(Http::recorded())
        ->pluck(0)
        ->filter(fn ($request) => str_ends_with($request->url(), '/threads_publish'));

    expect($publishRequests)->toHaveCount(3);

    Sleep::assertSlept(fn (CarbonInterval $duration) => (int) $duration->totalSeconds === 5);
    Sleep::assertSlept(fn (CarbonInterval $duration) => (int) $duration->totalSeconds === 10);
    Sleep::assertSleptTimes(2);
});

it('keeps polling a slow video container beyond thirty seconds', function () {
    Sleep::fake();

    $poll = Http::sequence();

    foreach (range(1, 40) as $i) {
        $poll->push(['status' => 'IN_PROGRESS']);
    }

    $poll->push(['status' => 'FINISHED']);

    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'container-slow']),
        'graph.threads.net/v1.0/container-slow*' => $poll,
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'published-slow']),
        'graph.threads.net/v1.0/published-slow*' => Http::response(['permalink' => 'https://threads.net/t/slow']),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Slow video post',
        'media' => collect([$media]),
    ]);

    expect($result['id'])->toBe('published-slow');

    Sleep::assertSlept(fn (CarbonInterval $duration) => (int) $duration->totalSeconds === 5, 40);
});

it('throws on container error status', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'bad-container']),
        'graph.threads.net/v1.0/bad-container*' => Http::response([
            'status' => 'ERROR',
            'error_message' => 'Invalid media',
        ]),
    ]);

    $this->driver->publish($this->account, [
        'content' => 'Will fail',
        'media' => collect(),
    ]);
})->throws(RuntimeException::class, 'Invalid media');
