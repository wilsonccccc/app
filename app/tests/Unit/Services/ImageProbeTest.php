<?php

use App\Services\Media\ImageProbe;
use App\Services\Media\StringBytes;

function probeImage(string $bytes): ?array
{
    return (new ImageProbe)->probe(new StringBytes($bytes));
}

it('reads PNG dimensions', function () {
    expect(probeImage(fakePng(1080, 1350)))->toBe(['width' => 1080, 'height' => 1350]);
});

it('reads WebP dimensions', function () {
    expect(probeImage(fakeWebp(2400, 1600)))->toBe(['width' => 2400, 'height' => 1600]);
});

it('reads JPEG dimensions', function () {
    expect(probeImage(fakeJpeg(1920, 1080)))->toBe(['width' => 1920, 'height' => 1080]);
});

it('reads a JPEG frame header sitting behind other segments', function () {
    $comment = "\xFF\xFE".pack('n', 1026).str_repeat('x', 1024);
    $bytes = "\xFF\xD8".$comment.substr(fakeJpeg(800, 600), 2);

    expect(probeImage($bytes))->toBe(['width' => 800, 'height' => 600]);
});

/**
 * A portrait photo off a phone is stored landscape with a quarter turn in EXIF.
 * Reporting the stored numbers would judge it against the wrong axis, which is
 * exactly the file the width limit exists to catch.
 */
it('transposes dimensions for a rotated JPEG', function () {
    expect(probeImage(fakeJpeg(4000, 3000, orientation: 6)))
        ->toBe(['width' => 3000, 'height' => 4000]);
});

it('leaves dimensions alone for an upright JPEG carrying EXIF', function () {
    expect(probeImage(fakeJpeg(4000, 3000, orientation: 1)))
        ->toBe(['width' => 4000, 'height' => 3000]);
});

it('returns null for content that is not an image', function () {
    expect(probeImage('not an image at all'))->toBeNull();
});

it('returns null for a truncated header', function () {
    expect(probeImage(substr(fakePng(100, 100), 0, 12)))->toBeNull();
});

/**
 * The whole point of probing by range: a 40MP photo has to cost the same as a
 * thumbnail, or the check is more expensive than the upload it guards.
 */
it('reads a fraction of a large file', function () {
    $bytes = fakePng(6000, 4000).str_repeat('x', 4 * 1024 * 1024);

    $source = new class($bytes) extends StringBytes
    {
        public int $bytesRead = 0;

        public function read(int $offset, int $length): string
        {
            $read = parent::read($offset, $length);
            $this->bytesRead += strlen($read);

            return $read;
        }
    };

    expect((new ImageProbe)->probe($source))->toBe(['width' => 6000, 'height' => 4000])
        ->and($source->bytesRead)->toBeLessThanOrEqual(65536);
});
