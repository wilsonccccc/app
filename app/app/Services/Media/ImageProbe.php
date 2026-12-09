<?php

namespace App\Services\Media;

/**
 * Read an image's pixel dimensions from its header.
 *
 * Every format we accept declares its size within the first few bytes, so this
 * never decodes the image and never reads more than a chunk of the front of it
 * — a 40MP photo costs the same as a thumbnail.
 */
class ImageProbe
{
    private const HEAD_BYTES = 65536;

    /**
     * A JPEG's SOF segment sits behind whatever APP segments precede it, and an
     * embedded EXIF thumbnail can push it well past the first read.
     */
    private const MAX_HEAD_BYTES = 262144;

    /** SOF markers, less the ones in the same range that carry no frame header. */
    private const SOF_MARKERS = [0xC0, 0xC1, 0xC2, 0xC3, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCD, 0xCE, 0xCF];

    /**
     * @return array{width: int, height: int}|null
     */
    public function probe(ByteSource $source): ?array
    {
        $head = $source->read(0, self::HEAD_BYTES);
        $dimensions = $this->parse($head);

        if ($dimensions === null && $source->size() > self::HEAD_BYTES) {
            $head = $source->read(0, self::MAX_HEAD_BYTES);
            $dimensions = $this->parse($head);
        }

        return $dimensions ?? $this->fallback($head);
    }

    /**
     * @return array{width: int, height: int}|null
     */
    private function parse(string $bytes): ?array
    {
        if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return $this->png($bytes);
        }

        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return $this->webp($bytes);
        }

        if (str_starts_with($bytes, "\xFF\xD8")) {
            return $this->jpeg($bytes);
        }

        return null;
    }

    /**
     * @return array{width: int, height: int}|null
     */
    private function png(string $bytes): ?array
    {
        if (strlen($bytes) < 24 || substr($bytes, 12, 4) !== 'IHDR') {
            return null;
        }

        return $this->dimensions(
            $this->integer($bytes, 16, 4),
            $this->integer($bytes, 20, 4),
        );
    }

    /**
     * @return array{width: int, height: int}|null
     */
    private function webp(string $bytes): ?array
    {
        return match (substr($bytes, 12, 4)) {
            'VP8 ' => strlen($bytes) >= 30 && substr($bytes, 23, 3) === "\x9d\x01\x2a"
                ? $this->dimensions(
                    $this->integer($bytes, 26, 2, littleEndian: true) & 0x3FFF,
                    $this->integer($bytes, 28, 2, littleEndian: true) & 0x3FFF,
                )
                : null,
            'VP8L' => strlen($bytes) >= 25 && $bytes[20] === "\x2f"
                ? $this->lossless($this->integer($bytes, 21, 4, littleEndian: true))
                : null,
            'VP8X' => strlen($bytes) >= 30
                ? $this->dimensions(
                    $this->integer($bytes, 24, 3, littleEndian: true) + 1,
                    $this->integer($bytes, 27, 3, littleEndian: true) + 1,
                )
                : null,
            default => null,
        };
    }

    /**
     * Lossless WebP packs both axes, less one, into 28 bits.
     *
     * @return array{width: int, height: int}|null
     */
    private function lossless(int $packed): ?array
    {
        return $this->dimensions(($packed & 0x3FFF) + 1, (($packed >> 14) & 0x3FFF) + 1);
    }

    /**
     * Walk the marker chain to the frame header, noting the EXIF orientation on
     * the way past it.
     *
     * @return array{width: int, height: int}|null
     */
    private function jpeg(string $bytes): ?array
    {
        $offset = 2;
        $length = strlen($bytes);
        $orientation = 1;

        while ($offset + 4 <= $length) {
            if ($bytes[$offset] !== "\xFF") {
                return null;
            }

            $marker = ord($bytes[$offset + 1]);

            /** Padding between segments, and standalone markers carrying no payload. */
            if ($marker === 0xFF) {
                $offset++;

                continue;
            }

            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) {
                $offset += 2;

                continue;
            }

            $segmentLength = $this->integer($bytes, $offset + 2, 2);

            if ($segmentLength < 2) {
                return null;
            }

            if ($marker === 0xE1) {
                $orientation = $this->orientation(substr($bytes, $offset + 4, $segmentLength - 2)) ?? $orientation;
            }

            if (in_array($marker, self::SOF_MARKERS, true)) {
                if ($offset + 9 > $length) {
                    return null;
                }

                $height = $this->integer($bytes, $offset + 5, 2);
                $width = $this->integer($bytes, $offset + 7, 2);

                /** 5 through 8 are the quarter turns, which transpose the frame. */
                return $orientation >= 5 && $orientation <= 8
                    ? $this->dimensions($height, $width)
                    : $this->dimensions($width, $height);
            }

            /** Scan data is not length-prefixed, so there is nothing left to walk. */
            if ($marker === 0xDA) {
                return null;
            }

            $offset += 2 + $segmentLength;
        }

        return null;
    }

    /**
     * Read the orientation tag out of an APP1 payload's first IFD.
     */
    private function orientation(string $exif): ?int
    {
        if (! str_starts_with($exif, "Exif\0\0")) {
            return null;
        }

        $tiff = substr($exif, 6);
        $byteOrder = substr($tiff, 0, 2);

        if ($byteOrder !== 'II' && $byteOrder !== 'MM') {
            return null;
        }

        $littleEndian = $byteOrder === 'II';
        $ifd = $this->integer($tiff, 4, 4, $littleEndian);

        if ($ifd <= 0 || $ifd + 2 > strlen($tiff)) {
            return null;
        }

        $entries = $this->integer($tiff, $ifd, 2, $littleEndian);

        for ($entry = 0; $entry < $entries; $entry++) {
            $at = $ifd + 2 + ($entry * 12);

            if ($at + 12 > strlen($tiff)) {
                return null;
            }

            if ($this->integer($tiff, $at, 2, $littleEndian) === 0x0112) {
                return $this->integer($tiff, $at + 8, 2, $littleEndian);
            }
        }

        return null;
    }

    /**
     * Last resort for a format we do not parse ourselves. Still header-only:
     * GD reads the dimensions without decoding the pixels.
     *
     * @return array{width: int, height: int}|null
     */
    private function fallback(string $bytes): ?array
    {
        $size = @getimagesizefromstring($bytes);

        return $size === false ? null : $this->dimensions((int) $size[0], (int) $size[1]);
    }

    /**
     * @return array{width: int, height: int}|null
     */
    private function dimensions(int $width, int $height): ?array
    {
        return $width > 0 && $height > 0 ? ['width' => $width, 'height' => $height] : null;
    }

    private function integer(string $bytes, int $offset, int $size, bool $littleEndian = false): int
    {
        $slice = substr($bytes, $offset, $size);

        if (strlen($slice) < $size) {
            return 0;
        }

        $value = 0;

        foreach (str_split($littleEndian ? strrev($slice) : $slice) as $byte) {
            $value = ($value << 8) | ord($byte);
        }

        return $value;
    }
}
