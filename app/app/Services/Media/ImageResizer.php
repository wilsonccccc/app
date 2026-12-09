<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Log;
use Intervention\Image\Laravel\Facades\Image;

/**
 * Produces a copy of an image that fits a given weight, dimensions and pixel count.
 *
 * Only ever used on the way out to a network. The original is never touched —
 * the library keeps what was uploaded, at the dimensions it was uploaded at.
 */
class ImageResizer
{
    /**
     * Encoding quality for the first attempt; later attempts scale the image
     * down rather than degrade it further, since blur reads worse than size.
     */
    private const QUALITY = 85;

    private const MAX_ATTEMPTS = 4;

    /**
     * Fit an image inside $maxBytes and, if given, $maxWidth, $maxHeight and $maxPixels.
     *
     * $maxPixels is the same kind of rule as $maxWidth and is met the same
     * way, by scaling — it is stated separately because a budget on the whole
     * frame is not a budget on one axis. A width cap that enforced 36 MP would
     * have to assume a shape, and refuse a portrait photo that spends its
     * pixels on height for the landscape one's sake.
     *
     * Returns null when the image already fits, so callers can publish the
     * original rather than a re-encode of it — and null again when the
     * shrinking runs out of passes still over the limit, which means the same
     * thing to the caller for a different reason. A copy known to be too heavy
     * is worth less than the original: the caller caches what it is handed, so
     * the network would refuse the same derivative on every retry, where the
     * original at least goes out as the user uploaded it and may be taken.
     *
     * $force makes the copy anyway. Weight and width are visible from here;
     * that a network takes JPEG and nothing else is not, and the caller holding
     * that rule has nothing more specific to ask for — what comes back is a
     * JPEG whatever went in, which is the whole of what such a caller needs.
     * An alpha channel is blended onto white on the way out, the encoder having
     * nowhere else to put it.
     *
     * @return array{contents: string, width: int, height: int}|null
     */
    public function fit(string $contents, int $maxBytes, ?int $maxWidth = null, ?int $maxPixels = null, bool $force = false, ?int $maxHeight = null): ?array
    {
        /**
         * The upload kept its EXIF, and the probe reports a rotated photo by
         * its displayed dimensions. Re-encoding drops that tag, so the rotation
         * has to be baked into the pixels here or the copy publishes sideways —
         * and it has to happen before the width is measured, since a quarter
         * turn swaps the axis the width is judged on and the stored numbers
         * would disagree with the check that sent this image over. Decoding
         * aligns rotation as well, but only while the driver's auto-orientation
         * is on, and this is not the place to depend on that. Orienting an image
         * that turns out to fit costs nothing: the copy stays in memory and the
         * caller is still told to publish the original.
         */
        $image = Image::read($contents)->orient();

        $tooHeavy = strlen($contents) > $maxBytes;
        $tooWide = $maxWidth !== null && $image->width() > $maxWidth;
        $tooTall = $maxHeight !== null && $image->height() > $maxHeight;
        $tooMany = $maxPixels !== null && $image->width() * $image->height() > $maxPixels;

        if (! $force && ! $tooHeavy && ! $tooWide && ! $tooTall && ! $tooMany) {
            return null;
        }

        if ($tooWide || $tooTall || $tooMany) {
            $image->scaleDown(width: $this->widthFitting($image->width(), $image->height(), $maxWidth, $maxPixels), height: $maxHeight);
        }

        $encoded = $image->toJpeg(quality: self::QUALITY);

        for ($attempt = 1; strlen($encoded) > $maxBytes && $attempt < self::MAX_ATTEMPTS; $attempt++) {
            /**
             * Weight falls roughly with pixel count, so scale by the square
             * root of how far over we are, with a little margin to land under
             * rather than on the limit.
             */
            $ratio = sqrt($maxBytes / strlen($encoded)) * 0.95;

            $image->scaleDown(width: max(1, (int) floor($image->width() * $ratio)));
            $encoded = $image->toJpeg(quality: self::QUALITY);
        }

        if (strlen($encoded) > $maxBytes) {
            /**
             * Running the passes out is not something a photograph does. Each
             * one aims under the target rather than at it, and detail costs
             * bytes that scaling averages away, so weight falls faster than
             * pixels do — the heaviest image we will publish at all clears the
             * tightest network target in a single pass. What no pass can beat
             * is the format itself: a baseline JPEG spends its tables before a
             * single pixel, so a target below that is unreachable at any size
             * and a fourth attempt would land in the same place.
             *
             * Which leaves nothing to hand back. Returning the encode anyway
             * would have the caller file a derivative the network refuses and
             * reach for that same copy on every retry, so it is dropped — and
             * said out loud, because otherwise this reads at the call site as
             * an image that simply did not need resizing.
             */
            Log::warning('Image resize: could not fit the image under the limit, publishing the original', [
                'max_bytes' => $maxBytes,
                'max_width' => $maxWidth,
                'max_height' => $maxHeight,
                'max_pixels' => $maxPixels,
                'source_bytes' => strlen($contents),
                'encoded_bytes' => strlen($encoded),
                'width' => $image->width(),
                'height' => $image->height(),
            ]);

            return null;
        }

        return [
            'contents' => $encoded->toString(),
            'width' => $image->width(),
            'height' => $image->height(),
        ];
    }

    /**
     * The width that satisfies both caps, since scaling is the only lever there
     * is and it takes one number.
     *
     * A pixel budget becomes a width by taking the square root of how far over
     * the frame is — both axes fall by the same factor, so the shape survives.
     * The last fraction of a percent is given away deliberately: the scale
     * derives the height and rounds it, and a budget met exactly is one a
     * rounded-up height puts back over, which the network would then refuse
     * over a single pixel.
     */
    private function widthFitting(int $width, int $height, ?int $maxWidth, ?int $maxPixels): int
    {
        $target = $maxWidth === null ? $width : min($width, $maxWidth);

        if ($maxPixels !== null && $width * $height > $maxPixels) {
            $target = min($target, (int) floor($width * sqrt($maxPixels / ($width * $height)) * 0.999));
        }

        return max(1, $target);
    }
}
