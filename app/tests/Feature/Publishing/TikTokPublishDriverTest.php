<?php

use App\Enums\MediaType;
use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Services\Publishing\Drivers\TikTokPublishDriver;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->account = Account::factory()->tiktok()->create();
    $this->driver = new TikTokPublishDriver;
});

it('throws when publishing without media', function () {
    $this->driver->publish($this->account, [
        'content' => 'Text only',
        'media' => collect(),
        'metadata' => [],
    ]);
})->throws(RuntimeException::class, 'TikTok requires at least one photo or video.');

it('publishes a video post', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'vid-publish-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'data' => [
                'status' => 'PUBLISH_COMPLETE',
                'publicaly_available_post_id' => ['tiktok-post-123'],
            ],
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'My video',
        'media' => collect([$media]),
        'metadata' => [],
    ]);

    expect($result['id'])->toBe('tiktok-post-123')
        ->and($result['permalink'])->toBeNull();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/video/init/')
        && $request->data()['source_info']['source'] === 'PULL_FROM_URL'
        && $request->data()['post_info']['privacy_level'] === 'SELF_ONLY'
    );
});

it('publishes a single photo post', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/content/init/' => Http::response([
            'data' => ['publish_id' => 'photo-publish-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'data' => [
                'status' => 'PUBLISH_COMPLETE',
                'publicaly_available_post_id' => ['tiktok-photo-456'],
            ],
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);

    $result = $this->driver->publish($this->account, [
        'content' => 'My photo',
        'media' => collect([$media]),
        'metadata' => [],
    ]);

    expect($result['id'])->toBe('tiktok-photo-456')
        ->and($result['permalink'])->toBeNull();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/content/init/')
        && ($request->data()['media_type'] ?? null) === 'PHOTO'
        && ($request->data()['post_mode'] ?? null) === 'DIRECT_POST'
    );
});

it('publishes multiple photos', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/content/init/' => Http::response([
            'data' => ['publish_id' => 'multi-photo-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'data' => [
                'status' => 'PUBLISH_COMPLETE',
                'publicaly_available_post_id' => ['tiktok-multi-789'],
            ],
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media1 = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image, 'order' => 0]);
    $media2 = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image, 'order' => 1]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Multi photo',
        'media' => collect([$media1, $media2]),
        'metadata' => [],
    ]);

    expect($result['id'])->toBe('tiktok-multi-789');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/content/init/')
        && count($request->data()['source_info']['photo_images']) === 2
    );
});

it('uses custom privacy level from metadata', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/content/init/' => Http::response([
            'data' => ['publish_id' => 'public-photo-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'data' => ['status' => 'PUBLISH_COMPLETE'],
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);

    $this->driver->publish($this->account, [
        'content' => 'Public photo',
        'media' => collect([$media]),
        'metadata' => ['privacy_level' => 'PUBLIC_TO_EVERYONE'],
    ]);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/content/init/')
        && $request->data()['post_info']['privacy_level'] === 'PUBLIC_TO_EVERYONE'
    );
});

it('polls status until publish completes', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'poll-test-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::sequence()
            ->push(['data' => ['status' => 'PROCESSING_DOWNLOAD']])
            ->push(['data' => ['status' => 'PROCESSING_UPLOAD']])
            ->push(['data' => ['status' => 'SEND_TO_USER_INBOX']])
            ->push(['data' => [
                'status' => 'PUBLISH_COMPLETE',
                'publicaly_available_post_id' => ['final-post-id'],
            ]]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Polling test',
        'media' => collect([$media]),
        'metadata' => [],
    ]);

    expect($result['id'])->toBe('final-post-id');

    Http::assertSentCount(5);
});

