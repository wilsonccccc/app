<?php

namespace App\Services\Media;

use App\Enums\MediaType;
use App\Models\Media;
use Illuminate\Validation\ValidationException;

/**
 * Both sets of limits an asset is held to, and they answer different questions.
 *
 * {@see uploadViolation()} asks whether a file can exist here at all, and is the
 * only one an upload is gated on — the ceiling past which we cannot process it,
 * checked when the upload is signed and again on ingest.
 *
 * Everything else asks whether an asset can be published, and deliberately does
 * not gate the library: what the user picked lands there so they can see it.
 * What is gated is using it — the composer says so the moment it is attached,
 * saving a post refuses, and publishing refuses again for anything that reached
 * the queue by another route.
 */
class MediaLimits
{
    /**
     * The limits as the client consumes them, shared with every Inertia page.
     *
     * @return array{mimes: list<string>, upload: array{image: int, video: int}, image: array{max_bytes: int, max_pixels: int}, video: array{max_bytes: int, max_width: int, max_duration: int}, video_overrides: array<string, array<string, int>>, image_shapes: array<string, array<string, float>>}
     */
    public function toArray(): array
    {
        return [
            'mimes' => array_values((array) config('media.limits.mimes', [])),
            'upload' => [
                'image' => $this->uploadCeiling('image/jpeg'),
                'video' => $this->uploadCeiling('video/mp4'),
            ],
            'image' => [
                'max_bytes' => (int) config('media.limits.image.max_bytes'),
                'max_pixels' => (int) config('media.limits.image.max_pixels'),
            ],
            'video' => [
                'max_bytes' => (int) config('media.limits.video.max_bytes'),
                'max_width' => (int) config('media.limits.video.max_width'),
                'max_duration' => (int) config('media.limits.video.max_duration'),
            ],
            'video_overrides' => array_map(
                fn (array $spec) => array_map(intval(...), $spec),
                (array) config('media.publish_video', []),
            ),
            /**
             * Not an override of anything: there is no global aspect rule for
             * these to raise or lower, only the networks that have one at all.
             */
            'image_shapes' => array_map(
                fn (array $spec) => array_map(floatval(...), $spec),
                (array) config('media.publish_image', []),
            ),
        ];
    }

    /**
     * The largest file we will accept at all, for a given mime.
     */
    public function uploadCeiling(?string $mime): int
    {
        $kind = is_string($mime) && str_starts_with($mime, 'video/') ? 'video' : 'image';

        return (int) config("media.limits.upload.{$kind}");
    }

    /**
     * Why we will not take this upload, checked before a byte is transferred
     * and again once the object is on the disk.
     *
     * Distinct from {@see violation()}: that one judges whether an asset can be
     * published, this one whether it can exist here at all.
     */
    public function uploadViolation(?int $size, ?string $mime): ?string
    {
        $ceiling = $this->uploadCeiling($mime);

        if ($size === null || $size <= $ceiling) {
            return null;
        }

        return sprintf(
            'That file is %s, which is more than we accept; the maximum upload is %s.',
            $this->megabytes($size),
            $this->megabytes($ceiling),
        );
    }

    /**
     * Why this asset cannot be published, phrased for whoever attached it.
     *
     * `$social` raises the video ceilings to that network's own where it takes
     * more than the strict global default — YouTube's three-minute Shorts being
     * the case that forced it. Omitted, the globals apply, which is what every
     * caller that does not yet know the target wants.
     */
    public function violation(Media $media, ?string $social = null): ?string
    {
        $mimes = (array) config('media.limits.mimes', []);

        /**
         * An asset whose type nobody recorded is let through for the same
         * reason an unmeasured one is: imported analytics media never passed
         * through us, so there is no type here to judge. Refusing it would
         * also name nothing — the sentence would read "is a  file".
         */
        if (($media->mime ?? '') !== '' && ! in_array($media->mime, $mimes, true)) {
            return "{$this->label($media)} is a {$media->mime} file, which the platforms do not accept. Use JPEG, PNG, WebP or MP4.";
        }

        $isVideo = $media->type === MediaType::Video;
        $limits = $this->publishLimits($media->type, $social);

        if ($media->size !== null && $media->size > $limits['max_bytes']) {
            /**
             * An image over the limit is over *ours*, not a network's — the
             * publisher resizes anything below this to whatever the network
             * takes. So the ask is to shrink it before uploading, not to meet
             * some platform's spec.
             */
            return sprintf(
                $isVideo
                    ? '%s is %s; the maximum is %s. Compress it and upload it again.'
                    : '%s is %s, which is more than we can process; the maximum is %s. Resize it before uploading.',
                $this->label($media),
                $this->megabytes($media->size),
                $this->megabytes($limits['max_bytes']),
            );
        }

        return $isVideo
            ? $this->videoViolation($media, $limits)
            : $this->imageViolation($media, $limits);
    }

