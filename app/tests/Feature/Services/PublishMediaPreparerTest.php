<?php

use App\Models\Media;
use App\Services\Media\ImageResizer;
use App\Services\Media\PublishMediaPreparer;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Exceptions\DecoderException;
use Intervention\Image\Laravel\Facades\Image;

beforeEach(function () {
    Storage::fake('s3');

    /** The table as shipped, kept for the one test that is about that table. */
    $this->networks = config('media.publish');

    /** Small enough that a test fixture genuinely trips them. */
    config([
        'media.publish.x' => ['max_bytes' => 2000, 'max_width' => null],
        'media.publish.linkedin' => ['max_bytes' => 5 * 1024 * 1024, 'max_width' => null],
        'media.publish.threads' => ['max_bytes' => 5 * 1024 * 1024, 'max_width' => 100],
    ]);
});

function storedImage(int $width = 1200, int $height = 900): Media
{
    $bytes = jpegOf($width, $height);
    $path = 'media/photo.jpg';
    Storage::disk('s3')->put($path, $bytes);

    return Media::factory()->create([
        'path' => $path,
        'disk' => 's3',
        'mime' => 'image/jpeg',
        'width' => $width,
        'height' => $height,
        'size' => strlen($bytes),
    ]);
}

/**
 * A PNG, because the derivative is always JPEG and a JPEG original would let a
 * copy that never touched its mime pass for a correct one.
 */
function storedPng(int $width = 1200, int $height = 900): Media
{
    $bytes = Image::create($width, $height)->fill('#4488cc')->toPng()->toString();
    $path = 'media/photo.png';
    Storage::disk('s3')->put($path, $bytes);

    return Media::factory()->create([
        'path' => $path,
        'disk' => 's3',
        'mime' => 'image/png',
        'width' => $width,
        'height' => $height,
        'size' => strlen($bytes),
    ]);
}

/**
 * A WebP, which is on the upload list and on neither Meta surface's.
 */
function storedWebp(int $width = 1200, int $height = 900): Media
{
    $bytes = Image::create($width, $height)->fill('#4488cc')->toWebp()->toString();
    $path = 'media/photo.webp';
    Storage::disk('s3')->put($path, $bytes);

    return Media::factory()->create([
        'path' => $path,
        'disk' => 's3',
        'mime' => 'image/webp',
        'width' => $width,
        'height' => $height,
        'size' => strlen($bytes),
    ]);
}

it('publishes the original when it already fits the network', function () {
    $media = storedImage();

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'linkedin');

    expect($prepared->first()->path)->toBe($media->path);
});

it('publishes a resized copy when the original is too heavy for the network', function () {
    $media = storedImage();

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'x')->first();

    expect($prepared->path)->not->toBe($media->path)
        ->and(Storage::disk('s3')->size($prepared->path))->toBeLessThanOrEqual(2000);
});

/**
 * The whole reason this happens at publish rather than at upload: the same
 * photo goes out shrunk to the network that cannot take it and untouched to
 * the one that can.
 */
it('fits the same image differently per network', function () {
    $media = storedImage();
    $preparer = app(PublishMediaPreparer::class);

    $forX = $preparer->prepare(collect([$media]), 'x')->first();
    $forLinkedIn = $preparer->prepare(collect([$media]), 'linkedin')->first();

    expect($forX->path)->not->toBe($media->path)
        ->and($forLinkedIn->path)->toBe($media->path);
});

it('leaves the library original untouched', function () {
    $media = storedImage();
    $originalSize = $media->size;

    app(PublishMediaPreparer::class)->prepare(collect([$media]), 'x');

    expect($media->fresh()->path)->toBe('media/photo.jpg')
        ->and($media->fresh()->size)->toBe($originalSize)
        ->and($media->fresh()->width)->toBe(1200);
    Storage::disk('s3')->assertExists('media/photo.jpg');
});

