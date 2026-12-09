<?php

use App\Enums\MediaType;
use App\Models\Space;
use App\Models\User;
use App\Services\Media\MediaResolver;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');
});

/**
 * A post's attachments, resolved the way the write paths resolve them.
 *
 * These tests used to call a flat `resolve()` that no controller had used for
 * some time, and which could not name the network its ceilings were judged
 * against — so a 170-second video bound for YouTube was refused against the
 * 140-second global. `resolveItems()` is what PostCreator and the API actually
 * call, and it takes the social.
 *
 * @param  array<int, array<string, mixed>>  $items
 * @return \Illuminate\Support\Collection<int, \App\Models\Media>
 */
function attachMedia(array $items, User $user, ?Space $space = null, ?string $social = null): Illuminate\Support\Collection
{
    $resolved = app(MediaResolver::class)->resolveItems([
        ['social' => $social, 'main' => ['media' => $items]],
    ], $user, $space);

    return collect($resolved[0]['main']);
}

it('creates a Media row from a uploaded URL', function () {
    $user = User::factory()->create();
    $sourcePath = "uploads/{$user->id}/abc.jpg";
    Storage::disk('s3')->put($sourcePath, fakeJpeg(1080, 1080));

    $url = Storage::disk('s3')->url($sourcePath);
    $media = attachMedia([
        ['url' => $url, 'type' => 'image', 'mime' => 'image/jpeg'],
    ], $user)->first();

    expect($media->user_id)->toBe($user->id)
        ->and($media->type)->toBe(MediaType::Image)
        ->and($media->path)->toStartWith('media/')
        ->and($media->width)->toBe(1080)
        ->and($media->height)->toBe(1080);

    Storage::disk('s3')->assertMissing($sourcePath);
    Storage::disk('s3')->assertExists($media->path);
});

it('persists the original filename when provided and leaves it null otherwise', function () {
    $user = User::factory()->create();
    Storage::disk('s3')->put("uploads/{$user->id}/named.jpg", fakeJpeg(800, 600));
    Storage::disk('s3')->put("uploads/{$user->id}/unnamed.jpg", fakeJpeg(800, 600));

    $resolved = attachMedia([
        ['url' => Storage::disk('s3')->url("uploads/{$user->id}/named.jpg"), 'type' => 'image', 'name' => 'vacation photo.jpg'],
        ['url' => Storage::disk('s3')->url("uploads/{$user->id}/unnamed.jpg"), 'type' => 'image'],
    ], $user);

    expect($resolved[0]->name)->toBe('vacation photo.jpg')
        ->and($resolved[1]->name)->toBeNull();
});

it('stores a probed video duration alongside its dimensions', function () {
    $user = User::factory()->create();
    $sourcePath = "uploads/{$user->id}/clip.mp4";
    Storage::disk('s3')->put($sourcePath, fakeMp4(1080, 1920, seconds: 8.5));

    $url = Storage::disk('s3')->url($sourcePath);
    $media = attachMedia([
        ['url' => $url, 'type' => 'video', 'mime' => 'video/mp4'],
    ], $user)->first();

    expect($media->metadata['duration'])->toBe(8.5);
});

it('files an image it cannot measure, and refuses to attach it', function () {
    $user = User::factory()->create();
    $sourcePath = "uploads/{$user->id}/broken.jpg";
    Storage::disk('s3')->put($sourcePath, 'not really a jpeg');
    $space = \App\Models\Space::factory()->for($user)->create();

    $url = Storage::disk('s3')->url($sourcePath);
    $media = app(MediaResolver::class)->ingest(['url' => $url, 'mime' => 'image/jpeg'], $user, $space);

    expect($media->width)->toBe(0);
    Storage::disk('s3')->assertExists($media->path);

    expect(fn () => attachMedia([['url' => $media->url]], $user))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'could not be read as an image');
});