it('retries a freshly issued publish id until TikTok can find it', function (array $error) {
    Sleep::fake();

    Http::fake([
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'eventually-visible-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::sequence()
            ->push(['error' => $error], 400)
            ->push([
                'data' => [
                    'status' => 'PUBLISH_COMPLETE',
                    'publicaly_available_post_id' => ['final-post-id'],
                ],
            ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Propagation test',
        'media' => collect([$media]),
        'metadata' => [],
    ]);

    $requests = collect(Http::recorded())->pluck(0);

    expect($result['id'])->toBe('final-post-id')
        ->and($requests->filter(fn ($request) => str_contains($request->url(), '/video/init/')))->toHaveCount(1)
        ->and($requests->filter(fn ($request) => str_contains($request->url(), '/status/fetch/')))->toHaveCount(2);
})->with([
    'documented response' => [['code' => 'invalid_publish_id', 'message' => '']],
    'observed response' => [['code' => 'invalid_params', 'message' => 'invalid_publish_id']],
]);

it('keeps polling the issued publish id through a transient TikTok server error', function () {
    Sleep::fake();

    Http::fake([
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'server-error-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::sequence()
            ->push([
                'data' => [],
                'error' => ['code' => 'internal_error', 'message' => 'Something went wrong. Please try again later.'],
            ], 500)
            ->push([
                'data' => [
                    'status' => 'PUBLISH_COMPLETE',
                    'publicaly_available_post_id' => ['final-post-id'],
                ],
            ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Transient server error test',
        'media' => collect([$media]),
        'metadata' => [],
    ]);

    $requests = collect(Http::recorded())->pluck(0);

    expect($result['id'])->toBe('final-post-id')
        ->and($requests->filter(fn ($request) => str_contains($request->url(), '/video/init/')))->toHaveCount(1)
        ->and($requests->filter(fn ($request) => str_contains($request->url(), '/status/fetch/')))->toHaveCount(2);
});

it('does not retry unrelated status errors', function () {
    Sleep::fake();

    Http::fake([
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'bad-status-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'error' => ['code' => 'invalid_params', 'message' => 'invalid_request'],
        ], 400),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    expect(fn () => $this->driver->publish($this->account, [
        'content' => 'Unrelated error test',
        'media' => collect([$media]),
        'metadata' => [],
    ]))->toThrow(RequestException::class);

    Http::assertSentCount(2);
});

it('throws on publish failure', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'fail-test-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'data' => [
                'status' => 'FAILED',
                'fail_reason' => 'video_resolution_too_low',
            ],
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $this->driver->publish($this->account, [
        'content' => 'Fail test',
        'media' => collect([$media]),
        'metadata' => [],
    ]);
})->throws(RuntimeException::class, 'TikTok publish fail-test-1 failed: video_resolution_too_low');

it('maps metadata to video post_info fields', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'meta-vid-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'data' => ['status' => 'PUBLISH_COMPLETE', 'publicaly_available_post_id' => ['meta-vid-id']],
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $this->driver->publish($this->account, [
        'content' => 'Metadata video',
        'media' => collect([$media]),
        'metadata' => [
            'title' => 'Unused photo title',
            'privacy_level' => 'PUBLIC_TO_EVERYONE',
            'allow_comments' => false,
            'allow_duet' => false,
            'allow_stitch' => true,
            'branded_content' => true,
            'brand_organic' => true,
        ],
    ]);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/video/init/')) {
            return false;
        }
        $info = $request->data()['post_info'];

        return $info['title'] === 'Metadata video'
            && ! array_key_exists('description', $info)
            && $info['privacy_level'] === 'PUBLIC_TO_EVERYONE'
            && $info['disable_comment'] === true
            && $info['disable_duet'] === true
            && $info['disable_stitch'] === false
            && $info['brand_content_toggle'] === true
            && $info['brand_organic_toggle'] === true;
    });
});

it('photo post omits duet and stitch fields', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/content/init/' => Http::response([
            'data' => ['publish_id' => 'meta-photo-1'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'data' => ['status' => 'PUBLISH_COMPLETE', 'publicaly_available_post_id' => ['meta-photo-id']],
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);

    $this->driver->publish($this->account, [
        'content' => 'Metadata photo',
        'media' => collect([$media]),
        'metadata' => [
            'allow_comments' => true,
            'allow_duet' => false,
            'allow_stitch' => false,
            'branded_content' => false,
            'brand_organic' => true,
        ],
    ]);

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/content/init/')) {
            return false;
        }
        $info = $request->data()['post_info'];

        return $info['disable_comment'] === false
            && ! array_key_exists('disable_duet', $info)
            && ! array_key_exists('disable_stitch', $info)
            && $info['brand_content_toggle'] === false
            && $info['brand_organic_toggle'] === true;
    });
});

it('reports no post id when TikTok names no video, keeping the publish id', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'v_pub_url~v2-1.760'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'data' => ['status' => 'PUBLISH_COMPLETE'],
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Private video',
        'media' => collect([$media]),
        'metadata' => [],
    ]);

    expect($result['id'])->toBeNull()
        ->and($result['metadata']['tiktok_publish_id'])->toBe('v_pub_url~v2-1.760');
});

it('records the publish id alongside a resolved video id', function ($videoId) {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'v_pub_url~v2-1.761'],
        ]),
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'data' => ['status' => 'PUBLISH_COMPLETE', 'publicaly_available_post_id' => [$videoId]],
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Public video',
        'media' => collect([$media]),
        'metadata' => ['privacy_level' => 'PUBLIC_TO_EVERYONE'],
    ]);

    expect($result['id'])->toBe('7412345678901234567')
        ->and($result['metadata']['tiktok_publish_id'])->toBe('v_pub_url~v2-1.761');
})->with(['string' => '7412345678901234567', 'integer' => 7412345678901234567]);