it('reuses a derivative it already made', function () {
    $media = storedImage();
    $preparer = app(PublishMediaPreparer::class);

    $first = $preparer->prepare(collect([$media]), 'x')->first();
    $stamp = Storage::disk('s3')->lastModified($first->path);

    $second = $preparer->prepare(collect([$media]), 'x')->first();

    expect($second->path)->toBe($first->path)
        ->and(Storage::disk('s3')->lastModified($second->path))->toBe($stamp);
});

/**
 * Attaching a photo to a post replicates the row, so one photo going out to
 * seven accounts reaches this class as seven rows with seven ids over a single
 * upload. Keyed by the row, each would decode and resize the same bytes into a
 * directory of its own — seven passes on the worker for seven identical
 * objects. The resizer is told it will be called once, because that is the
 * whole claim.
 */
it('shares one derivative between the rows that point at the same upload', function () {
    $upload = storedImage();
    $replica = $upload->replicate(['id']);
    $replica->save();

    $resizer = Mockery::mock(ImageResizer::class);
    $resizer->shouldReceive('fit')->once()->andReturn([
        'contents' => jpegOf(200, 150),
        'width' => 200,
        'height' => 150,
    ]);
    app()->instance(ImageResizer::class, $resizer);

    $preparer = app(PublishMediaPreparer::class);

    $first = $preparer->prepare(collect([$upload]), 'x')->first();
    $second = $preparer->prepare(collect([$replica]), 'x')->first();

    expect($replica->id)->not->toBe($upload->id)
        ->and($second->path)->toBe($first->path)
        ->and(Storage::disk('s3')->allFiles('media/derivatives'))->toBe([$first->path]);
});

it('shares matching derivatives across networks while keeping TikTok dimensions separate', function () {
    config(['media.publish' => $this->networks]);

    $media = storedImage(3000, 2000);
    $media->size = 9 * 1024 * 1024;

    $resizer = Mockery::mock(ImageResizer::class);
    $resizer->shouldReceive('fit')->times(3)->andReturn([
        'contents' => jpegOf(1440, 960),
        'width' => 1440,
        'height' => 960,
    ]);
    app()->instance(ImageResizer::class, $resizer);

    $preparer = app(PublishMediaPreparer::class);
    $sentTo = fn (string $social): string => $preparer->prepare(collect([$media]), $social)->first()->path;

    expect($sentTo('instagram'))->toBe($sentTo('threads'))
        ->and($sentTo('x'))->toBe($sentTo('linkedin'))
        ->and($sentTo('x'))->not->toBe($sentTo('instagram'))
        ->and($sentTo('facebook'))->toBe($media->path)
        ->and($sentTo('pinterest'))->toBe($media->path)
        ->and($sentTo('tiktok'))->not->toBe($media->path)
        ->and($sentTo('tiktok'))->not->toBe($sentTo('instagram'))
        ->and(Storage::disk('s3')->allFiles('media/derivatives'))->toHaveCount(3);
});

/**
 * LinkedIn caps the whole frame rather than an axis — 36,152,320 pixels — and
 * that number used to be the upload limit, which turned one network's rule
 * into a refusal for every network. Here it is what it always was: a resize.
 */
it('shrinks an image to a network that caps the whole frame', function () {
    config(['media.publish.linkedin' => ['max_bytes' => 5 * 1024 * 1024, 'max_width' => null, 'max_pixels' => 500_000]]);

    $media = storedImage(1200, 900);

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'linkedin')->first();

    expect($prepared->width * $prepared->height)->toBeLessThanOrEqual(500_000)
        ->and($prepared->width / $prepared->height)->toBeGreaterThan(1.32)
        ->and($prepared->width / $prepared->height)->toBeLessThan(1.34);
});

/**
 * A frame cap that does not bind must not cost a copy. X and LinkedIn ask for
 * the same 5 MB, so keying the derivative on a number that changed nothing
 * would decode the same photo twice to write the same file twice.
 */
