<?php

use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\Media\PublishMediaPreparer;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

/**
 * Stands in for a copy an earlier publish resized, which is all the deletion
 * rules care about: where it sits, not what is in it.
 */
function fakeDerivativeOf(Media $media): string
{
    $path = PublishMediaPreparer::derivativeDirectory($media).'/a1b2c3d4e5.jpg';
    Storage::disk($media->disk)->put($path, fakeJpeg(640, 640));

    return $path;
}

function uploadToLibrary(Space $space, User $actor): array
{
    $sourcePath = "uploads/{$actor->id}/lib.jpg";
    Storage::disk('s3')->put($sourcePath, fakeJpeg(1080, 1080));
    $url = Storage::disk('s3')->url($sourcePath);

    return test()->actingAs($actor)
        ->postJson("/api/spaces/{$space->id}/media", [
            'url' => $url,
            'mime' => 'image/jpeg',
            'type' => 'image',
            'name' => 'holiday photo.jpg',
        ])
        ->assertCreated()
        ->json('data');
}

it('ingests an upload into the space library', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();

    $media = uploadToLibrary($space, $space->user);

    expect($media['type'])->toBe('image')
        ->and($media['name'])->toBe('holiday photo.jpg');
    $this->assertDatabaseHas('media', [
        'id' => $media['id'],
        'space_id' => $space->id,
        'post_id' => null,
        'user_id' => $space->user->id,
        'name' => 'holiday photo.jpg',
    ]);
});

it('lists library assets for the space but not post-attached media', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();
    $libraryAsset = Media::factory()->for($space->user)->create([
        'space_id' => $space->id,
        'post_id' => null,
    ]);
    Media::factory()->for($space->user)->create([
        'space_id' => $space->id,
        'post_id' => Post::factory()->create()->id,
    ]);

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/media")
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $libraryAsset->id);
});

it('lets another space member reuse a library asset without consuming it', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'instagram']);
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => ['create_posts'], 'joined_at' => now()]);

    $media = uploadToLibrary($space, $space->user);

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'instagram',
                'main' => [
                    'content' => 'Reusing library media',
                    'media' => [['url' => $media['url'], 'type' => 'image']],
                ],
            ]],
        ])
        ->assertCreated();

    $post = Post::where('content', 'Reusing library media')->first();
    expect($post->media)->toHaveCount(1);

    // The library asset is preserved (a replica is attached to the post instead).
    $this->assertDatabaseHas('media', [
        'id' => $media['id'],
        'space_id' => $space->id,
        'post_id' => null,
    ]);
    $libraryPath = Media::findOrFail($media['id'])->path;
    expect(Media::where('path', $libraryPath)->count())->toBe(2);
});

it('forbids non-members from listing the library', function () {
    $space = Space::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($other)
        ->getJson("/api/spaces/{$space->id}/media")
        ->assertForbidden();
});

it('forbids read-only members from listing the library', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    $this->actingAs($member)
        ->getJson("/api/spaces/{$space->id}/media")
        ->assertForbidden();
});

it('deletes a library asset, and the copies resized from it', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();
    $media = uploadToLibrary($space, $space->user);
    $row = Media::findOrFail($media['id']);
    $derivative = fakeDerivativeOf($row);

    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}/media/{$media['id']}")
        ->assertSuccessful();

    $this->assertDatabaseMissing('media', ['id' => $media['id']]);
    Storage::disk('s3')->assertMissing($row->path);
    Storage::disk('s3')->assertMissing($derivative);
});

/**
 * A photo attached to a post is one object under several rows: the library row
 * and a replica per post, sharing the upload and therefore sharing every copy
 * resized off it. Deleting the library row takes the row and nothing else —
 * a job holding a derivative URL would otherwise be publishing from a 404.
 */
it('leaves the object and its copies alone while a post replica points at them', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'instagram']);
    $media = uploadToLibrary($space, $space->user);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'instagram',
                'main' => [
                    'content' => 'Still going out',
                    'media' => [['url' => $media['url'], 'type' => 'image']],
                ],
            ]],
        ])
        ->assertCreated();

    $row = Media::findOrFail($media['id']);
    $derivative = fakeDerivativeOf($row);

    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}/media/{$media['id']}")
        ->assertSuccessful();

    $this->assertDatabaseMissing('media', ['id' => $media['id']]);
    Storage::disk('s3')->assertExists($row->path);
    Storage::disk('s3')->assertExists($derivative);
});

/**
 * Refused before a byte moves, so nobody spends twenty minutes pushing a file
 * that was never going to be usable. Taken on trust — the object is measured
 * again on ingest, which is what actually decides.
 */
it('refuses to sign an upload past the ceiling', function () {
    Storage::fake('s3');
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson('/api/media/sign', [
            'mime' => 'image/jpeg',
            'size' => 300 * 1024 * 1024,
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.size.0', fn (string $m) => str_contains($m, 'more than we accept'));
});

it('signs an upload within the ceiling, and one that declares no size at all', function () {
    Storage::fake('s3');
    $this->mock(\App\Services\Media\MediaSigner::class)
        ->shouldReceive('sign')
        ->twice()
        ->andReturn(['upload_url' => 'https://s3.test/put', 'url' => 'https://s3.test/o', 'path' => 'uploads/1/o.jpg', 'expires_at' => now()->toIso8601String()]);

    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson('/api/media/sign', ['mime' => 'image/jpeg', 'size' => 4 * 1024 * 1024])
        ->assertOk()
        ->assertJsonStructure(['upload_url', 'url', 'path']);

    /** Old clients send no size; they are still signed, and still measured on ingest. */
    $this->actingAs($space->user)
        ->postJson('/api/media/sign', ['mime' => 'image/jpeg'])
        ->assertOk();
});

/** The declared size is theirs to invent, so the measurement is what decides. */
it('refuses an object past the ceiling on ingest, and drops it', function () {
    Storage::fake('s3');
    config(['media.limits.upload.image' => 1024]);

    $space = Space::factory()->create();
    $sourcePath = "uploads/{$space->user->id}/huge.jpg";
    Storage::disk('s3')->put($sourcePath, str_repeat('x', 4096));

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/media", [
            'url' => Storage::disk('s3')->url($sourcePath),
            'mime' => 'image/jpeg',
            'type' => 'image',
        ])
        ->assertStatus(422);

    Storage::disk('s3')->assertMissing($sourcePath);
    expect(Media::count())->toBe(0);
});
