<?php

namespace App\Services\Media;

/**
 * The shape of a key {@see MediaSigner} hands out: `uploads/{user}/{ulid}.{ext}`.
 *
 * A prefix check on its own is not enough. Flysystem normalizes `..` before it
 * touches the bucket, so `uploads/5/../../logos/x.png` passes
 * `str_starts_with('uploads/5/')` and then reads, moves or deletes `logos/x.png`.
 * Matching the exact shape the signer mints leaves no room for traversal.
 */
final class UploadKey
{
    public static function belongsTo(string $path, int $userId): bool
    {
        // One segment, no dots in the name and no slashes: `..` cannot be spelled.
        return preg_match('#\Auploads/'.$userId.'/[A-Za-z0-9_-]+\.[A-Za-z0-9]+\z#', $path) === 1;
    }
}