it('still shares a copy with X while the frame cap does not bind', function () {
    config([
        'media.publish.x' => ['max_bytes' => 2000, 'max_width' => null],
        'media.publish.linkedin' => ['max_bytes' => 2000, 'max_width' => null, 'max_pixels' => 500_000],
    ]);

    $preparer = app(PublishMediaPreparer::class);
    $inside = storedImage(600, 600);

    expect($preparer->prepare(collect([$inside]), 'x')->first()->path)
        ->toBe($preparer->prepare(collect([$inside]), 'linkedin')->first()->path)
        ->and(Storage::disk('s3')->allFiles('media/derivatives'))->toHaveCount(1);
});

it('parts from X once the frame cap does bind', function () {
    config([
        'media.publish.x' => ['max_bytes' => 2000, 'max_width' => null],
        'media.publish.linkedin' => ['max_bytes' => 2000, 'max_width' => null, 'max_pixels' => 500_000],
    ]);

    $preparer = app(PublishMediaPreparer::class);
    $over = storedImage(1200, 900);

    expect($preparer->prepare(collect([$over]), 'x')->first()->path)
        ->not->toBe($preparer->prepare(collect([$over]), 'linkedin')->first()->path)
        ->and(Storage::disk('s3')->allFiles('media/derivatives'))->toHaveCount(2);
});

it('narrows an image to a network that caps width', function () {
    $media = storedImage();

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'threads')->first();

    $fitted = getimagesizefromstring(Storage::disk('s3')->get($prepared->path));

    expect($fitted[0])->toBe(100);
});

/**
 * The case big images hid. A 1024px PNG is inside Instagram's 8 MB and its
 * 1440px, so nothing rewrote it, and Meta — which documents JPEG as the only
 * format it supports — refused the container. It is also what most image
 * generators emit by default, so it is the AI workflow that hit it.
 *
 * Against the shipped table rather than the stand-in the rest of this file
 * resizes over, because the format rule is a claim about that table.
 */
it('converts an image for a network that takes no other format, though it fits', function () {
    config(['media.publish' => $this->networks]);

    $media = storedPng(1024, 1024);

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'instagram')->first();

    expect($prepared->path)->not->toBe($media->path)
        ->and($prepared->mime)->toBe('image/jpeg')
        ->and($prepared->width)->toBe(1024)
        ->and($prepared->height)->toBe(1024)
        ->and(Storage::disk('s3')->get($prepared->path))->toStartWith("\xFF\xD8\xFF");
});

it('leaves a PNG alone for a network that takes PNG', function () {
    config(['media.publish' => $this->networks]);

    $media = storedPng(1024, 1024);

    expect(app(PublishMediaPreparer::class)->prepare(collect([$media]), 'threads')->first()->path)
        ->toBe($media->path);
});

/**
 * Threads documents JPEG and PNG, so this is not Instagram's rule alone, and
 * what it catches is the third format we accept on upload.
 */
it('converts a WebP for a network that documents JPEG and PNG', function () {
    config(['media.publish' => $this->networks]);

    $media = storedWebp(1024, 1024);

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'threads')->first();

    expect($prepared->path)->not->toBe($media->path)
        ->and($prepared->mime)->toBe('image/jpeg');
});

/**
 * TikTok refuses a PNG out of band: the init call answers 200 with a publish
 * id, and only the status poll reports file_format_check_failed while it pulls
 * the file. Unlisted, it converted nothing and every PNG photo post failed.
 */
it('converts a PNG for TikTok, which takes only JPEG and WebP', function () {
    config(['media.publish' => $this->networks]);

    $media = storedPng(1024, 1024);

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'tiktok')->first();

    expect($prepared->path)->not->toBe($media->path)
        ->and($prepared->mime)->toBe('image/jpeg')
        ->and(Storage::disk('s3')->get($prepared->path))->toStartWith("\xFF\xD8\xFF");
});

it('leaves a WebP alone for TikTok, which takes it', function () {
    config(['media.publish' => $this->networks]);

    $media = storedWebp(1024, 1024);

    expect(app(PublishMediaPreparer::class)->prepare(collect([$media]), 'tiktok')->first()->path)
        ->toBe($media->path);
});

