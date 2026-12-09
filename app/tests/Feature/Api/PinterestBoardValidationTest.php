<?php

use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Queue::fake();
    Storage::fake('s3');
    $this->space = Space::factory()->create();
    $this->account = Account::factory()->for($this->space)->create(['social' => 'pinterest']);
    $path = "uploads/{$this->space->user->id}/pin.jpg";
    Storage::disk('s3')->put($path, fakeJpeg(1080, 1080));
    $this->payload = [
        'space_id' => $this->space->id,
        'at' => now()->addHour()->getTimestampMs(),
        'items' => [[
            'account_id' => $this->account->id,
            'social' => 'pinterest',
            'main' => [
                'content' => 'A new pin',
                'media' => [['url' => Storage::disk('s3')->url($path), 'type' => 'image']],
            ],
        ]],
    ];
    $this->actingAs($this->space->user);
});

it('rejects missing or empty pinterest boards before creating or queuing posts', function (array $fields) {
    $this->payload['items'][0] += $fields;

    $this->postJson("/api/spaces/{$this->space->id}/posts", $this->payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.metadata.board_id' => 'A Pinterest post needs a board ID.']);

    expect($this->account->posts()->count())->toBe(0);
    Queue::assertNotPushed(PublishPost::class);
})->with([
    'missing metadata' => [[]],
    'null metadata' => [['metadata' => null]],
    'empty metadata' => [['metadata' => []]],
    'missing board' => [['metadata' => ['title' => 'A pin']]],
    'null board' => [['metadata' => ['board_id' => null]]],
    'empty board' => [['metadata' => ['board_id' => '']]],
    'whitespace board' => [['metadata' => ['board_id' => '   ']]],
]);

it('schedules a pinterest post with its board id', function () {
    $this->payload['items'][0]['metadata'] = ['board_id' => '123456789'];

    $this->postJson("/api/spaces/{$this->space->id}/posts", $this->payload)->assertSuccessful();

    expect($this->account->posts()->sole()->metadata['board_id'])->toBe('123456789')
        ->and($this->account->posts()->sole()->status)->toBe(PostStatus::Scheduled);
});

it('requires the board only on the pinterest item in a mixed batch', function () {
    $threads = Account::factory()->for($this->space)->create(['social' => 'threads']);
    array_unshift($this->payload['items'], [
        'account_id' => $threads->id,
        'social' => 'threads',
        'main' => ['content' => 'A thread'],
    ]);

    $this->postJson("/api/spaces/{$this->space->id}/posts", $this->payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.1.metadata.board_id')
        ->assertJsonMissingValidationErrors('items.0.metadata.board_id');

    expect(Post::query()->count())->toBe(0);

    $this->payload['items'][1]['metadata'] = ['board_id' => '123456789'];
    $this->postJson("/api/spaces/{$this->space->id}/posts", $this->payload)->assertSuccessful();
    expect(Post::query()->count())->toBe(2);
});

it('prevents an update from clearing a pinterest board', function (mixed $metadata) {
    $post = Post::factory()->for($this->space->user)->for($this->account)->create([
        'metadata' => ['board_id' => '123456789'],
    ]);

    $this->putJson("/api/spaces/{$this->space->id}/posts/{$post->id}", ['metadata' => $metadata])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['metadata.board_id' => 'A Pinterest post needs a board ID.']);

    expect($post->fresh()->metadata['board_id'])->toBe('123456789');
})->with([[null], [[]], [['title' => 'A pin']], [['board_id' => '']], [['board_id' => null]], [['board_id' => '   ']]]);

it('allows rescheduling and changing the board on an existing pinterest post', function () {
    $post = Post::factory()->for($this->space->user)->for($this->account)->create([
        'metadata' => ['board_id' => '123456789'],
    ]);

    $this->putJson("/api/spaces/{$this->space->id}/posts/{$post->id}", ['at' => now()->addDay()->getTimestampMs()])
        ->assertSuccessful();
    expect($post->fresh()->metadata['board_id'])->toBe('123456789');

    $this->putJson("/api/spaces/{$this->space->id}/posts/{$post->id}", ['metadata' => ['board_id' => '987654321']])
        ->assertSuccessful();
    expect($post->fresh()->metadata['board_id'])->toBe('987654321');
});