    /**
     * @param  iterable<Media>  $media
     *
     * @throws ValidationException
     */
    public function assert(iterable $media, ?string $social = null): void
    {
        foreach ($media as $item) {
            $violation = $this->violation($item, $social);

            if ($violation !== null) {
                throw ValidationException::withMessages(['media' => $violation]);
            }
        }
    }

    /**
     * Why this network will not take the shape of this image, or null.
     *
     * Kept apart from {@see violation()} because it is the one rule that can be
     * true of some of a post's targets and false of the rest: a 2:3 portrait
     * Instagram refuses publishes perfectly to LinkedIn, X and the others. So
     * saving deliberately does not ask this — the composer sends one set of
     * attachments for the whole fan-out, and a 422 here would refuse every
     * other network's copy on Instagram's behalf. The composer asks it per
     * selected network and says so, and publishing asks it again, by which
     * point the post belongs to one account and the answer is about it alone.
     *
     * Images only, and only for a network that states bounds. Meta documents
     * the rejection for images alone (36003 / 2207009); applied to video it
     * would refuse the 9:16 reel that is Instagram's most ordinary upload.
     */
    public function shapeViolation(Media $media, ?string $social = null): ?string
    {
        if ($social === null || $media->type === MediaType::Video) {
            return null;
        }

        $bounds = (array) config("media.publish_image.{$social}", []);

        if ($bounds === []) {
            return null;
        }

        /**
         * Unmeasured or unreadable, which {@see violation()} is what judges —
         * and it runs against the same asset, so saying it twice here would
         * only risk saying it differently.
         */
        if (($media->width ?? 0) <= 0 || ($media->height ?? 0) <= 0) {
            return null;
        }

        $ratio = $media->width / $media->height;
        $min = (float) $bounds['min_aspect'];
        $max = (float) $bounds['max_aspect'];

        if ($ratio >= $min && $ratio <= $max) {
            return null;
        }

        return sprintf(
            '%s is %d×%dpx (%s:1), which %s does not accept: it takes between %s:1 and %s:1. Crop it and upload it again.',
            $this->label($media),
            $media->width,
            $media->height,
            $this->ratio($ratio),
            $this->platformName($social),
            $this->ratio($min),
            $this->ratio($max),
        );
    }

    /**
     * The numbers an asset of this kind has to clear, read from the config and
     * nothing else.
     *
     * Not from {@see toArray()}, which is only the shape the composer happens to
     * want: what we refuse to publish must not move the day that shape does, and
     * every attachment of every publish would otherwise pay for the mimes list
     * and both upload ceilings to learn two numbers.
     *
     * @return array{max_bytes: int, max_pixels: int}|array{max_bytes: int, max_width: int, max_duration: int}
     */
    private function publishLimits(MediaType $type, ?string $social = null): array
    {
        $kind = $type === MediaType::Video ? 'video' : 'image';

        $limits = (array) config("media.limits.{$kind}", []);

        /**
         * Only video is raised per network. An image over a network's spec is
         * resized on the way out rather than refused, so there is nothing for
         * an override to buy there.
         */
        if ($kind === 'video' && $social !== null) {
            $limits = [...$limits, ...(array) config("media.publish_video.{$social}", [])];
        }

        return array_map(intval(...), $limits);
    }