/**
 * Converting costs a decode and an encode on the worker and buys nothing for a
 * file the network already takes.
 */
it('converts nothing for a file the network takes as it is', function () {
    config(['media.publish' => $this->networks]);

    $media = storedImage(1024, 1024);

    expect(app(PublishMediaPreparer::class)->prepare(collect([$media]), 'instagram')->first()->path)
        ->toBe($media->path)
        ->and(Storage::disk('s3')->allFiles('media/derivatives'))->toBeEmpty();
});

/**
 * LinkedIn uploads the bytes under the mime the Media reports, so a copy still
 * describing the upload would PUT JPEG bytes as a PNG.
 */
it('describes the derivative it points at, not the original', function () {
    $media = storedPng();

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'threads')->first();

    expect($prepared->mime)->toBe('image/jpeg')
        ->and($prepared->width)->toBe(100)
        ->and($prepared->height)->toBe(75)
        ->and($prepared->size)->toBe(Storage::disk('s3')->size($prepared->path));
});

/**
 * The cached branch never saw the resize, so it has to read the derivative
 * back. Overwriting the cache with a differently sized image is what tells the
 * two apart: a copy describing what a fresh resize would have produced reports
 * 100x75, one describing the object on the disk reports 64x48.
 */
it('describes a cached derivative by reading it off the disk', function () {
    $media = storedPng();
    $preparer = app(PublishMediaPreparer::class);

    $path = $preparer->prepare(collect([$media]), 'threads')->first()->path;
    Storage::disk('s3')->put($path, jpegOf(64, 48));

    $prepared = $preparer->prepare(collect([$media]), 'threads')->first();

    expect($prepared->path)->toBe($path)
        ->and($prepared->mime)->toBe('image/jpeg')
        ->and($prepared->width)->toBe(64)
        ->and($prepared->height)->toBe(48)
        ->and($prepared->size)->toBe(Storage::disk('s3')->size($path));
});

/**
 * Re-describing the copy is only safe because it is a copy — the row, and the
 * instance it was handed, still describe the PNG that was uploaded.
 */
it('re-describes the copy without touching the row it came from', function () {
    $media = storedPng();
    $uploadedSize = $media->size;

    app(PublishMediaPreparer::class)->prepare(collect([$media]), 'threads');

    expect($media->mime)->toBe('image/png')
        ->and($media->width)->toBe(1200);

    expect($media->fresh())
        ->path->toBe('media/photo.png')
        ->mime->toBe('image/png')
        ->width->toBe(1200)
        ->height->toBe(900)
        ->size->toBe($uploadedSize);
});

/**
 * A CMYK JPEG, an animated WebP, a 16-bit PNG: files the probe measures happily
 * and the limits wave through, and GD then refuses. Losing the post over a copy
 * it never needed is the worse outcome, so the upload goes out and the network
 * says whether it takes it.
 */
it('publishes the original when the decoder refuses the image', function () {
    $media = storedPng();

    $resizer = Mockery::mock(ImageResizer::class);
    $resizer->shouldReceive('fit')->andThrow(new DecoderException('Unable to decode input'));
    app()->instance(ImageResizer::class, $resizer);

    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $message === 'Publish resize failed, publishing the original'
            && $context['media_id'] === $media->id
            && $context['path'] === 'media/photo.png'
            && $context['max_width'] === 100
            && str_contains($context['reason'], 'Unable to decode input'));

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'threads')->first();

    expect($prepared->path)->toBe('media/photo.png')
        ->and($prepared->mime)->toBe('image/png')
        ->and($prepared->width)->toBe(1200)
        ->and($prepared->size)->toBe($media->size)
        ->and(Storage::disk('s3')->allFiles(PublishMediaPreparer::derivativeDirectory($media)))->toBeEmpty();
});

/**
 * The other half of that boundary, in the shape it actually arrives in: the
 * disks are configured not to throw, so a refused write answers `false` rather
 * than raising. Reading that as a write is not a decoder problem to publish
 * around — it would hand the driver a copy pointing at an object nobody wrote,
 * so it goes up and the job retries.
 */
