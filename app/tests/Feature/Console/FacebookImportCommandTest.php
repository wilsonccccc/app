<?php

use App\Enums\MediaType;
use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\Post;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->account = Account::factory()->facebook()->create();
});

function fakeFacebookPost(array $payload): void
{
    Http::fake([
        'graph.facebook.com/v22.0/*' => Http::response($payload),
    ]);
}

it('imports a photo post as published with the message as content', function () {
    fakeFacebookPost([
        'id' => '111_222',
        'message' => 'Hello page',
        'permalink_url' => 'https://facebook.com/111/posts/222',
        'created_time' => '2026-06-01T10:00:00+0000',
        'status_type' => 'added_photos',
        'attachments' => ['data' => [[
            'media_type' => 'photo',
            'type' => 'photo',
            'media' => ['image' => ['src' => 'https://scontent.fbcdn.net/photo.jpg', 'width' => 720, 'height' => 720]],
            'target' => ['id' => 'photo-1', 'url' => 'https://facebook.com/photo-1'],
        ]]],
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => '111_222'])
        ->assertSuccessful();

    $post = Post::sole();

    expect($post->status)->toBe(PostStatus::Published)
        ->and($post->content)->toBe('Hello page')
        ->and($post->metadata['platform_id'])->toBe('111_222')
        ->and($post->metadata['permalink'])->toBe('https://facebook.com/111/posts/222')
        ->and($post->metadata)->toHaveKey('imported_at')
        ->and($post->published_at->toIso8601String())->toBe('2026-06-01T10:00:00+00:00')
        ->and($post->user_id)->toBe($this->account->space->user_id);

    $media = $post->media->sole();

    expect($media->type)->toBe(MediaType::Image)
        ->and($media->path)->toBeNull()
        ->and($media->metadata['source_id'])->toBe('photo-1')
        ->and($media->url)->toBe('https://scontent.fbcdn.net/photo.jpg');
});

it('imports a video post using the media source url', function () {
    fakeFacebookPost([
        'id' => '111_333',
        'message' => 'Watch this',
        'permalink_url' => 'https://facebook.com/111/videos/333',
        'created_time' => '2026-06-01T10:00:00+0000',
        'status_type' => 'added_video',
        'attachments' => ['data' => [[
            'media_type' => 'video',
            'type' => 'video_inline',
            'media' => [
                'image' => ['src' => 'https://scontent.fbcdn.net/thumb.jpg'],
                'source' => 'https://video.fbcdn.net/video.mp4',
            ],
            'target' => ['id' => 'video-1', 'url' => 'https://facebook.com/video-1'],
        ]]],
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => '111_333'])
        ->assertSuccessful();

    $media = Post::sole()->media->sole();

    expect($media->type)->toBe(MediaType::Video)
        ->and($media->url)->toBe('https://video.fbcdn.net/video.mp4');
});

it('imports a multi-photo album preserving media order via subattachments', function () {
    fakeFacebookPost([
        'id' => '111_444',
        'message' => 'Album',
        'permalink_url' => 'https://facebook.com/111/posts/444',
        'created_time' => '2026-06-01T10:00:00+0000',
        'status_type' => 'added_photos',
        'attachments' => ['data' => [[
            'media_type' => 'album',
            'type' => 'album',
            'target' => ['id' => 'album-1', 'url' => 'https://facebook.com/album-1'],
            'subattachments' => ['data' => [
                [
                    'type' => 'photo',
                    'media' => ['image' => ['src' => 'https://scontent.fbcdn.net/a.jpg']],
                    'target' => ['id' => 'sub-a', 'url' => 'https://facebook.com/sub-a'],
                ],
                [
                    'type' => 'video_inline',
                    'media' => ['image' => ['src' => 'https://scontent.fbcdn.net/b-thumb.jpg'], 'source' => 'https://video.fbcdn.net/b.mp4'],
                    'target' => ['id' => 'sub-b', 'url' => 'https://facebook.com/sub-b'],
                ],
            ]],
        ]]],
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => '111_444'])
        ->assertSuccessful();

    $media = Post::sole()->media;

    expect($media)->toHaveCount(2)
        ->and($media[0]->metadata['source_id'])->toBe('sub-a')
        ->and($media[0]->type)->toBe(MediaType::Image)
        ->and($media[1]->metadata['source_id'])->toBe('sub-b')
        ->and($media[1]->type)->toBe(MediaType::Video);
});

