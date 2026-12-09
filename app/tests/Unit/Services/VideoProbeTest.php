<?php

use App\Services\Media\StringBytes;
use App\Services\Media\VideoProbe;

function probeVideo(string $bytes): ?array
{
    return (new VideoProbe)->probe(new StringBytes($bytes));
}

/**
 * An MP4 whose movie header carries the caller's own duration bytes, which is
 * the only way to write the unknown-duration sentinel and the version 1 header
 * that fakeMp4 cannot express.
 */
function mp4WithRawDuration(int $version, string $duration): string
{
    $header = $version === 1 ? "\x01".str_repeat("\0", 19) : str_repeat("\0", 12);
    $mvhd = mp4Box('mvhd', $header.pack('N', 1000).$duration.str_repeat("\0", 80));
    $trak = mp4Box('trak', mp4Box('tkhd', str_repeat("\0", 76).pack('N', 1080 << 16).pack('N', 1920 << 16)));

    return mp4Box('ftyp', 'isom'.str_repeat("\0", 8)).mp4Box('moov', $mvhd.$trak);
}

it('reads dimensions when moov precedes mdat', function () {
    expect(probeVideo(fakeMp4(1920, 1080)))
        ->toBe(['width' => 1920, 'height' => 1080, 'duration' => null]);
});

it('reads dimensions when moov trails mdat', function () {
    expect(probeVideo(fakeMp4(3180, 2160, moovFirst: false)))
        ->toBe(['width' => 3180, 'height' => 2160, 'duration' => null]);
});

it('reads the duration off the movie header', function () {
    expect(probeVideo(fakeMp4(1080, 1920, seconds: 12.5))['duration'])->toBe(12.5);
});

/**
 * Scaled against a timescale of 1000 the sentinel reads as 4294967 seconds, and
 * the media limits would refuse a clip that publishes fine. The dimensions are
 * measurable either way, so only the duration goes unknown.
 */
it('treats an unknown duration as unmeasured', function () {
    expect(probeVideo(mp4WithRawDuration(0, str_repeat("\xFF", 4))))
        ->toBe(['width' => 1080, 'height' => 1920, 'duration' => null]);
});

it('treats a 64-bit unknown duration as unmeasured', function () {
    expect(probeVideo(mp4WithRawDuration(1, str_repeat("\xFF", 8))))
        ->toBe(['width' => 1080, 'height' => 1920, 'duration' => null]);
});

it('reads a duration off a 64-bit movie header', function () {
    expect(probeVideo(mp4WithRawDuration(1, pack('J', 12500)))['duration'])->toBe(12.5);
});

it('picks the widest track', function () {
    $trak = fn (int $w, int $h) => mp4Box('trak', mp4Box('tkhd', str_repeat("\0", 76).pack('N', $w << 16).pack('N', $h << 16)));
    $bytes = mp4Box('ftyp', 'isom'.str_repeat("\0", 8)).mp4Box('moov', $trak(640, 480).$trak(1280, 720));

    expect(probeVideo($bytes))->toBe(['width' => 1280, 'height' => 720, 'duration' => null]);
});

it('returns null for unparseable content', function () {
    expect(probeVideo('not a video at all'))->toBeNull();
});

it('returns null when no moov atom exists', function () {
    $bytes = mp4Box('ftyp', 'isom'.str_repeat("\0", 8)).mp4Box('mdat', str_repeat('x', 64));

    expect(probeVideo($bytes))->toBeNull();
});

/**
 * Anything not exported with faststart keeps its moov behind the media data.
 * Walking that by reading would pull the whole object back out of storage; the
 * probe steps over it by offset instead, which is the difference between a few
 * KB and the entire video.
 */
it('steps over the media data rather than reading it', function () {
    $bytes = mp4Box('ftyp', 'isom'.str_repeat("\0", 8))
        .mp4Box('mdat', str_repeat('x', 4 * 1024 * 1024))
        .mp4Box('moov', mp4Box('trak', mp4Box('tkhd', str_repeat("\0", 76).pack('N', 1920 << 16).pack('N', 1080 << 16))));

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

    expect((new VideoProbe)->probe($source))
        ->toBe(['width' => 1920, 'height' => 1080, 'duration' => null])
        ->and($source->bytesRead)->toBeLessThan(1024);
});
