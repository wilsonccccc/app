<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;

class AvatarUploader
{
    public function upload(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $path = Str::of('images/')->append(Str::uuid())->append('.jpg');

        Storage::disk('s3')->put($path->toString(), Image::read(Http::get($url)->body())->toJpeg(quality: 80)->toString());

        return $path->toString();
    }
}
