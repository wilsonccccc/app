<?php

namespace App\Services\LinkPreview;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Psr\Http\Message\StreamInterface;
use Throwable;

/**
 * Resolves a URL pasted into the composer into the Open Graph card the
 * platforms would render for it.
 *
 * The whole request is attacker-influenced, so it is bounded on every axis:
 * {@see UrlGuard} decides where it may connect (initially and on each
 * redirect), and the timeout, redirect cap and body cap bound what a hostile
 * or merely enormous page can cost us.
 */
class LinkPreviewFetcher
{
    private const TIMEOUT_SECONDS = 5;

    private const MAX_REDIRECTS = 3;

    private const MAX_BYTES = 512_000;

    private const CACHE_HOURS = 24;

    private const USER_AGENT = 'ZilfuBot/1.0 (+https://zilfu.app; link preview)';

    public function __construct(
        private readonly UrlGuard $guard,
        private readonly MetadataParser $parser,
    ) {}

    /**
     * @return array{url: string, title: ?string, description: ?string, image: ?string, site_name: ?string}|null
     *
     * @throws InvalidArgumentException when the URL must not be fetched
     */
    public function fetch(string $url): ?array
    {
        $this->guard->assertFetchable($url);

        /**
         * A page with no card is worth caching too, otherwise every keystroke
         * past a card-less URL re-fetches it — hence the wrapper array, since
         * a cached `null` would look like a miss.
         */
        $cached = Cache::remember(
            'link-preview:'.sha1($url),
            now()->addHours(self::CACHE_HOURS),
            fn () => ['preview' => $this->scrape($url)],
        );

        return $cached['preview'];
    }

    /**
     * @return array{url: string, title: ?string, description: ?string, image: ?string, site_name: ?string}|null
     */
    private function scrape(string $url): ?array
    {
        $finalUrl = $url;

        try {
            $response = Http::withOptions([
                'stream' => true,
                'allow_redirects' => [
                    'max' => self::MAX_REDIRECTS,
                    'strict' => true,
                    'referer' => false,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => function ($request, $response, $uri) use (&$finalUrl): void {
                        $this->guard->assertFetchable((string) $uri);
                        $finalUrl = (string) $uri;
                    },
                ],
            ])
                ->timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept' => 'text/html,application/xhtml+xml',
                ])
                ->get($url);
        } catch (Throwable) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        if (! str_contains(strtolower((string) $response->header('Content-Type')), 'html')) {
            return null;
        }

        $html = $this->readCapped($response->toPsrResponse()->getBody());

        if ($html === '') {
            return null;
        }

        return ['url' => $finalUrl, ...$this->parser->parse($html, $finalUrl)];
    }

    /**
     * Reads at most {@see MAX_BYTES}, since the card metadata lives in the head
     * and nothing downstream needs the rest of the document.
     */
    private function readCapped(StreamInterface $body): string
    {
        $html = '';

        while (! $body->eof() && strlen($html) < self::MAX_BYTES) {
            $chunk = $body->read(8192);

            if ($chunk === '') {
                break;
            }

            $html .= $chunk;
        }

        return $html;
    }
}