it('imports a message-less photo post with an empty content', function () {
    fakeFacebookPost([
        'id' => '111_555',
        'permalink_url' => 'https://facebook.com/111/posts/555',
        'created_time' => '2026-06-01T10:00:00+0000',
        'status_type' => 'added_photos',
        'attachments' => ['data' => [[
            'media_type' => 'photo',
            'type' => 'photo',
            'media' => ['image' => ['src' => 'https://scontent.fbcdn.net/photo.jpg']],
            'target' => ['id' => 'photo-1', 'url' => 'https://facebook.com/photo-1'],
        ]]],
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => '111_555'])
        ->assertSuccessful();

    expect(Post::sole()->content)->toBe('');
});

it('imports a link post as text-only, ignoring the preview thumbnail', function () {
    fakeFacebookPost([
        'id' => '111_666',
        'message' => 'Check this out',
        'permalink_url' => 'https://facebook.com/111/posts/666',
        'created_time' => '2026-06-01T10:00:00+0000',
        'status_type' => 'mobile_status_update',
        'attachments' => ['data' => [[
            'media_type' => 'link',
            'type' => 'share',
            'media' => ['image' => ['src' => 'https://scontent.fbcdn.net/link-preview.jpg']],
            'target' => ['id' => 'link-1', 'url' => 'https://example.com'],
        ]]],
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => '111_666'])
        ->assertSuccessful();

    $post = Post::sole();

    expect($post->content)->toBe('Check this out')
        ->and($post->media)->toHaveCount(0);
});

it('skips a shared post', function () {
    fakeFacebookPost([
        'id' => '111_777',
        'message' => 'Sharing this',
        'permalink_url' => 'https://facebook.com/111/posts/777',
        'created_time' => '2026-06-01T10:00:00+0000',
        'status_type' => 'shared_story',
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => '111_777'])
        ->assertSuccessful();

    expect(Post::count())->toBe(0);
});

it('drops a video whose source url is unavailable but still imports the post', function () {
    fakeFacebookPost([
        'id' => '111_888',
        'message' => 'Crossposted video',
        'permalink_url' => 'https://facebook.com/111/posts/888',
        'created_time' => '2026-06-01T10:00:00+0000',
        'status_type' => 'added_video',
        'attachments' => ['data' => [[
            'media_type' => 'video',
            'type' => 'video_inline',
            'media' => ['image' => ['src' => 'https://scontent.fbcdn.net/thumb.jpg']],
            'target' => ['id' => 'video-1', 'url' => 'https://facebook.com/video-1'],
        ]]],
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => '111_888'])
        ->assertSuccessful();

    $post = Post::sole();

    expect($post->content)->toBe('Crossposted video')
        ->and($post->media)->toHaveCount(0);
});

it('is idempotent and refreshes the media url on re-import', function () {
    $payload = fn (string $src) => [
        'id' => '111_222',
        'message' => 'Hello page',
        'permalink_url' => 'https://facebook.com/111/posts/222',
        'created_time' => '2026-06-01T10:00:00+0000',
        'status_type' => 'added_photos',
        'attachments' => ['data' => [[
            'media_type' => 'photo',
            'type' => 'photo',
            'media' => ['image' => ['src' => $src]],
            'target' => ['id' => 'photo-1', 'url' => 'https://facebook.com/photo-1'],
        ]]],
    ];

    Http::fake([
        'graph.facebook.com/v22.0/*' => Http::sequence()
            ->push($payload('https://scontent.fbcdn.net/old.jpg'))
            ->push($payload('https://scontent.fbcdn.net/fresh.jpg')),
    ]);

    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => '111_222'])->assertSuccessful();
    $this->artisan('posts:import', ['account' => $this->account->id, 'platformId' => '111_222'])->assertSuccessful();

    expect(Post::count())->toBe(1)
        ->and(Post::sole()->media->sole()->url)->toBe('https://scontent.fbcdn.net/fresh.jpg');
});
