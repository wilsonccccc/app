<?php

namespace App\Services\Media;

use App\Enums\MediaType;
use App\Models\Media;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Fits a post's images to the network it is about to go to.
 *
 * This is the only place that knows one network from another, and it can
 * afford to: by publish time the account is decided, so an image too heavy for
 * X can be resized for X — and for LinkedIn, which asks for the same 5 MB and
 * therefore gets the very same copy — while Pinterest still takes it at full
 * size. Resizing at upload instead would mean picking one size for all seven.
 *
 * Format is the same kind of per-network fact and is handled the same way: a
 * PNG Instagram will not take at all is converted for Instagram alone, and
 * stays a PNG everywhere it is welcome.
 *
 * The library keeps the original. What goes out is a derivative, cached on the
 * same disk under the upload it was made from, so the second account
 * publishing that photo reuses it.
 */
class PublishMediaPreparer
{
    public function __construct(private ImageResizer $resizer, private MediaMeasurer $measurer) {}

    /**
     * @param  Collection<int, Media>  $media
     * @return Collection<int, Media>
     */
    public function prepare(Collection $media, string $social): Collection
    {
        $target = config("media.publish.{$social}");

        if (! is_array($target)) {
            return $media;
        }

        $maxBytes = (int) ($target['max_bytes'] ?? 0);
        $maxWidth = $target['max_width'] ?? null;
        $maxHeight = $target['max_height'] ?? null;
        $maxPixels = $target['max_pixels'] ?? null;
        $mimes = is_array($target['mimes'] ?? null) ? $target['mimes'] : null;

        if ($maxBytes <= 0) {
            return $media;
        }

        return $media->map(fn (Media $item) => $this->fit($item, $maxBytes, $maxWidth, $maxPixels, $mimes, $maxHeight));
    }

    /**
     * A copy pointing at the derivative publishes without any driver knowing
     * this happened — but only if the copy describes the derivative rather than
     * the upload it came from. Drivers read more than the URL: LinkedIn PUTs
     * the bytes under the mime the Media reports, so a PNG resized to JPEG
     * would arrive announcing itself as a PNG. Weight and dimensions describe
     * the same bytes and go the same way.
     *
     * The copy is never saved. The library row goes on describing the upload.
     *
     * @param  list<string>|null  $mimes
     */
    private function fit(Media $item, int $maxBytes, ?int $maxWidth, ?int $maxPixels, ?array $mimes, ?int $maxHeight): Media
    {
        if (! $this->needsFitting($item, $maxBytes, $maxWidth, $maxPixels, $mimes, $maxHeight)) {
            return $item;
        }

        $diskName = $item->disk ?: 's3';
        $disk = Storage::disk($diskName);
        $path = $this->derivativePath($item, $maxBytes, $maxWidth, $maxPixels, $maxHeight);

        if ($disk->exists($path)) {
            $cached = $this->describe($diskName, $path);

            if ($cached !== null) {
                return $this->copyPointingAt($item, $path, $cached);
            }
        }

        $original = $disk->get($item->path);

        if ($original === null) {
            return $item;
        }

        /**
         * A decoder fails on more than a header read can predict: GD refuses a
         * CMYK JPEG, an animated WebP, a 16-bit PNG — files whose headers the
         * probe reads perfectly, so `MediaLimits` and the job's own media check
         * pass them straight through to here. Letting that throw would burn
         * three retries and leave the post in Error over a copy nobody asked
         * for, when the upload the library holds would very likely have gone
         * out: the network, not GD, is the judge of what it accepts.
         *
         * Only the resize is covered, and deliberately. The disk on either side
         * of it is not one rule but two. Failing to read the original above has
         * taken nothing away — the upload is still where the networks look for
         * it — so the copy is skipped and the post goes out as uploaded. Failing
         * to write the derivative below cannot be survived that way, because the
         * only thing left to hand back would address an object nobody wrote.
         * Describing a cached derivative sits outside as well: that path parses
         * a header rather than decoding pixels, and reports what it cannot read
         * as absent, so anything it throws came from the disk too.
         */
        /**
         * The resizer can see for itself whether the weight and the width need
         * work. Whether the format does is knowledge only this class has, so an
         * image that fits and is simply the wrong kind of file has to be asked
         * for outright, or it would be handed back as needing nothing.
         */
        try {
            $fitted = $this->resizer->fit($original, $maxBytes, $maxWidth, $maxPixels, force: $this->wrongFormat($item, $mimes), maxHeight: $maxHeight);
        } catch (Throwable $e) {
            Log::warning('Publish resize failed, publishing the original', [
                'media_id' => $item->id,
                'disk' => $diskName,
                'path' => $item->path,
                'max_bytes' => $maxBytes,
                'max_width' => $maxWidth,
                'max_height' => $maxHeight,
                'max_pixels' => $maxPixels,
                'reason' => $e->getMessage(),
            ]);

            return $item;
        }

        if ($fitted === null) {
            return $item;
        }

        /**
         * The disks are configured not to throw, so a write that fails says so
         * by returning `false`. Reading that as a write is how a copy comes to
         * address an object nobody put there: a 404 for every network that
         * fetches the URL, and nothing at all for LinkedIn, which reads the
         * bytes back itself. Raising it instead buys the retry the job already
         * has room for, and a second pass costs one decode against an original
         * still sitting on the disk.
         */
        if (! $disk->put($path, $fitted['contents'])) {
            throw new RuntimeException("Could not write the resized image to the [{$diskName}] disk.");
        }

        return $this->copyPointingAt($item, $path, [
            'size' => strlen($fitted['contents']),
            'width' => $fitted['width'],
            'height' => $fitted['height'],
        ]);
    }