it('stores probed dimensions for uploaded videos', function () {
    $user = User::factory()->create();
    $sourcePath = "uploads/{$user->id}/clip.mp4";
    Storage::disk('s3')->put($sourcePath, fakeMp4(1920, 1080, moovFirst: false));

    $url = Storage::disk('s3')->url($sourcePath);
    $media = attachMedia([
        ['url' => $url, 'type' => 'video', 'mime' => 'video/mp4'],
    ], $user)->first();

    expect($media->type)->toBe(MediaType::Video)
        ->and($media->width)->toBe(1920)
        ->and($media->height)->toBe(1080);
});

/**
 * The refusal is the attachment's, not the upload's. Filing it anyway is what
 * leaves the user something to look at and delete: nothing sweeps `uploads/`,
 * and the composer only ever holds the signed upload URL.
 */
it('files a video wider than the limit, and refuses to attach it', function () {
    $user = User::factory()->create();
    $space = \App\Models\Space::factory()->for($user)->create();
    $sourcePath = "uploads/{$user->id}/wide.mp4";
    Storage::disk('s3')->put($sourcePath, fakeMp4(3180, 2160));

    $url = Storage::disk('s3')->url($sourcePath);

    expect(fn () => attachMedia([
        ['url' => $url, 'type' => 'video', 'mime' => 'video/mp4'],
    ], $user, $space))->toThrow(\Illuminate\Validation\ValidationException::class, '3180px wide');

    $media = \App\Models\Media::query()->sole();

    expect($media->space_id)->toBe($space->id)
        ->and($media->post_id)->toBeNull();
    Storage::disk('s3')->assertMissing($sourcePath);
    Storage::disk('s3')->assertExists($media->path);
});

/**
 * The refusal comes from the collection check, so the item that survives it is
 * filed too — a retry after swapping the offender out has a library asset to
 * reach for rather than a spent upload URL.
 */
it('files every upload in a cluster item before refusing the one that cannot publish', function () {
    $user = User::factory()->create();
    $space = \App\Models\Space::factory()->for($user)->create();
    Storage::disk('s3')->put("uploads/{$user->id}/good.jpg", fakeJpeg(1080, 1080));
    Storage::disk('s3')->put("uploads/{$user->id}/wide.mp4", fakeMp4(3180, 2160));

    $items = [['main' => ['media' => [
        ['url' => Storage::disk('s3')->url("uploads/{$user->id}/good.jpg"), 'type' => 'image'],
        ['url' => Storage::disk('s3')->url("uploads/{$user->id}/wide.mp4"), 'type' => 'video', 'mime' => 'video/mp4'],
    ]]]];

    expect(fn () => app(MediaResolver::class)->resolveItems($items, $user, $space))
        ->toThrow(\Illuminate\Validation\ValidationException::class, '3180px wide');

    expect($space->media()->whereNull('post_id')->pluck('path')->all())
        ->toContain('media/good.jpg', 'media/wide.mp4');
    Storage::disk('s3')->assertMissing("uploads/{$user->id}/good.jpg");
    Storage::disk('s3')->assertMissing("uploads/{$user->id}/wide.mp4");
});

/**
 * The same promise as the test above, across items rather than within one.
 *
 * Every ceiling is judged after the whole payload is resolved, because
 * resolving is what ingests an upload — moves the object into `media/` and
 * gives it a row. Judging item by item meant a refusal on the first account
 * threw before the second account's upload was ever ingested, leaving it under
 * `uploads/` with no row: invisible in the library the refusal tells the writer
 * to go and fix, and swept a week later by `media:prune-objects`.
 */
it('files a later item\'s upload even when an earlier item is refused', function () {
    $user = User::factory()->create();
    $space = \App\Models\Space::factory()->for($user)->create();
    Storage::disk('s3')->put("uploads/{$user->id}/long.mp4", fakeMp4(1080, 1920, seconds: 150));
    Storage::disk('s3')->put("uploads/{$user->id}/later.jpg", fakeJpeg(1080, 1080));

    /** 150 seconds busts X's 140-second ceiling and clears YouTube's raised one. */
    $items = [
        ['social' => 'x', 'main' => ['media' => [
            ['url' => Storage::disk('s3')->url("uploads/{$user->id}/long.mp4"), 'type' => 'video'],
        ]]],
        ['social' => 'youtube', 'main' => ['media' => [
            ['url' => Storage::disk('s3')->url("uploads/{$user->id}/later.jpg"), 'type' => 'image'],
        ]]],
    ];

    expect(fn () => app(MediaResolver::class)->resolveItems($items, $user, $space))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'runs 150s');

    expect($space->media()->whereNull('post_id')->pluck('path')->all())
        ->toContain('media/long.mp4', 'media/later.jpg');
    Storage::disk('s3')->assertMissing("uploads/{$user->id}/later.jpg");
});

