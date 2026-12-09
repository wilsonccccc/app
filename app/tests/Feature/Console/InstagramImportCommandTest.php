<?php

use App\Enums\MediaType;
use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\Post;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->account = Account::factory()->instagram()->create();
});

function fakeInstagramPost(array $payload): void
{
    Http::fake([
        'graph.instagram.com/v22.0/*' => Http::response($payload),
    ]);
}

it('imports an image post as published with the caption as content', function () {
    fakeInstagramPost([
        'id' => 'img-1',
        'media_type' => 'IMAGE',
        'media_url' => 'https://cdn.instagram.com/img-1.jpg',
        'permalink' => 'https://instagram.com/p/img-1',
        'caption' => 'Hello world',
        'timestamp' => '2026-06-01T10:00:00+0000',
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'img-1'])
        ->assertSuccessful();

    $post = Post::sole();

    expect($post->status)->toBe(PostStatus::Published)
        ->and($post->content)->toBe('Hello world')
        ->and($post->metadata['platform_id'])->toBe('img-1')
        ->and($post->metadata['permalink'])->toBe('https://instagram.com/p/img-1')
        ->and($post->metadata)->toHaveKey('imported_at')
        ->and($post->published_at->toIso8601String())->toBe('2026-06-01T10:00:00+00:00')
        ->and($post->user_id)->toBe($this->account->space->user_id);

    $media = $post->media->sole();

    expect($media->type)->toBe(MediaType::Image)
        ->and($media->path)->toBeNull()
        ->and($media->metadata['source_id'])->toBe('img-1')
        ->and($media->url)->toBe('https://cdn.instagram.com/img-1.jpg');
});

it('imports a reel as a published video post', function () {
    fakeInstagramPost([
        'id' => 'reel-1',
        'media_type' => 'VIDEO',
        'media_url' => 'https://cdn.instagram.com/reel-1.mp4',
        'permalink' => 'https://instagram.com/reel/reel-1',
        'caption' => 'My reel',
        'timestamp' => '2026-06-01T10:00:00+0000',
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'reel-1'])
        ->assertSuccessful();

    expect(Post::sole()->media->sole()->type)->toBe(MediaType::Video);
});

it('imports a carousel album preserving media order', function () {
    fakeInstagramPost([
        'id' => 'car-1',
        'media_type' => 'CAROUSEL_ALBUM',
        'media_url' => 'https://cdn.instagram.com/cover.jpg',
        'permalink' => 'https://instagram.com/p/car-1',
        'caption' => 'Album',
        'timestamp' => '2026-06-01T10:00:00+0000',
        'children' => ['data' => [
            ['id' => 'child-a', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.instagram.com/a.jpg'],
            ['id' => 'child-b', 'media_type' => 'VIDEO', 'media_url' => 'https://cdn.instagram.com/b.mp4'],
        ]],
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'car-1'])
        ->assertSuccessful();

    $media = Post::sole()->media;

    expect($media)->toHaveCount(2)
        ->and($media[0]->metadata['source_id'])->toBe('child-a')
        ->and($media[0]->type)->toBe(MediaType::Image)
        ->and($media[1]->metadata['source_id'])->toBe('child-b')
        ->and($media[1]->type)->toBe(MediaType::Video);
});

it('imports a caption-less post with an empty content', function () {
    fakeInstagramPost([
        'id' => 'img-2',
        'media_type' => 'IMAGE',
        'media_url' => 'https://cdn.instagram.com/img-2.jpg',
        'permalink' => 'https://instagram.com/p/img-2',
        'timestamp' => '2026-06-01T10:00:00+0000',
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'img-2'])
        ->assertSuccessful();

    expect(Post::sole()->content)->toBe('');
});

it('is idempotent and refreshes the media url on re-import', function () {
    Http::fake([
        'graph.instagram.com/v22.0/*' => Http::sequence()
            ->push([
                'id' => 'img-1',
                'media_type' => 'IMAGE',
                'media_url' => 'https://cdn.instagram.com/old.jpg',
                'permalink' => 'https://instagram.com/p/img-1',
                'caption' => 'v1',
                'timestamp' => '2026-06-01T10:00:00+0000',
            ])
            ->push([
                'id' => 'img-1',
                'media_type' => 'IMAGE',
                'media_url' => 'https://cdn.instagram.com/fresh.jpg',
                'permalink' => 'https://instagram.com/p/img-1',
                'caption' => 'v2',
                'timestamp' => '2026-06-01T10:00:00+0000',
            ]),
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'img-1'])->assertSuccessful();
    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'img-1'])->assertSuccessful();

    expect(Post::count())->toBe(1);

    $post = Post::sole();

    expect($post->content)->toBe('v2')
        ->and($post->media)->toHaveCount(1)
        ->and($post->media->sole()->url)->toBe('https://cdn.instagram.com/fresh.jpg');
});

it('downloads media to storage with the --download flag', function () {
    Storage::fake('s3');

    Http::fake([
        'graph.instagram.com/v22.0/*' => Http::response([
            'id' => 'img-1',
            'media_type' => 'IMAGE',
            'media_url' => 'https://cdn.instagram.com/img-1.jpg',
            'permalink' => 'https://instagram.com/p/img-1',
            'caption' => 'downloaded',
            'timestamp' => '2026-06-01T10:00:00+0000',
        ]),
        'cdn.instagram.com/*' => Http::response('binary-bytes', 200, ['Content-Type' => 'image/jpeg']),
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'img-1', '--download' => true])
        ->assertSuccessful();

    $media = Post::sole()->media->sole();

    expect($media->path)->not->toBeNull()
        ->and($media->mime)->toBe('image/jpeg')
        ->and($media->size)->toBe(strlen('binary-bytes'))
        ->and($media->metadata['source_url'])->toBe('https://cdn.instagram.com/img-1.jpg');

    Storage::disk('s3')->assertExists($media->path);
});
