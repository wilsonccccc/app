<?php

use App\Enums\MediaType;
use App\Services\Media\MediaMeasurer;
use App\Services\Media\RemoteBytes;
use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter as S3FlysystemAdapter;
use League\Flysystem\Filesystem;
use Psr\Http\Message\RequestInterface;

/**
 * A disk serving $bytes over a real S3 client with only its transport stubbed.
 *
 * `Storage::fake('s3')` is a local adapter exposing no `getClient()`, so a
 * suite built on it only ever exercises RemoteBytes' stream fallback — never
 * the ranged GET that runs in production. Keeping the client, the Flysystem
 * adapter and the Laravel disk in place and replacing the wire underneath them
 * puts that branch under test: the Range header asserted here is the one the
 * SDK would have put on the request.
 *
 * Every call lands in $log as ['name', 'bucket', 'key', 'range', 'bytes'], so
 * a test can say both what was asked for and how much came back.
 */
function s3DiskServing(string $bytes, ?array &$log, bool $rangedReadsFail = false, string $root = ''): AwsS3V3Adapter
{
    $log = [];
    $bucket = config('filesystems.disks.s3.bucket');

    $handler = function (CommandInterface $command, RequestInterface $request) use ($bytes, &$log, $rangedReadsFail) {
        $range = $request->getHeaderLine('Range');
        $call = [
            'name' => $command->getName(),
            'bucket' => $command['Bucket'],
            'key' => $command['Key'],
            'range' => $range,
            'bytes' => 0,
        ];

        if ($command->getName() === 'HeadObject') {
            $log[] = $call;

            return Create::promiseFor(new Result(['ContentLength' => strlen($bytes)]));
        }

        if ($range !== '' && $rangedReadsFail) {
            $log[] = $call;

            return Create::rejectionFor(new S3Exception('Ranged reads unavailable', $command));
        }

        $body = preg_match('/^bytes=(\d+)-(\d+)$/', $range, $window) === 1
            ? substr($bytes, (int) $window[1], (int) $window[2] - (int) $window[1] + 1)
            : $bytes;

        $log[] = [...$call, 'bytes' => strlen($body)];

        return Create::promiseFor(new Result([
            'Body' => Utils::streamFor($body),
            'ContentLength' => strlen($body),
        ]));
    };

    $client = new S3Client([
        'region' => 'us-east-1',
        'version' => 'latest',
        'credentials' => ['key' => 'test', 'secret' => 'test'],
        'handler' => $handler,
    ]);

    $adapter = new S3FlysystemAdapter($client, $bucket, $root);

    return new AwsS3V3Adapter(
        new Filesystem($adapter),
        $adapter,
        ['bucket' => $bucket, 'root' => $root],
        $client,
    );
}

/**
 * @param  array<int, array{name: string, bucket: string, key: string, range: string, bytes: int}>  $log
 * @return array<int, array{name: string, bucket: string, key: string, range: string, bytes: int}>
 */
function objectReads(array $log): array
{
    return array_values(array_filter($log, fn (array $call) => $call['name'] === 'GetObject'));
}

/**
 * @param  array<int, array{name: string, bucket: string, key: string, range: string, bytes: int}>  $log
 */
function bytesTransferred(array $log): int
{
    return array_sum(array_column($log, 'bytes'));
}

it('reads a header out of a large object with a ranged GET', function () {
    $bytes = fakePng(6000, 4000).str_repeat('x', 4 * 1024 * 1024);
    $disk = s3DiskServing($bytes, $log);

    $head = (new RemoteBytes($disk, 'media/large.png'))->read(0, 32);

    expect($head)->toBe(substr($bytes, 0, 32))
        ->and(objectReads($log))->toHaveCount(1)
        ->and(objectReads($log)[0]['range'])->toBe('bytes=0-65535')
        ->and(objectReads($log)[0]['bytes'])->toBe(65536);
});

/**
 * The client is addressed directly rather than through Flysystem, so the key
 * has to be the one the disk stores under — a disk root belongs in it, and the
 * bucket has to be the configured one and not a default.
 */
it('addresses the stored key on the configured bucket', function () {
    $disk = s3DiskServing(fakePng(100, 100), $log, root: 'tenant-a');

    (new RemoteBytes($disk, 'media/small.png'))->read(0, 8);

    expect(objectReads($log)[0]['bucket'])->toBe(config('filesystems.disks.s3.bucket'))
        ->and(objectReads($log)[0]['key'])->toBe('tenant-a/media/small.png');
});