it('lets a disk that refuses the derivative fail the job', function () {
    $media = storedPng();
    $bytes = Storage::disk('s3')->get('media/photo.png');

    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('exists')->andReturn(false);
    $disk->shouldReceive('get')->andReturn($bytes);
    $disk->shouldReceive('put')->andReturn(false);
    Storage::set('s3', $disk);

    expect(fn () => app(PublishMediaPreparer::class)->prepare(collect([$media]), 'threads'))
        ->toThrow(RuntimeException::class, 'Could not write the resized image to the [s3] disk.');
});

/**
 * The read is the same boundary from the other side, and it lands elsewhere: a
 * disk that will not hand over the original has taken nothing away, since the
 * upload is still where the networks look for it. Never reaching a write is
 * what makes that safe — the mock would refuse a `put` it was never told to
 * expect.
 */
it('publishes the original when the disk will not hand over the upload', function () {
    $media = storedPng();

    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('exists')->andReturn(false);
    $disk->shouldReceive('get')->andReturnNull();
    Storage::set('s3', $disk);

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'threads')->first();

    expect($prepared->path)->toBe('media/photo.png')
        ->and($prepared->mime)->toBe('image/png')
        ->and($prepared->width)->toBe(1200);
});

it('leaves video alone, having no way to transcode it', function () {
    $media = Media::factory()->video()->create([
        'path' => 'media/clip.mp4',
        'disk' => 's3',
        'size' => 400 * 1024 * 1024,
    ]);

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'x');

    expect($prepared->first()->path)->toBe('media/clip.mp4');
});

it('leaves media alone for a network with no target on file', function () {
    $media = storedImage();

    $prepared = app(PublishMediaPreparer::class)->prepare(collect([$media]), 'mastodon');

    expect($prepared->first()->path)->toBe($media->path);
});

it('fits oversized TikTok photos without changing the original', function (string $format, int $width, int $height, int $expectedWidth, int $expectedHeight) {
    $media = $format === 'webp' ? storedWebp($width, $height) : storedImage($width, $height);
    $original = Storage::disk('s3')->get($media->path);
    $preparer = app(PublishMediaPreparer::class);

    $prepared = $preparer->prepare(collect([$media]), 'tiktok')->first();
    $image = Image::read(Storage::disk('s3')->get($prepared->path));

    expect($prepared->path)->not->toBe($media->path)
        ->and($image->width())->toBe($expectedWidth)
        ->and($image->height())->toBe($expectedHeight)
        ->and($prepared->size)->toBeLessThanOrEqual(20 * 1024 * 1024)
        ->and(Storage::disk('s3')->get($media->path))->toBe($original)
        ->and($media->fresh()->width)->toBe($width)
        ->and($preparer->prepare(collect([$media]), 'tiktok')->first()->path)->toBe($prepared->path);
})->with([
    'landscape JPEG' => ['jpeg', 2160, 1440, 1080, 720],
    'portrait JPEG below width cap' => ['jpeg', 900, 1800, 540, 1080],
    'square JPEG' => ['jpeg', 2160, 2160, 1080, 1080],
    'portrait WebP' => ['webp', 1440, 2160, 720, 1080],
]);

it('keeps a TikTok photo at the dimension boundary unchanged', function () {
    $media = storedImage(1080, 1080);

    expect(app(PublishMediaPreparer::class)->prepare(collect([$media]), 'tiktok')->first())
        ->toBe($media);
});

it('does not reuse a derivative made before a height cap was added', function () {
    $media = storedPng(900, 1800);
    $preparer = app(PublishMediaPreparer::class);
    config(['media.publish.tiktok.max_height' => null]);

    $old = $preparer->prepare(collect([$media]), 'tiktok')->first();
    config(['media.publish.tiktok.max_height' => 1080]);
    $new = $preparer->prepare(collect([$media]), 'tiktok')->first();

    expect($new->path)->not->toBe($old->path)
        ->and($new->height)->toBe(1080);
});
