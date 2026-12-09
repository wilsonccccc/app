<?php

use App\Services\LinkPreview\ThumbnailFetcher;
use Illuminate\Support\Facades\Http;

/**
 * The URLs are IP literals so {@see App\Services\LinkPreview\UrlGuard}
 * short-circuits its host resolution: the suite must not depend on DNS.
 */
const IMAGE_URL = 'https://93.184.216.34/card.png';

beforeEach(function () {
    $this->fetcher = app(ThumbnailFetcher::class);
});

it('returns the bytes and the type the image was served as', function () {
    Http::fake([
        '93.184.216.34/*' => Http::response('png-bytes', headers: ['Content-Type' => 'image/png; charset=binary']),
    ]);

    expect($this->fetcher->fetch(IMAGE_URL, 1024))
        ->toBe(['bytes' => 'png-bytes', 'mime' => 'image/png']);
});

it('refuses a host that is not publicly routable', function () {
    Http::fake();

    expect($this->fetcher->fetch('http://169.254.169.254/latest/meta-data/', 1024))->toBeNull();

    Http::assertNothingSent();
});

it('skips a format LinkedIn will not decode rather than uploading it to be refused', function () {
    Http::fake([
        '93.184.216.34/*' => Http::response('webp-bytes', headers: ['Content-Type' => 'image/webp']),
    ]);

    expect($this->fetcher->fetch('https://93.184.216.34/card.webp', 1024))->toBeNull();
});

it('skips a response that is not an image at all', function () {
    Http::fake([
        '93.184.216.34/*' => Http::response('<html></html>', headers: ['Content-Type' => 'text/html']),
    ]);

    expect($this->fetcher->fetch(IMAGE_URL, 1024))->toBeNull();
});

it('abandons an image over the cap rather than uploading half of one', function () {
    Http::fake([
        '93.184.216.34/*' => Http::response(str_repeat('x', 2048), headers: ['Content-Type' => 'image/png']),
    ]);

    expect($this->fetcher->fetch(IMAGE_URL, 1024))->toBeNull();
});

it('returns nothing when the image cannot be fetched', function () {
    Http::fake([
        '93.184.216.34/*' => Http::response('', 404),
    ]);

    expect($this->fetcher->fetch(IMAGE_URL, 1024))->toBeNull();
});
