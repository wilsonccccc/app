<?php

namespace App\Services\LinkPreview;

use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;
use Throwable;

/**
 * Downloads a link card's image so it can be handed to a network that will not
 * go and fetch one itself.
 *
 * LinkedIn is the network that needs this: its Posts API refuses to scrape a
 * URL, so a card's picture has to be uploaded as an asset before the post can
 * carry it. The image address comes off a page we do not control, which makes
 * it exactly as attacker-influenced as the page address was — so it goes
 * through the same {@see UrlGuard}, up front and on every redirect, and is
 * bounded the same way on time and size.
 */
class ThumbnailFetcher
{
    private const TIMEOUT_SECONDS = 5;

    private const MAX_REDIRECTS = 3;

    /**
     * What LinkedIn's Images API documents it will decode. A card served as
     * WebP or AVIF — which a modern site is quite likely to do — is skipped
     * rather than uploaded and refused, because a card without a picture is
     * worth more than a publish that fails over one.
     */
    private const MIMES = ['image/jpeg', 'image/png', 'image/gif'];

    public function __construct(private readonly UrlGuard $guard) {}

    /**
     * @return array{bytes: string, mime: string}|null
     */
    public function fetch(string $url, int $maxBytes): ?array
    {
        try {
            $this->guard->assertFetchable($url);

            $response = Http::withOptions([
                'stream' => true,
                'allow_redirects' => [
                    'max' => self::MAX_REDIRECTS,
                    'strict' => true,
                    'referer' => false,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => fn ($request, $response, $uri) => $this->guard->assertFetchable((string) $uri),
                ],
            ])
                ->timeout(self::TIMEOUT_SECONDS)
                ->withHeaders(['Accept' => 'image/*'])
                ->get($url);
        } catch (Throwable) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        $mime = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

        if (! in_array($mime, self::MIMES, true)) {
            return null;
        }

        $bytes = $this->readCapped($response->toPsrResponse()->getBody(), $maxBytes);

        return $bytes !== null ? ['bytes' => $bytes, 'mime' => $mime] : null;
    }

    /**
     * Reads the whole image or nothing. Unlike the HTML the card metadata is
     * parsed out of, half a picture is not a smaller picture — it is a corrupt
     * one — so going over the cap abandons the download rather than truncating
     * it.
     */
    private function readCapped(StreamInterface $body, int $maxBytes): ?string
    {
        $bytes = '';

        while (! $body->eof()) {
            $chunk = $body->read(8192);

            if ($chunk === '') {
                break;
            }

            $bytes .= $chunk;

            if (strlen($bytes) > $maxBytes) {
                return null;
            }
        }

        return $bytes !== '' ? $bytes : null;
    }
}