/**
 * Walking a handful of adjacent header fields is the normal shape of a probe,
 * and it has to cost one request rather than one per field.
 */
it('serves adjacent reads out of the chunk it already fetched', function () {
    $bytes = fakePng(1200, 800).str_repeat('x', 1024 * 1024);
    $source = new RemoteBytes(s3DiskServing($bytes, $log), 'media/adjacent.png');

    $source->read(0, 8);
    $source->read(8, 8);
    $source->read(16, 8);

    expect(objectReads($log))->toHaveCount(1);
});

/**
 * S3 rejects a range that runs past the object, so the last window has to stop
 * at the final byte rather than at the chunk size.
 */
it('clamps the window to the end of the object', function () {
    $bytes = str_repeat('a', 1000).'tail';
    $source = new RemoteBytes(s3DiskServing($bytes, $log), 'media/short.bin');

    expect($source->read(1000, 4))->toBe('tail')
        ->and(objectReads($log)[0]['range'])->toBe('bytes=1000-1003');
});

/**
 * The point of the ranged path: a photo is measured off its header, not pulled
 * out of the bucket. If this branch silently fell through to the stream
 * fallback the dimensions would still be right and the cost would not be.
 */
it('measures a large image without transferring it', function () {
    $bytes = fakePng(6000, 4000).str_repeat('x', 4 * 1024 * 1024);
    Storage::set('s3', s3DiskServing($bytes, $log));

    $probed = app(MediaMeasurer::class)->probe('s3', 'media/large.png', MediaType::Image);

    expect($probed)->toBe(['width' => 6000, 'height' => 4000])
        ->and(bytesTransferred($log))->toBeLessThan(128 * 1024)
        ->and(strlen($bytes))->toBeGreaterThan(4 * 1024 * 1024);
});

/**
 * A video that was not exported with faststart carries its moov behind the
 * whole mdat. Seeking to it is the difference between two header reads and
 * dragging the entire upload back out of S3 on every probe.
 */
it('measures a non-faststart video without transferring the mdat', function () {
    $tkhd = mp4Box('tkhd', str_repeat("\0", 76).pack('N', 1920 << 16).pack('N', 1080 << 16));
    $bytes = mp4Box('ftyp', 'isom'.str_repeat("\0", 8))
        .mp4Box('mdat', str_repeat('x', 4 * 1024 * 1024))
        .mp4Box('moov', mp4Box('trak', $tkhd));

    Storage::set('s3', s3DiskServing($bytes, $log));

    $probed = app(MediaMeasurer::class)->probe('s3', 'media/rear-moov.mp4', MediaType::Video);

    expect($probed)->toBe(['width' => 1920, 'height' => 1080, 'duration' => null])
        ->and(bytesTransferred($log))->toBeLessThan(256 * 1024)
        ->and(objectReads($log))->toHaveCount(2);
});

/**
 * Disks that expose no client, and buckets that refuse a range, still have to
 * answer — at the cost of reading everything ahead of the offset.
 */
it('falls back to a whole-object read when the ranged GET fails', function () {
    $bytes = fakePng(300, 200).str_repeat('x', 200 * 1024);
    $disk = s3DiskServing($bytes, $log, rangedReadsFail: true);

    $head = (new RemoteBytes($disk, 'media/no-range.png'))->read(0, 24);

    expect($head)->toBe(substr($bytes, 0, 24))
        ->and(objectReads($log))->toHaveCount(2)
        ->and(objectReads($log)[0]['range'])->toBe('bytes=0-65535')
        ->and(objectReads($log)[1]['range'])->toBe('')
        ->and(objectReads($log)[1]['bytes'])->toBe(strlen($bytes));
});

it('reads through Storage::fake, which has no client to range against', function () {
    Storage::fake('s3');
    Storage::disk('s3')->put('media/faked.png', fakePng(640, 480));

    $source = new RemoteBytes(Storage::disk('s3'), 'media/faked.png');

    expect($source->size())->toBe(strlen(fakePng(640, 480)))
        ->and($source->read(16, 8))->toBe(substr(fakePng(640, 480), 16, 8));
});
