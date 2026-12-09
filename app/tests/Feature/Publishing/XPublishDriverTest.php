<?php

use App\Enums\MediaType;
use App\Exceptions\PostUnpublishableException;
use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Services\Publishing\Drivers\XPublishDriver;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['filesystems.disks.s3.url' => 'https://s3.test']);
    $this->account = Account::factory()->x()->create(['handler' => 'jane_doe']);
    $this->driver = new XPublishDriver;
});

it('publishes a text post', function () {
    Http::fake([
        'api.x.com/2/tweets' => Http::response(['data' => ['id' => '1234567890']]),
    ]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Hello from the API!',
        'media' => collect(),
    ]);

    expect($result['id'])->toBe('1234567890')
        ->and($result['permalink'])->toBe('https://x.com/jane_doe/status/1234567890');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/2/tweets')
        && $request->data()['text'] === 'Hello from the API!'
        && ! isset($request->data()['media'])
        && ! isset($request->data()['reply'])
    );
});

it('refuses content over the x weighted character limit before calling x', function () {
    Http::fake();

    $content = <<<'TEXT'
Day 35/100: Building Zilfu in public

🚢 Shipped something: ✅
💬 Replied to every comment: ✅
🗣️ Talked to a user: ❌
✍️ Posted content: ✅
🚶 Took a walk: ✅
📱 Screen time under 8h: ❌

Honest note: Shipped early, spent the rest fixing what I shipped.

🎯 Road to 1000 followers
TEXT;

    expect(fn () => $this->driver->publish($this->account, [
        'content' => $content,
        'media' => collect(),
    ]))->toThrow(
        PostUnpublishableException::class,
        'X counts this post as 281 characters, over its 280-character limit.',
    );

    Http::assertNothingSent();
});

it('publishes a reply when replyToId is provided', function () {
    Http::fake([
        'api.x.com/2/tweets' => Http::response(['data' => ['id' => '999']]),
    ]);

    $this->driver->publish($this->account, [
        'content' => 'Reply text',
        'media' => collect(),
    ], '111');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/2/tweets')
        && ($request->data()['reply']['in_reply_to_tweet_id'] ?? null) === '111'
    );
});

it('uploads an image and publishes a post with media', function () {
    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);

    Http::fake([
        $media->url => Http::response('fake-image-bytes'),
        'api.x.com/2/media/upload*' => Http::sequence()
            ->push(['data' => ['id' => 'media-1']])
            ->push(['data' => ['id' => 'media-1', 'segment_index' => 0]])
            ->push(['data' => ['id' => 'media-1']]),
        'api.x.com/2/tweets' => Http::response(['data' => ['id' => 'tweet-1']]),
    ]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Photo of the day',
        'media' => collect([$media]),
    ]);

    expect($result['id'])->toBe('tweet-1');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/2/tweets')
        && ($request->data()['media']['media_ids'][0] ?? null) === 'media-1'
    );

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/finalize')
        && $request->body() === '{}'
    );
});

it('polls media status when finalize returns processing_info', function () {
    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    Http::fake([
        $media->url => Http::response('fake-video-bytes'),
        'api.x.com/2/media/upload*' => Http::sequence()
            ->push(['data' => ['id' => 'media-vid']])
            ->push(['data' => ['id' => 'media-vid', 'segment_index' => 0]])
            ->push(['data' => ['id' => 'media-vid', 'processing_info' => ['state' => 'pending']]])
            ->push(['data' => ['processing_info' => ['state' => 'in_progress']]])
            ->push(['data' => ['processing_info' => ['state' => 'succeeded']]]),
        'api.x.com/2/tweets' => Http::response(['data' => ['id' => 'tweet-vid']]),
    ]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Watch this',
        'media' => collect([$media]),
    ]);

    expect($result['id'])->toBe('tweet-vid');
});

it('uploads multiple images and includes all media ids', function () {
    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $first = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);
    $second = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);

    Http::fake([
        $first->url => Http::response('bytes-a'),
        $second->url => Http::response('bytes-b'),
        'api.x.com/2/media/upload*' => Http::sequence()
            ->push(['data' => ['id' => 'media-a']])
            ->push(['data' => ['id' => 'media-a', 'segment_index' => 0]])
            ->push(['data' => ['id' => 'media-a']])
            ->push(['data' => ['id' => 'media-b']])
            ->push(['data' => ['id' => 'media-b', 'segment_index' => 0]])
            ->push(['data' => ['id' => 'media-b']]),
        'api.x.com/2/tweets' => Http::response(['data' => ['id' => 'tweet-multi']]),
    ]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Two photos',
        'media' => collect([$first, $second]),
    ]);

    expect($result['id'])->toBe('tweet-multi');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/2/tweets')
        && ($request->data()['media']['media_ids'] ?? []) === ['media-a', 'media-b']
    );
});
