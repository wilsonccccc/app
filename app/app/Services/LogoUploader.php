<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;

/**
 * Stores a brand logo, transparency intact.
 *
 * Deliberately not {@see ImageOptimizer}, which every other upload path uses:
 * that encodes to JPEG, and JPEG has no alpha channel. Running a logo through
 * it composites the transparent background onto black or white and the result
 * is a rectangle in the corner of every client report. Logos are PNG here for
 * the same reason they are PNG everywhere else.
 *
 * Stored at its own aspect ratio, bounded on the long edge. Every surface that
 * shows a logo reserves a square box and fills it with `object-fit: cover`, so
 * the crop is the box's job — cropping here as well would throw away pixels
 * twice and leave nothing for a future surface that wants the whole mark.
 *
 * `scaleDown` rather than `scale`: a 128px mark stays 128px and crisp instead
 * of being blown up to 512 and soft.
 */
class LogoUploader
{
    private const MAX_EDGE = 512;

    public function store(UploadedFile $file): string
    {
        $image = Image::read($file->get())->scaleDown(self::MAX_EDGE, self::MAX_EDGE);

        $path = 'logos/'.Str::uuid()->toString().'.png';

        Storage::disk('s3')->put($path, $image->toPng()->toString());

        return $path;
    }

    /**
     * Removing the old file is best-effort on purpose: a brand whose logo was
     * replaced must point at the new key even if the delete fails, and an
     * orphaned object costs a fraction of a cent.
     */
    public function delete(?string $path): void
    {
        if ($path === null) {
            return;
        }

        rescue(fn () => Storage::disk('s3')->delete($path), report: false);
    }
}