it('refuses branded content on a private post', function () {
    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $this->driver->publish($this->account, [
        'content' => 'Branded private',
        'media' => collect([$media]),
        'metadata' => ['branded_content' => true, 'privacy_level' => ''],
    ]);
})->throws(RuntimeException::class, 'TikTok does not allow branded content on a private post.');

it('preserves a long photo caption separately from an optional title', function (?string $title) {
    Http::fake([
        '*/content/init/' => Http::response(['data' => ['publish_id' => 'photo-text']]),
        '*/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE']]),
    ]);
    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);
    $caption = str_repeat('😀', 2000);

    $this->driver->publish($this->account, [
        'content' => $caption,
        'media' => collect([$media]),
        'metadata' => $title === null ? [] : ['title' => $title],
    ]);

    Http::assertSent(function ($request) use ($caption, $title) {
        $info = $request->data()['post_info'] ?? [];

        return str_contains($request->url(), '/content/init/')
            && ($info['description'] ?? null) === $caption
            && ($title ? ($info['title'] ?? null) === $title : ! array_key_exists('title', $info));
    });
})->with([null, '', str_repeat('😀', 45)]);

it('refuses overlong photo text before contacting TikTok', function (string $caption, string $title) {
    Http::fake();
    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);

    expect(fn () => $this->driver->publish($this->account, [
        'content' => $caption,
        'media' => collect([$media]),
        'metadata' => ['title' => $title],
    ]))->toThrow(\App\Exceptions\PostUnpublishableException::class);

    Http::assertNothingSent();
})->with([
    'ASCII title' => ['caption', str_repeat('a', 91)],
    'emoji title' => ['caption', str_repeat('😀', 45).'a'],
    'ASCII caption' => [str_repeat('a', 4001), 'title'],
    'emoji caption' => [str_repeat('😀', 2000).'a', 'title'],
]);

it('only resumes an unchanged legacy photo checkpoint across deployment', function (string $change) {
    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);
    $legacyBody = [
        'post_info' => [
            'title' => 'Original caption',
            'privacy_level' => 'SELF_ONLY',
            'disable_comment' => false,
            'brand_content_toggle' => false,
            'brand_organic_toggle' => false,
        ],
        'source_info' => [
            'source' => 'PULL_FROM_URL',
            'photo_images' => [$media->url],
            'photo_cover_index' => 0,
        ],
        'post_mode' => 'DIRECT_POST',
        'media_type' => 'PHOTO',
    ];
    $metadata = [
        'tiktok_publish_id' => 'accepted-before-deployment',
        'tiktok_publish_fingerprint' => hash('sha256', json_encode($legacyBody, JSON_THROW_ON_ERROR)),
    ];
    $caption = 'Original caption';

    match ($change) {
        'caption' => $caption = 'Edited caption',
        'title' => $metadata['title'] = 'New photo title',
        'privacy' => $metadata['privacy_level'] = 'PUBLIC_TO_EVERYONE',
        'comments' => $metadata['allow_comments'] = false,
        'media' => $media->path = 'different-photo.jpg',
        'missing fingerprint' => $metadata['tiktok_publish_fingerprint'] = '',
        default => null,
    };

    Http::fake([
        '*/content/init/' => Http::response(['data' => ['publish_id' => 'new-publish']]),
        '*/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE']]),
    ]);
    $payload = ['content' => $caption, 'media' => collect([$media]), 'metadata' => $metadata];
    $result = $this->driver->publish($this->account, $payload);
    $expectedId = $change === 'none' ? 'accepted-before-deployment' : 'new-publish';

    expect($result['metadata']['tiktok_publish_id'])->toBe($expectedId);
    Http::assertSent(fn ($request) => str_contains($request->url(), '/status/fetch/')
        && $request->data()['publish_id'] === $expectedId);

    if ($change === 'none') {
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/content/init/'));
        expect($result['metadata']['tiktok_publish_fingerprint'])
            ->not->toBe($metadata['tiktok_publish_fingerprint']);

        $payload['metadata'] = array_merge($metadata, $result['metadata']);
        $this->driver->publish($this->account, $payload);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/content/init/'));
    } else {
        Http::assertSent(fn ($request) => str_contains($request->url(), '/content/init/'));
    }
})->with(['none', 'caption', 'title', 'privacy', 'comments', 'media', 'missing fingerprint']);
