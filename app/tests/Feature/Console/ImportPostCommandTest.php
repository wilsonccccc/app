<?php

use App\Enums\MediaType;
use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\Post;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config()->set('import.enabled', ['threads']);

    $this->account = Account::factory()->threads()->create();
});

function fakeThreadsPost(array $payload): void
{
    Http::fake([
        'graph.threads.net/v1.0/*' => Http::response($payload),
    ]);
}

it('imports an image post as published with a reused remote media url', function () {
    fakeThreadsPost([
        'id' => 'img-1',
        'media_type' => 'IMAGE',
        'media_url' => 'https://cdn.threads.net/img-1.jpg',
        'permalink' => 'https://threads.net/@me/post/img-1',
        'text' => 'Hello world',
        'timestamp' => '2026-06-01T10:00:00+0000',
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'img-1'])
        ->assertSuccessful();

    $post = Post::sole();

    expect($post->status)->toBe(PostStatus::Published)
        ->and($post->content)->toBe('Hello world')
        ->and($post->metadata['platform_id'])->toBe('img-1')
        ->and($post->metadata['permalink'])->toBe('https://threads.net/@me/post/img-1')
        ->and($post->metadata)->toHaveKey('imported_at')
        ->and($post->published_at->toIso8601String())->toBe('2026-06-01T10:00:00+00:00')
        ->and($post->user_id)->toBe($this->account->space->user_id);

    $media = $post->media->sole();

    expect($media->type)->toBe(MediaType::Image)
        ->and($media->path)->toBeNull()
        ->and($media->metadata['source_id'])->toBe('img-1')
        ->and($media->url)->toBe('https://cdn.threads.net/img-1.jpg');
});

it('imports a carousel preserving media order', function () {
    fakeThreadsPost([
        'id' => 'car-1',
        'media_type' => 'CAROUSEL_ALBUM',
        'permalink' => 'https://threads.net/@me/post/car-1',
        'text' => 'Album',
        'timestamp' => '2026-06-01T10:00:00+0000',
        'children' => ['data' => [
            ['id' => 'child-a', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.threads.net/a.jpg'],
            ['id' => 'child-b', 'media_type' => 'VIDEO', 'media_url' => 'https://cdn.threads.net/b.mp4'],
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

it('imports a text post with no media', function () {
    fakeThreadsPost([
        'id' => 'txt-1',
        'media_type' => 'TEXT_POST',
        'permalink' => 'https://threads.net/@me/post/txt-1',
        'text' => 'Just text',
        'timestamp' => '2026-06-01T10:00:00+0000',
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'txt-1'])
        ->assertSuccessful();

    expect(Post::sole()->media)->toHaveCount(0);
});

it('skips replies and reposts without creating a post', function (array $payload) {
    fakeThreadsPost($payload);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => $payload['id']])
        ->expectsOutputToContain('Skipped')
        ->assertSuccessful();

    expect(Post::count())->toBe(0);
})->with([
    'reply' => [['id' => 'rep-1', 'media_type' => 'TEXT_POST', 'text' => 'r', 'timestamp' => '2026-06-01T10:00:00+0000', 'replied_to' => ['id' => 'other']]],
    'repost' => [['id' => 'rt-1', 'media_type' => 'REPOST_FACADE', 'text' => '', 'timestamp' => '2026-06-01T10:00:00+0000']],
]);

it('imports a reply when the skip policy is overridden', function () {
    config()->set('import.threads.skip', []);

    fakeThreadsPost([
        'id' => 'rep-2',
        'media_type' => 'TEXT_POST',
        'text' => 'a reply',
        'timestamp' => '2026-06-01T10:00:00+0000',
        'replied_to' => ['id' => 'other'],
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'rep-2'])
        ->assertSuccessful();

    expect(Post::sole()->content)->toBe('a reply');
});

it('is idempotent and refreshes the media url on re-import', function () {
    Http::fake([
        'graph.threads.net/v1.0/*' => Http::sequence()
            ->push([
                'id' => 'img-1',
                'media_type' => 'IMAGE',
                'media_url' => 'https://cdn.threads.net/old.jpg',
                'permalink' => 'https://threads.net/@me/post/img-1',
                'text' => 'v1',
                'timestamp' => '2026-06-01T10:00:00+0000',
            ])
            ->push([
                'id' => 'img-1',
                'media_type' => 'IMAGE',
                'media_url' => 'https://cdn.threads.net/fresh.jpg',
                'permalink' => 'https://threads.net/@me/post/img-1',
                'text' => 'v2',
                'timestamp' => '2026-06-01T10:00:00+0000',
            ]),
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'img-1'])->assertSuccessful();
    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'img-1'])->assertSuccessful();

    expect(Post::count())->toBe(1);

    $post = Post::sole();

    expect($post->content)->toBe('v2')
        ->and($post->media)->toHaveCount(1)
        ->and($post->media->sole()->url)->toBe('https://cdn.threads.net/fresh.jpg');
});

it('downloads media to storage with the --download flag', function () {
    Storage::fake('s3');

    Http::fake([
        'graph.threads.net/v1.0/*' => Http::response([
            'id' => 'img-1',
            'media_type' => 'IMAGE',
            'media_url' => 'https://cdn.threads.net/img-1.jpg',
            'permalink' => 'https://threads.net/@me/post/img-1',
            'text' => 'downloaded',
            'timestamp' => '2026-06-01T10:00:00+0000',
        ]),
        'cdn.threads.net/*' => Http::response('binary-bytes', 200, ['Content-Type' => 'image/jpeg']),
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'img-1', '--download' => true])
        ->assertSuccessful();

    $media = Post::sole()->media->sole();

    expect($media->path)->not->toBeNull()
        ->and($media->mime)->toBe('image/jpeg')
        ->and($media->size)->toBe(strlen('binary-bytes'))
        ->and($media->metadata['source_url'])->toBe('https://cdn.threads.net/img-1.jpg');

    Storage::disk('s3')->assertExists($media->path);
});

it('fails for an unknown account', function () {
    $this->artisan('posts:import', ['account' => 999999, 'platformId' => 'x'])
        ->assertFailed();
});

it('fails when the driver is disabled for rollout', function () {
    config()->set('import.enabled', []);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => 'x'])
        ->assertFailed();
});

it('imports for an app-owner account even when the driver is disabled for rollout', function () {
    config()->set('import.enabled', []);

    $owner = App\Models\User::factory()->appOwner()->create();
    $account = Account::factory()->threads()->for(App\Models\Space::factory()->for($owner))->create();

    fakeThreadsPost([
        'id' => 'own-1',
        'media_type' => 'TEXT_POST',
        'permalink' => 'https://threads.net/@me/post/own-1',
        'text' => 'owner post',
        'timestamp' => '2026-06-01T10:00:00+0000',
    ]);

    $this->artisan('posts:import', ['account' => $account->id, 'platformId' => 'own-1'])
        ->assertSuccessful();

    expect(Post::sole()->content)->toBe('owner post');
});
