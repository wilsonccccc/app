<?php

use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Models\Space;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

dataset('media-required platforms', ['instagram', 'tiktok', 'pinterest']);

beforeEach(function () {
    Queue::fake();
    Storage::fake('s3');
    $this->space = Space::factory()->create();
    $path = "uploads/{$this->space->user->id}/photo.jpg";
    Storage::disk('s3')->put($path, fakeJpeg(1080, 1080));
    $this->image = ['url' => Storage::disk('s3')->url($path), 'type' => 'image'];
    $this->actingAs($this->space->user);
});

function requiredMediaPayload(Account $account): array
{
    return [
        'space_id' => $account->space_id,
        'at' => now()->addHour()->getTimestampMs(),
        'items' => [[
            'account_id' => $account->id,
            'social' => $account->social,
            'main' => ['content' => 'A new post'],
            ...($account->social === 'pinterest' ? ['metadata' => ['board_id' => '123456789']] : []),
        ]],
    ];
}

it('rejects missing attachments before creating or queuing posts', function (string $social, array $fields, bool $immediate) {
    $account = Account::factory()->for($this->space)->create(['social' => $social]);
    $payload = requiredMediaPayload($account);
    $payload['items'][0]['main'] += $fields;
    if ($immediate) {
        unset($payload['at']);
    }

    $this->postJson("/api/spaces/{$this->space->id}/posts", $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.main.media' => 'This '.ucfirst($social).' post needs at least one image or video.']);

    expect(Post::query()->count())->toBe(0);
    Queue::assertNotPushed(PublishPost::class);
})->with('media-required platforms')->with([
    'missing' => [[]],
    'null' => [['media' => null]],
    'empty' => [['media' => []]],
])->with([true, false]);

it('schedules posts with an image or video', function (string $social, string $type) {
    $account = Account::factory()->for($this->space)->create(['social' => $social]);
    $payload = requiredMediaPayload($account);
    $attachment = $this->image;
    if ($type === 'video') {
        $path = "uploads/{$this->space->user->id}/clip.mp4";
        Storage::disk('s3')->put($path, fakeMp4(1080, 1920, seconds: 30));
        $attachment = ['url' => Storage::disk('s3')->url($path), 'type' => 'video'];
        if ($social === 'pinterest') {
            $payload['items'][0]['metadata']['cover_image_url'] = 'https://example.com/cover.jpg';
        }
    }
    $payload['items'][0]['main']['media'] = [$attachment];

    $this->postJson("/api/spaces/{$this->space->id}/posts", $payload)->assertSuccessful();

    $post = $account->posts()->sole();
    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->media()->sole()->type->value)->toBe($type);
})->with('media-required platforms')->with(['image', 'video']);

it('requires media only for the media-required item in a mixed batch', function (string $social) {
    $account = Account::factory()->for($this->space)->create(['social' => $social]);
    $payload = requiredMediaPayload($account);
    $threads = Account::factory()->for($this->space)->create(['social' => 'threads']);
    array_unshift($payload['items'], [
        'account_id' => $threads->id,
        'social' => 'threads',
        'main' => ['content' => 'Text only'],
    ]);

    $this->postJson("/api/spaces/{$this->space->id}/posts", $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.1.main.media')
        ->assertJsonMissingValidationErrors('items.0.main.media');
    expect(Post::query()->count())->toBe(0);
    Queue::assertNotPushed(PublishPost::class);

    $payload['items'][1]['main']['media'] = [$this->image];
    $this->postJson("/api/spaces/{$this->space->id}/posts", $payload)->assertSuccessful();
    expect($threads->posts()->sole()->content)->toBe('Text only')
        ->and($account->posts()->sole()->media()->count())->toBe(1);
})->with('media-required platforms');

it('prevents clearing required attachments', function (string $social, mixed $media) {
    $account = Account::factory()->for($this->space)->create(['social' => $social]);
    $post = Post::factory()->for($this->space->user)->for($account)->create();
    $attachment = Media::factory()->for($post)->for($this->space->user)->create();
    $name = ['instagram' => 'An Instagram', 'tiktok' => 'A TikTok', 'pinterest' => 'A Pinterest'][$social];

    $this->putJson("/api/spaces/{$this->space->id}/posts/{$post->id}", ['media' => $media])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['media' => $name.' post needs at least one image or video.']);

    expect($post->media()->sole()->id)->toBe($attachment->id);
})->with('media-required platforms')->with([[null], [[]]]);

it('allows partial edits and replacement attachments', function (string $social) {
    $account = Account::factory()->for($this->space)->create(['social' => $social]);
    $post = Post::factory()->for($this->space->user)->for($account)->create();
    $attachment = Media::factory()->for($post)->for($this->space->user)->create();

    $this->putJson("/api/spaces/{$this->space->id}/posts/{$post->id}", [
        'at' => now()->addDay()->getTimestampMs(),
        'content' => 'Updated post',
    ])->assertSuccessful();
    expect($post->media()->sole()->id)->toBe($attachment->id)
        ->and($post->fresh()->content)->toBe('Updated post');

    $this->putJson("/api/spaces/{$this->space->id}/posts/{$post->id}", ['media' => [$this->image]])
        ->assertSuccessful();
    expect($post->media()->sole()->path)->toBe('media/photo.jpg');
})->with('media-required platforms');

it('still allows clearing media on a text-capable platform', function () {
    $threads = Account::factory()->for($this->space)->create(['social' => 'threads']);
    $post = Post::factory()->for($this->space->user)->for($threads)->create();
    Media::factory()->for($post)->for($this->space->user)->create();

    $this->putJson("/api/spaces/{$this->space->id}/posts/{$post->id}", ['media' => []])->assertSuccessful();
    expect($post->media()->count())->toBe(0);
});