it('files an over-limit upload picked straight into the library', function () {
    $user = User::factory()->create();
    $space = \App\Models\Space::factory()->for($user)->create();
    $sourcePath = "uploads/{$user->id}/wide.mp4";
    Storage::disk('s3')->put($sourcePath, fakeMp4(3180, 2160));

    $media = app(MediaResolver::class)->ingest([
        'url' => Storage::disk('s3')->url($sourcePath), 'type' => 'video', 'mime' => 'video/mp4',
    ], $user, $space);

    expect($media->width)->toBe(3180);
    Storage::disk('s3')->assertExists($media->path);
});

/**
 * The ceilings are per network, so a resolve that cannot name one judges every
 * attachment against the strict global — the 140-second cap that belongs to X.
 * A three-minute Short is exactly what that used to refuse.
 */
it('judges a video against the ceiling of the network it is going to', function () {
    $user = User::factory()->create();
    $sourcePath = "uploads/{$user->id}/short.mp4";
    Storage::disk('s3')->put($sourcePath, fakeMp4(1080, 1920, seconds: 170));

    $url = Storage::disk('s3')->url($sourcePath);
    $item = [['url' => $url, 'type' => 'video', 'mime' => 'video/mp4']];

    expect(attachMedia($item, $user, null, 'youtube')->first()->metadata['duration'])->toEqual(170);

    expect(fn () => attachMedia($item, $user, null, 'x'))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('keeps unparseable videos lenient', function () {
    $user = User::factory()->create();
    $sourcePath = "uploads/{$user->id}/odd.mp4";
    Storage::disk('s3')->put($sourcePath, 'not a real container');

    $url = Storage::disk('s3')->url($sourcePath);
    $media = attachMedia([
        ['url' => $url, 'type' => 'video', 'mime' => 'video/mp4'],
    ], $user)->first();

    expect($media->width)->toBe(0)->and($media->height)->toBe(0);
});

it('rejects URLs outside the configured bucket', function () {
    $user = User::factory()->create();

    expect(fn () => attachMedia([
        ['url' => 'https://other-bucket.r2.dev/uploads/'.$user->id.'/x.jpg', 'type' => 'image'],
    ], $user))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('rejects URLs outside the user prefix', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $url = Storage::disk('s3')->url("uploads/{$other->id}/x.jpg");

    expect(fn () => attachMedia([
        ['url' => $url, 'type' => 'image'],
    ], $user))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('rejects URLs whose object does not exist', function () {
    $user = User::factory()->create();
    $url = Storage::disk('s3')->url("uploads/{$user->id}/missing.jpg");

    expect(fn () => attachMedia([
        ['url' => $url, 'type' => 'image'],
    ], $user))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('refuses to attach an object exceeding the size cap', function () {
    config(['media.limits.image.max_bytes' => 16]);

    $user = User::factory()->create();
    $sourcePath = "uploads/{$user->id}/huge.jpg";
    Storage::disk('s3')->put($sourcePath, fakeJpeg(100, 100));

    $url = Storage::disk('s3')->url($sourcePath);

    expect(fn () => attachMedia([
        ['url' => $url, 'type' => 'image'],
    ], $user))->toThrow(\Illuminate\Validation\ValidationException::class, 'the maximum is');

    expect(\App\Models\Media::query()->sole()->path)->toBe('media/huge.jpg');
    Storage::disk('s3')->assertMissing($sourcePath);
});

it('reuses existing Media rows for media/ paths the user owns', function () {
    $user = User::factory()->create();
    $existing = \App\Models\Media::factory()->for($user)->create([
        'path' => 'media/existing.jpg',
        'disk' => 's3',
    ]);
    $url = Storage::disk('s3')->url($existing->path);

    $resolved = attachMedia([
        ['url' => $url, 'type' => 'image'],
    ], $user)->first();

    expect($resolved->id)->toBe($existing->id);
});

it('rejects existing media owned by another user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $existing = \App\Models\Media::factory()->for($other)->create([
        'path' => 'media/existing.jpg',
        'disk' => 's3',
    ]);
    $url = Storage::disk('s3')->url($existing->path);

    expect(fn () => attachMedia([
        ['url' => $url, 'type' => 'image'],
    ], $user))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('dedupes identical URLs across cluster items via resolveItems', function () {
    $user = User::factory()->create();
    $sourcePath = "uploads/{$user->id}/shared.jpg";
    Storage::disk('s3')->put($sourcePath, fakePng(600, 600));

    $url = Storage::disk('s3')->url($sourcePath);

    $items = [
        ['main' => ['media' => [['url' => $url, 'type' => 'image']]]],
        ['main' => ['media' => [['url' => $url, 'type' => 'image']]]],
    ];

    $resolved = app(MediaResolver::class)->resolveItems($items, $user);

    expect($resolved[0]['main'][0]->id)->toBe($resolved[1]['main'][0]->id);
});

/**
 * The limits are per network, so the same file has to be judged once for each
 * network it is going to — and only once. A video on the parent and on a reply,
 * across several accounts, used to be measured once per occurrence.
 */
it('judges a shared video once per network rather than once per occurrence', function () {
    $user = User::factory()->create();
    $sourcePath = "uploads/{$user->id}/short.mp4";
    Storage::disk('s3')->put($sourcePath, fakeMp4(1080, 1920, seconds: 150));
    $url = Storage::disk('s3')->url($sourcePath);

    $media = [['url' => $url, 'type' => 'video']];

    /** 150 seconds clears YouTube's raised ceiling and busts X's 140. */
    $items = [
        ['social' => 'youtube', 'main' => ['media' => $media], 'children' => [['media' => $media]]],
        ['social' => 'youtube', 'main' => ['media' => $media]],
    ];

    $resolved = app(MediaResolver::class)->resolveItems($items, $user);

    expect($resolved[1]['main'][0]->id)->toBe($resolved[0]['main'][0]->id);

    expect(fn () => app(MediaResolver::class)->resolveItems([
        ['social' => 'youtube', 'main' => ['media' => $media]],
        ['social' => 'x', 'main' => ['media' => $media]],
    ], $user))->toThrow(\Illuminate\Validation\ValidationException::class);
});

/**
 * Anything filed before ingest measured images carries a zero, which the limits
 * read as an unreadable file. Attaching one repairs it rather than refusing it.
 */
it('measures library media that was never measured, on attach', function () {
    $user = User::factory()->create();
    Storage::disk('s3')->put('media/legacy.jpg', fakeJpeg(1200, 800));
    $existing = \App\Models\Media::factory()->for($user)->create([
        'path' => 'media/legacy.jpg',
        'disk' => 's3',
        'width' => 0,
        'height' => 0,
    ]);

    $resolved = attachMedia([
        ['url' => Storage::disk('s3')->url($existing->path), 'type' => 'image'],
    ], $user)->first();

    expect($resolved->width)->toBe(1200)
        ->and($existing->fresh()->height)->toBe(800);
});

it('refuses upload paths that traverse out of the user prefix and leaves the target alone', function () {
    config(['media.limits.image.max_bytes' => 16]);

    $user = User::factory()->create();
    Storage::disk('s3')->put('logos/victim.png', str_repeat('x', 4096));

    $url = Storage::disk('s3')->url('')."uploads/{$user->id}/../../logos/victim.png";

    expect(fn () => attachMedia([
        ['url' => $url, 'type' => 'image'],
    ], $user))->toThrow(\Illuminate\Validation\ValidationException::class, 'does not belong to the current user');

    Storage::disk('s3')->assertExists('logos/victim.png');
    expect(\App\Models\Media::count())->toBe(0);
});
