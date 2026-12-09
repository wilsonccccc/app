<?php

namespace App\Services;

use Intervention\Image\Interfaces\EncodedImageInterface;
use Intervention\Image\Laravel\Facades\Image;

class ImageOptimizer
{
    /**
     * @return array{encoded: EncodedImageInterface, width: int, height: int}
     */
    public function optimize(string $contents): array
    {
        $image = Image::read($contents)->scaleDown(1080, 1920);

        return [
            'encoded' => $image->toJpeg(quality: 80),
            'width' => $image->width(),
            'height' => $image->height(),
        ];
    }
}