    /**
     * What a derivative made by an earlier publish is, without pulling it back
     * down: the disk already knows its weight, and the probe reads dimensions
     * out of a range request over the header. Reusing the cache would be a poor
     * trade if describing it cost the download it exists to save.
     *
     * A derivative that will not probe is reported as absent, so the caller
     * makes it again over the top rather than publishing a description of it
     * that it cannot stand behind.
     *
     * @return array{size: int, width: int, height: int}|null
     */
    private function describe(string $disk, string $path): ?array
    {
        $probed = $this->measurer->probe($disk, $path, MediaType::Image);

        if ($probed === null) {
            return null;
        }

        return [
            'size' => (int) Storage::disk($disk)->size($path),
            'width' => $probed['width'],
            'height' => $probed['height'],
        ];
    }

    /**
     * The mime is not read off the derivative because it is not in question:
     * the resizer encodes JPEG and nothing else, which is why the path this
     * points at ends in `.jpg`.
     *
     * @param  array{size: int, width: int, height: int}  $derivative
     */
    private function copyPointingAt(Media $item, string $path, array $derivative): Media
    {
        $copy = clone $item;

        $copy->path = $path;
        $copy->mime = 'image/jpeg';
        $copy->size = $derivative['size'];
        $copy->width = $derivative['width'];
        $copy->height = $derivative['height'];

        return $copy;
    }

    /**
     * @param  list<string>|null  $mimes
     */
    private function needsFitting(Media $item, int $maxBytes, ?int $maxWidth, ?int $maxPixels, ?array $mimes, ?int $maxHeight): bool
    {
        if ($item->type !== MediaType::Image || $item->path === null) {
            return false;
        }

        $tooHeavy = $item->size !== null && $item->size > $maxBytes;
        $tooWide = $maxWidth !== null && ($item->width ?? 0) > $maxWidth;
        $tooTall = $maxHeight !== null && ($item->height ?? 0) > $maxHeight;
        $tooMany = $maxPixels !== null && ($item->width ?? 0) * ($item->height ?? 0) > $maxPixels;

        return $tooHeavy || $tooWide || $tooTall || $tooMany || $this->wrongFormat($item, $mimes);
    }

    /**
     * Whether the network refuses this file for what it is rather than for how
     * big it is — the case large images hid, since anything over a network's
     * spec was already leaving here as JPEG. A small PNG was not, and a small
     * PNG is what an image generator produces.
     *
     * A network we listed no formats for takes what we accept on upload, and a
     * row carrying no mime is let through the same way an unmeasured one is:
     * imported analytics media never passed through us, so there is nothing
     * here to judge.
     *
     * @param  list<string>|null  $mimes
     */
    private function wrongFormat(Media $item, ?array $mimes): bool
    {
        return $mimes !== null
            && ($item->mime ?? '') !== ''
            && ! in_array($item->mime, $mimes, true);
    }

    /**
     * Keyed by the spec rather than by the network, so two networks asking for
     * the same thing share one derivative — X and LinkedIn read the same file.
     *
     * The format rule is deliberately not in the key. It decides whether a copy
     * is made, never what is in one: for a given upload and a given spec the
     * resizer has a single output, whether it was called because the image was
     * too heavy or because the network would not take a PNG. So Instagram and
     * Threads go on sharing a file even now that they disagree about formats.
     *
     * A pixel cap enters the key only where it binds, for that same reason from
     * the other direction: below it, it changes nothing about the output, and
     * keying on it regardless would part X and LinkedIn over every ordinary
     * photo — two decodes and two copies of a file identical twice over. Above
     * it the two genuinely differ, and there the key says so.
     */
    private function derivativePath(Media $item, int $maxBytes, ?int $maxWidth, ?int $maxPixels, ?int $maxHeight): string
    {
        $binding = $maxPixels !== null && ($item->width ?? 0) * ($item->height ?? 0) > $maxPixels
            ? (string) $maxPixels
            : 'any';

        $spec = substr(sha1($maxBytes.':'.($maxWidth ?? 'any').':'.$binding.($maxHeight === null ? '' : ':height:'.$maxHeight)), 0, 10);

        return self::derivativeDirectory($item).'/'.$spec.'.jpg';
    }

    /**
     * Grouped by the object the copies are made from, not by the row that
     * points at it. `Api\PostController::attachMedia` replicates a Media per
     * post, so one photo going out to several accounts arrives here as several
     * rows with several ids over a single upload; keyed by the row, each would
     * decode and resize the same bytes into a directory of its own. Keyed this
     * way, the first row to want a given size pays for it and every other row
     * wanting that size finds it — across networks as much as within one, since
     * the table asks for far fewer sizes than it lists networks: Instagram and
     * Threads take the same copy, and X and LinkedIn take the same copy up to
     * the frame LinkedIn caps, separate copies above it. Facebook, Pinterest
     * and TikTok cap neither width nor frame, so they ask for a copy only when
     * the photo is over their byte limit — and share that one with each other
     * wherever the limit happens to match.
     *
     * Which makes a derivative shared exactly as the upload underneath it is,
     * and it has to be deleted on the same terms — only once no Media row is
     * left pointing at that path.
     */
    public static function derivativeDirectory(Media $item): string
    {
        return 'media/derivatives/'.sha1((string) $item->path);
    }
}
