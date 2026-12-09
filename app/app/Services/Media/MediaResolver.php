<?php

namespace App\Services\Media;

use App\Enums\MediaType;
use App\Models\Media;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MediaResolver
{
    public function __construct(
        private MediaMeasurer $measurer,
        private MediaLimits $limits,
    ) {}

    /**
     * Ingest a single signed upload directly into a space's media library.
     *
     * Nothing is rejected here on size or dimensions: the point of the library
     * is that you see what you uploaded. {@see MediaLimits} decides what can be
     * attached to a post.
     *
     * @param  array{url: string, type?: string, mime?: string, name?: string}  $item
     */
    public function ingest(array $item, User $user, Space $space): Media
    {
        return $this->resolveOne($item, $user, $space);
    }

    /**
     * Resolve nested media for the post payload shape, deduping URLs that
     * appear across multiple items so each unique URL becomes one Media row
     * (later replicated per post by `attachMedia`).
     *
     * @param  array<int, array{social?: string|null, main?: array{media?: array<int, array{url: string, type?: string, name?: string}>}, children?: array<int, array{media?: array<int, array{url: string, type?: string, name?: string}>}>}>  $items
     * @return array<int, array{main: array<int, Media>, children: array<int, array<int, Media>>}>
     */
    public function resolveItems(array $items, User $user, ?Space $space = null): array
    {
        $byUrl = [];

        $resolveList = function (array $mediaItems) use (&$byUrl, $user, $space): array {
            $out = [];
            foreach ($mediaItems as $mediaItem) {
                $url = $mediaItem['url'] ?? '';
                if (! isset($byUrl[$url])) {
                    $byUrl[$url] = $this->resolveOne($mediaItem, $user, $space);
                }
                $out[] = $byUrl[$url];
            }

            return $out;
        };

        $resolved = [];

        /**
         * Which (media, network) pairs have already been judged. The ceilings
         * are per network, so the same file has to be measured once for each
         * network it is going to — but only once: a video attached to both a
         * post and its reply, across five accounts, is one pair per network
         * rather than ten passes over `violation()` and the config reads
         * behind it.
         *
         * @var array<string, true>
         */
        $asserted = [];

        /** @var array<int, array{social: string|null, media: array<int, Media>}> */
        $pending = [];

        foreach ($items as $index => $item) {
            $resolved[$index] = [
                'main' => $resolveList($item['main']['media'] ?? []),
                'children' => array_map(
                    fn (array $child) => $resolveList($child['media'] ?? []),
                    $item['children'] ?? [],
                ),
            ];

            $social = $item['social'] ?? null;

            $unjudged = [];

            foreach ([
                ...$resolved[$index]['main'],
                ...array_merge(...array_values($resolved[$index]['children']) ?: [[]]),
            ] as $media) {
                $pair = $social.'|'.$media->id;

                if (isset($asserted[$pair])) {
                    continue;
                }

                $asserted[$pair] = true;
                $unjudged[] = $media;
            }

            $pending[] = ['social' => $social, 'media' => $unjudged];
        }

        /**
         * Judged only once every item is resolved, never inside the loop above.
         *
         * Resolving a signed upload *ingests* it — the object is moved into
         * `media/` and given a row — which is what {@see ingestUpload()} relies
         * on when it says a refused attachment is left "sitting in the library,
         * where it can be seen and deleted". Asserting per item breaks that
         * promise for every item after the first refusal: a 200-second video on
         * the X item would throw before the second account's fresh upload was
         * ingested, leaving that object under `uploads/` with no row — invisible
         * in the library the refusal is telling the writer to go and fix, and
         * swept a week later by `media:prune-objects`.
         */
        foreach ($pending as $batch) {
            $this->limits->assert($batch['media'], $batch['social']);
        }

        return $resolved;
    }

    private function resolveOne(array $item, User $user, ?Space $space = null): Media
    {
        $url = $item['url'] ?? null;

        if (! is_string($url) || $url === '') {
            throw ValidationException::withMessages(['media' => 'Media URL is required.']);
        }

        $path = $this->extractPath($url);

        if (str_starts_with($path, 'media/')) {
            return $this->resolveExisting($path, $user, $space);
        }

        if (UploadKey::belongsTo($path, $user->id)) {
            return $this->ingestUpload($path, $item, $user, $space);
        }

        throw ValidationException::withMessages(['media' => 'Media URL does not belong to the current user.']);
    }

    private function resolveExisting(string $path, User $user, ?Space $space = null): Media
    {
        $media = Media::query()
            ->where('path', $path)
            ->where(function ($query) use ($user, $space) {
                $query->where('user_id', $user->id);

                if ($space !== null) {
                    $query->orWhere(function ($libraryQuery) use ($space) {
                        $libraryQuery->whereNull('post_id')->where('space_id', $space->id);
                    });
                }
            })
            ->first();

        if ($media === null) {
            throw ValidationException::withMessages(['media' => 'Media URL does not belong to the current user.']);
        }

        /**
         * Images filed before ingest measured them carry a zero, which reads as
         * "we could not open this" and would refuse a perfectly good asset. Only
         * images: a video we cannot parse is allowed through anyway, so retrying
         * the probe on every save would buy nothing.
         */
        if ($media->type === MediaType::Image && ($media->width ?? 0) <= 0) {
            $this->measurer->measure($media);
        }

        return $media;
    }

    private function ingestUpload(string $sourcePath, array $item, User $user, ?Space $space = null): Media
    {
        $disk = Storage::disk('s3');

        if (! $disk->exists($sourcePath)) {
            throw ValidationException::withMessages(['media' => 'Uploaded file was not found.']);
        }

        $size = (int) $disk->size($sourcePath);
        $mime = (string) ($disk->mimeType($sourcePath) ?: ($item['mime'] ?? ''));

        /**
         * The sign endpoint turns this away before the upload when the caller
         * declares a size, but that number is theirs to make up. This is the
         * measurement, so it is the one that decides — and the object goes with
         * it, since nothing will ever be able to use it.
         */
        $violation = $this->limits->uploadViolation($size, $mime);

        if ($violation !== null) {
            $disk->delete($sourcePath);

            throw ValidationException::withMessages(['media' => $violation]);
        }

        $type = str_starts_with($mime, 'video/') ? MediaType::Video : MediaType::Image;
        $probed = $this->measurer->probe('s3', $sourcePath, $type);

        /**
         * Filed whether or not it can be published, on the attach path too.
         * Refusing before the move would leave the object where the user cannot
         * reach it: the composer holds only the signed upload URL, so the file
         * would be out of sight the moment the dialog closed, and
         * `media:prune-objects` would not collect it for another week. The
         * caller's {@see MediaLimits::assert()} turns the attachment away with
         * the asset sitting in the library, where it can be seen and deleted.
         */
        $destinationPath = 'media/'.substr($sourcePath, strlen('uploads/'.$user->id.'/'));

        $disk->move($sourcePath, $destinationPath);

        $name = $item['name'] ?? null;
        $duration = $probed['duration'] ?? null;

        return Media::create([
            'type' => $type,
            'path' => $destinationPath,
            'name' => is_string($name) && $name !== '' ? $name : null,
            'mime' => $mime,
            'width' => $probed['width'] ?? 0,
            'height' => $probed['height'] ?? 0,
            'size' => $size,
            'disk' => 's3',
            'user_id' => $user->id,
            'space_id' => $space?->id,
            'metadata' => $duration !== null ? ['duration' => $duration] : null,
        ]);
    }

    private function extractPath(string $url): string
    {
        $base = rtrim((string) Storage::disk('s3')->url(''), '/');

        if ($base === '' || ! str_starts_with($url, $base.'/')) {
            throw ValidationException::withMessages(['media' => 'Media URL does not belong to this storage bucket.']);
        }

        return substr($url, strlen($base) + 1);
    }
}
