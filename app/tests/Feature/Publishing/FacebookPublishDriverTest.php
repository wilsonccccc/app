<?php

use App\Enums\MediaType;
use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Services\Publishing\Drivers\FacebookPublishDriver;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->account = Account::factory()->facebook()->create();
    $this->driver = new FacebookPublishDriver;
});

it('publishes text-only post', function () {
    Http::fake([
        'graph.facebook.com/v22.0/*/feed' => Http::response(['id' => 'fb-post-1']),
        'graph.facebook.com/v22.0/fb-post-1*' => Http::response(['permalink_url' => 'https://facebook.com/post/1']),
    ]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Hello Facebook',
        'media' => collect(),
    ]);

    expect($result['id'])->toBe('fb-post-1')
        ->and($result['permalink'])->toBe('https://facebook.com/post/1');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/feed')
        && $request->data()['message'] === 'Hello Facebook'
    );
});

it('publishes single image post using post_id from response', function () {
    Http::fake([
        'graph.facebook.com/v22.0/*/photos' => Http::response(['id' => 'fb-photo-1', 'post_id' => 'page_photo-1']),
        'graph.facebook.com/v22.0/page_photo-1*' => Http::response(['permalink_url' => 'https://facebook.com/photo/1']),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Photo post',
        'media' => collect([$media]),
    ]);

    expect($result['id'])->toBe('page_photo-1')
        ->and($result['permalink'])->toBe('https://facebook.com/photo/1');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/photos')
        && $request->data()['message'] === 'Photo post'
    );
});

it('publishes multi-image post', function () {
    Http::fake([
        'graph.facebook.com/v22.0/*/photos' => Http::sequence()
            ->push(['id' => 'unpublished-1'])
            ->push(['id' => 'unpublished-2']),
        'graph.facebook.com/v22.0/*/feed' => Http::response(['id' => 'fb-multi-1']),
        'graph.facebook.com/v22.0/fb-multi-1*' => Http::response(['permalink_url' => 'https://facebook.com/multi/1']),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media1 = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image, 'order' => 0]);
    $media2 = Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image, 'order' => 1]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Multi photo',
        'media' => collect([$media1, $media2]),
    ]);

    expect($result['id'])->toBe('fb-multi-1')
        ->and($result['permalink'])->toBe('https://facebook.com/multi/1');

    // Verify unpublished photo uploads
    Http::assertSent(fn ($request) => str_contains($request->url(), '/photos')
        && ($request->data()['published'] ?? null) === 'false'
    );

    // Verify feed post with attached_media
    Http::assertSent(fn ($request) => str_contains($request->url(), '/feed')
        && isset($request->data()['attached_media[0]'])
    );
});

it('publishes video post and stores the post id, not the video id', function () {
    Http::fake([
        'graph.facebook.com/v22.0/*/videos' => Http::response(['id' => 'fb-video-1']),
        'graph.facebook.com/v22.0/fb-video-1*' => Http::response([
            'post_id' => 'page-1_post-9',
            'permalink_url' => 'https://facebook.com/video/1',
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Video post',
        'media' => collect([$media]),
    ]);

    // The /videos edge answers with a video node. Analytics addresses whatever
    // is stored here as a post — /{video}/insights answers no post_* metric and
    // `shares` is not a field on it — so the video id must not survive.
    expect($result['id'])->toBe('page-1_post-9')
        ->and($result['permalink'])->toBe('https://facebook.com/video/1');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/videos')
        && $request->data()['description'] === 'Video post'
    );

    Http::assertSent(fn ($request) => str_contains(urldecode($request->url()), 'fields=post_id,permalink_url'));
});

it('restores the page prefix when the video node answers a bare post id', function () {
    $this->account->update(['sid' => '702546486271301']);

    Http::fake([
        'graph.facebook.com/v22.0/*/videos' => Http::response(['id' => 'fb-video-3']),
        'graph.facebook.com/v22.0/fb-video-3*' => Http::response([
            'post_id' => '122188635182903739',
            'permalink_url' => 'https://facebook.com/video/3',
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Bare post id',
        'media' => collect([$media]),
    ]);

    // Graph will not read the bare half of a post id — it answers "(#12)
    // singular statuses API is deprecated" — so storing it silently breaks the
    // first comment, comment sync and analytics for the post.
    expect($result['id'])->toBe('702546486271301_122188635182903739');
});

it('absolutizes the site-relative permalink a video node answers', function () {
    Http::fake([
        'graph.facebook.com/v22.0/*/videos' => Http::response(['id' => 'fb-video-4']),
        'graph.facebook.com/v22.0/fb-video-4*' => Http::response([
            'post_id' => 'page-1_post-4',
            'permalink_url' => '/reel/1052878411006366/',
        ]),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Reel',
        'media' => collect([$media]),
    ]);

    // Stored verbatim and rendered straight into an href, so a relative one
    // opens zilfu.app/reel/{id}/ instead of the post.
    expect($result['permalink'])->toBe('https://www.facebook.com/reel/1052878411006366/');
});

it('keeps the video id when a still-transcoding video reports no post id', function () {
    Http::fake([
        'graph.facebook.com/v22.0/*/videos' => Http::response(['id' => 'fb-video-2']),
        'graph.facebook.com/v22.0/fb-video-2*' => Http::response(['permalink_url' => 'https://facebook.com/video/2']),
    ]);

    $post = Post::factory()->create(['account_id' => $this->account->id]);
    $media = Media::factory()->video()->create(['post_id' => $post->id]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Still processing',
        'media' => collect([$media]),
    ]);

    // An addressable id beats none; posts:repair-facebook-ids sweeps these up.
    expect($result['id'])->toBe('fb-video-2')
        ->and($result['permalink'])->toBe('https://facebook.com/video/2');
});

it('succeeds even when permalink fetch fails', function () {
    Http::fake([
        'graph.facebook.com/v22.0/*/feed' => Http::response(['id' => 'fb-post-2']),
        'graph.facebook.com/v22.0/fb-post-2*' => Http::response(['error' => 'not found'], 400),
    ]);

    $result = $this->driver->publish($this->account, [
        'content' => 'Post without permalink',
        'media' => collect(),
    ]);

    expect($result['id'])->toBe('fb-post-2')
        ->and($result['permalink'])->toBeNull();
});
