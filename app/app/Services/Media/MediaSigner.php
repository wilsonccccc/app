<?php

namespace App\Services\Media;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaSigner
{
    /**
     * Build a presigned PUT URL scoped to the user's upload prefix.
     *
     * @return array{upload_url: string, url: string, path: string, expires_at: string}
     */
    public function sign(User $user, string $mime): array
    {
        $extension = $this->extensionFor($mime);
        $key = sprintf('uploads/%d/%s.%s', $user->id, Str::ulid(), $extension);

        /** @var \Aws\S3\S3Client $client */
        $client = Storage::disk('s3')->getClient();

        $command = $client->getCommand('PutObject', [
            'Bucket' => config('filesystems.disks.s3.bucket'),
            'Key' => $key,
            'ContentType' => $mime,
        ]);

        $expiresAt = now()->addMinutes(15);
        $uploadUrl = (string) $client->createPresignedRequest($command, $expiresAt)->getUri();

        return [
            'upload_url' => $uploadUrl,
            'url' => Storage::disk('s3')->url($key),
            'path' => $key,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    private function extensionFor(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
        };
    }
}