    /**
     * Images are judged on total pixels rather than on either axis, and against
     * what we can process rather than what a network accepts — an image the
     * networks find too big is resized for them on the way out.
     *
     * Pixel count is what decides that: GD decodes to width × height × 4 bytes
     * however well the file is compressed, so it, not the file size, is what
     * puts the resize out of reach.
     *
     * @param  array{max_pixels: int}  $limits
     */
    private function imageViolation(Media $media, array $limits): ?string
    {
        /** An asset we never held: imported analytics media, measured by nobody. */
        if ($media->width === null || $media->height === null) {
            return null;
        }

        /**
         * Every format we accept states its size in its header, so dimensions
         * we could not read mean the file is not really one of them.
         */
        if ($media->width <= 0 || $media->height <= 0) {
            return "{$this->label($media)} could not be read as an image. Re-export it as JPEG, PNG or WebP and upload it again.";
        }

        $pixels = $media->width * $media->height;

        if ($pixels <= $limits['max_pixels']) {
            return null;
        }

        return sprintf(
            '%s is %d×%dpx (%s), which is more than we can process; the maximum is %s. Resize it before uploading.',
            $this->label($media),
            $media->width,
            $media->height,
            $this->megapixels($pixels),
            $this->megapixels($limits['max_pixels']),
        );
    }

    /**
     * @param  array{max_width: int, max_duration: int}  $limits
     */
    private function videoViolation(Media $media, array $limits): ?string
    {
        $duration = $media->metadata['duration'] ?? null;

        if (is_numeric($duration) && (float) $duration > $limits['max_duration']) {
            return sprintf(
                '%s runs %s; the maximum is %s. Trim it and upload it again.',
                $this->label($media),
                $this->seconds((float) $duration),
                $this->seconds($limits['max_duration']),
            );
        }

        /**
         * Containers vary far more than image headers do and the probe is
         * deliberately partial, so a video we could not measure is let through
         * rather than blocking something that would have published fine.
         */
        if (($media->width ?? 0) <= 0 || ($media->height ?? 0) <= 0) {
            return null;
        }

        return $this->tooWide($media, $limits);
    }

    /**
     * Video is judged on width alone, and does not get resized its way out of
     * it — Threads documents a hard maximum of "1920 horizontal pixels" and we
     * have no transcoder.
     *
     * Height is deliberately unbounded. No network caps it, and a cap would be
     * wrong on the most ordinary file there is: a 1080×1920 vertical video is
     * 1920 tall and perfectly publishable.
     *
     * @param  array{max_width: int}  $limits
     */
    private function tooWide(Media $media, array $limits): ?string
    {
        if ($media->width <= $limits['max_width']) {
            return null;
        }

        return sprintf(
            '%s is %dpx wide; the maximum is %dpx. Export it narrower and upload it again.',
            $this->label($media),
            $media->width,
            $limits['max_width'],
        );
    }

    private function label(Media $media): string
    {
        return $media->name ?: ($media->type === MediaType::Video ? 'This video' : 'This image');
    }

    private function megabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1024 / 1024, 1), '0'), '.').'MB';
    }

    private function megapixels(int $pixels): string
    {
        return rtrim(rtrim(number_format($pixels / 1_000_000, 1), '0'), '.').'MP';
    }

    private function seconds(float $seconds): string
    {
        return round($seconds).'s';
    }

    /**
     * An aspect ratio as the writer would read it, against 1. Two decimals is
     * what separates the bounds themselves (0.8 and 1.91) and so is the least
     * that can state them; the trailing zero goes so 0.80 reads as 0.8.
     */
    private function ratio(float $ratio): string
    {
        return rtrim(rtrim(number_format($ratio, 2), '0'), '.');
    }

    private function platformName(string $social): string
    {
        /** @var array<string, string> $names */
        $names = config('oauth.platform_names', []);

        return $names[$social] ?? ucfirst($social);
    }
}
