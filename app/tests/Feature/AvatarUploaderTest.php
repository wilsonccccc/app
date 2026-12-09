<?php

use App\Services\AvatarUploader;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('downloads converts and uploads avatar to s3', function () {
    Storage::fake('s3');

    $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');

    Http::fake([
        'example.com/avatar.jpg' => Http::response($pixel),
    ]);

    $path = app(AvatarUploader::class)->upload('https://example.com/avatar.jpg');

    expect($path)->toStartWith('images/')->toEndWith('.jpg');
    Storage::disk('s3')->assertExists($path);
});

it('returns null when url is null', function () {
    $path = app(AvatarUploader::class)->upload(null);

    expect($path)->toBeNull();
});
