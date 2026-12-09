<?php

namespace App\Services\Media;

use App\Enums\MediaType;
use App\Models\Media;
use Illuminate\Support\Facades\Storage;

/**
 * Measures a stored object where it sits.
 *
 * Both probes address the object by byte range rather than reading it, so this
 * costs a header read whatever the file weighs — cheap enough to run at ingest,
 * and cheap enough to repair a row that never got measured.
 */
class MediaMeasurer
{
    public function __construct(private VideoProbe $videoProbe, private ImageProbe $imageProbe) {}

    /**
     * @return array{width: int, height: int, duration?: float|null}|null
     */
    public function probe(string $disk, string $path, MediaType $type): ?array
    {
        $source = new RemoteBytes(Storage::disk($disk), $path);

        return $type === MediaType::Video
            ? $this->videoProbe->probe($source)
            : $this->imageProbe->probe($source);
    }

    /**
     * Fill in what an existing row is missing, and say whether it now knows its
     * own size.
     */
    public function measure(Media $media): bool
    {
        $disk = $media->disk ?: 's3';

        if ($media->path === null || ! Storage::disk($disk)->exists($media->path)) {
            return false;
        }

        $probed = $this->probe($disk, $media->path, $media->type);

        if ($probed === null) {
            return false;
        }

        $duration = $probed['duration'] ?? null;

        $media->update([
            'width' => $probed['width'],
            'height' => $probed['height'],
            ...($duration !== null
                ? ['metadata' => [...($media->metadata ?? []), 'duration' => $duration]]
                : []),
        ]);

        return true;
    }
}
