<?php

use App\Services\Media\ImageResizer;
use Illuminate\Support\Facades\Log;
use Intervention\Image\Laravel\Facades\Image;

it('leaves an image that already fits alone', function () {
    $bytes = jpegOf(800, 600);

    expect((new ImageResizer)->fit($bytes, 5 * 1024 * 1024, 1440))->toBeNull();
});

/**
 * Instagram takes JPEG and nothing else, so a PNG within both limits still has
 * to be re-encoded. Nothing about the file says so — only the caller knows.
 */
it('re-encodes an image that already fits when it is asked to', function () {
    $png = Image::create(1024, 1024)->fill('#4488cc')->toPng()->toString();

    $fitted = (new ImageResizer)->fit($png, 8 * 1024 * 1024, 1440, force: true);

    expect($fitted)->not->toBeNull()
        ->and($fitted['width'])->toBe(1024)
        ->and($fitted['height'])->toBe(1024)
        ->and($fitted['contents'])->toStartWith("\xFF\xD8\xFF");
});

/**
 * JPEG has no alpha channel and the encoder blends onto white. Worth pinning
 * rather than discovering: for a logo on transparency this is what publishes,
 * and the alternative on Instagram is a refused container.
 */
it('lands transparency on white rather than black', function () {
    $transparent = Image::create(20, 20)->toPng()->toString();

    $fitted = (new ImageResizer)->fit($transparent, 8 * 1024 * 1024, 1440, force: true);

    expect(Image::read($fitted['contents'])->pickColor(10, 10)->toHex())->toBe('ffffff');
});

it('scales an over-wide image down to the target width', function () {
    $fitted = (new ImageResizer)->fit(jpegOf(3000, 2000), 5 * 1024 * 1024, 1440);

    expect($fitted['width'])->toBe(1440)
        ->and($fitted['height'])->toBe(960);
});

it('keeps the aspect ratio when it scales', function () {
    $fitted = (new ImageResizer)->fit(jpegOf(4283, 6425), 5 * 1024 * 1024, 1440);

    expect($fitted['width'] / $fitted['height'])
        ->toBeGreaterThan(0.66)
        ->toBeLessThan(0.67);
});

it('leaves an image inside the pixel budget alone', function () {
    expect((new ImageResizer)->fit(jpegOf(3000, 2000), 5 * 1024 * 1024, null, 10_000_000))->toBeNull();
});

it('scales a frame over the pixel budget under it', function () {
    $fitted = (new ImageResizer)->fit(jpegOf(3000, 2000), 5 * 1024 * 1024, null, 1_000_000);

    expect($fitted['width'] * $fitted['height'])->toBeLessThanOrEqual(1_000_000)
        ->and($fitted['width'] / $fitted['height'])->toBeGreaterThan(1.49)
        ->and($fitted['width'] / $fitted['height'])->toBeLessThan(1.51);
});

/**
 * The reason a pixel budget is not a width cap. The same 1 MP budget is 1224px
 * wide on this portrait frame and 1500 on the landscape one above, so a width
 * standing in for it would have to pick one and be wrong about the other.
 */
it('meets a pixel budget without assuming a shape', function () {
    $fitted = (new ImageResizer)->fit(jpegOf(2000, 3000), 5 * 1024 * 1024, null, 1_000_000);

    expect($fitted['width'] * $fitted['height'])->toBeLessThanOrEqual(1_000_000)
        ->and($fitted['height'])->toBeGreaterThan($fitted['width']);
});

it('takes the tighter of a width cap and a pixel budget', function () {
    $narrow = (new ImageResizer)->fit(jpegOf(3000, 2000), 5 * 1024 * 1024, 800, 1_000_000);

    expect($narrow['width'])->toBe(800);
});

/**
 * Scaling to a width is not the same as landing under a weight — a detailed
 * photo can still be over the limit at 1440px, which is where a scheduler that
 * only resizes dimensions hands the network a file it refuses.
 */
it('keeps shrinking until the file is under the weight limit', function () {
    $original = jpegOf(4000, 3000);
    $target = (int) (strlen($original) / 4);

    $fitted = (new ImageResizer)->fit($original, $target);

    expect(strlen($fitted['contents']))->toBeLessThanOrEqual($target);
});

/**
 * 500 bytes is under what a baseline JPEG spends on its own tables, so the
 * shrinking cannot get there from any image at any size and runs its passes
 * out. Handing back the encode regardless is how an oversized derivative gets
 * cached and re-offered to a network that already refused it.
 */
it('gives up rather than return an encode still over the limit', function () {
    Log::spy();

    expect((new ImageResizer)->fit(jpegOf(800, 600), 500))->toBeNull();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context) => str_contains($message, 'could not fit')
            && $context['max_bytes'] === 500
            && $context['encoded_bytes'] > 500)
        ->once();
});

it('fits an image that is heavy but not wide', function () {
    $original = jpegOf(1200, 1200);

    $fitted = (new ImageResizer)->fit($original, (int) (strlen($original) / 2), 1440);

    expect($fitted)->not->toBeNull()
        ->and(strlen($fitted['contents']))->toBeLessThan(strlen($original));
});

/**
 * The upload keeps its EXIF and the probe reports a rotated photo by its
 * displayed dimensions. Re-encoding drops the tag, so the rotation has to land
 * in the pixels or the published copy comes out sideways.
 */
it('bakes an EXIF quarter turn into the pixels', function () {
    $upright = Image::create(400, 200)->fill('#4488cc')->toJpeg()->toString();
    $rotated = substr($upright, 0, 2).exifApp1(orientation: 6).substr($upright, 2);

    $fitted = (new ImageResizer)->fit($rotated, 10 * 1024 * 1024, 100);

    expect($fitted['width'])->toBe(100)
        ->and($fitted['height'])->toBe(200);
});

/**
 * Stored 1000x3000, displayed 3000x1000 — the pair the probe records and the
 * preparer judges against. The cap has to land on the displayed width, or the
 * width read here says 1000, calls it narrow enough to leave alone, and
 * publishes past the network's ceiling.
 *
 * The driver's auto-orientation goes off first, and the manager built from that
 * config with it, so the rotation is the resizer's to deal with. Left on, the
 * decoder turns the pixels before the class ever sees them and this passes
 * whether or not the class handles EXIF at all.
 */
it('caps a rotated image on the width it is displayed at', function () {
    config(['image.options.autoOrientation' => false]);
    app()->forgetInstance('image');

    $upright = jpegOf(1000, 3000);
    $rotated = substr($upright, 0, 2).exifApp1(orientation: 6).substr($upright, 2);

    $fitted = (new ImageResizer)->fit($rotated, 10 * 1024 * 1024, 1440);

    expect($fitted)->not->toBeNull()
        ->and($fitted['width'])->toBe(1440);

    $published = Image::read($fitted['contents']);

    expect($published->width())->toBe(1440)
        ->and($published->height())->toBe(480);
});
