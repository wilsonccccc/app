<?php

namespace App\Services\LinkPreview;

use Dom\HTMLDocument;
use Throwable;

/**
 * Pulls the Open Graph card out of a fetched page, falling back the way the
 * platforms do: og:* first, then twitter:*, then the plain HTML head.
 *
 * PHP 8.4's HTML5 parser handles the encoding and the malformed markup that
 * real pages ship, so this needs no scraping dependency.
 */
class MetadataParser
{
    private const MAX_TITLE_LENGTH = 300;

    private const MAX_DESCRIPTION_LENGTH = 500;

    /**
     * @return array{title: ?string, description: ?string, image: ?string, site_name: ?string}
     */
    public function parse(string $html, string $baseUrl): array
    {
        try {
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        } catch (Throwable) {
            return ['title' => null, 'description' => null, 'image' => null, 'site_name' => null];
        }

        $image = $this->meta($document, ['og:image', 'og:image:url', 'twitter:image']);

        return [
            'title' => $this->clean(
                $this->meta($document, ['og:title', 'twitter:title'])
                    ?? $document->querySelector('title')?->textContent,
                self::MAX_TITLE_LENGTH,
            ),
            'description' => $this->clean(
                $this->meta($document, ['og:description', 'twitter:description', 'description']),
                self::MAX_DESCRIPTION_LENGTH,
            ),
            'image' => $image !== null ? $this->absolute($image, $baseUrl) : null,
            'site_name' => $this->meta($document, ['og:site_name'])
                ?? (parse_url($baseUrl, PHP_URL_HOST) ?: null),
        ];
    }

    /**
     * Open Graph puts its value on `property`, Twitter on `name`, and plenty of
     * pages mix the two — so each key is tried against both.
     *
     * @param  list<string>  $keys
     */
    private function meta(HTMLDocument $document, array $keys): ?string
    {
        foreach ($keys as $key) {
            foreach (['property', 'name'] as $attribute) {
                $value = $document
                    ->querySelector(sprintf('meta[%s="%s"]', $attribute, $key))
                    ?->getAttribute('content');

                if ($cleaned = $this->clean($value, self::MAX_DESCRIPTION_LENGTH)) {
                    return $cleaned;
                }
            }
        }

        return null;
    }

    private function clean(?string $value, int $limit): ?string
    {
        $value = trim((string) preg_replace('/\s+/', ' ', $value ?? ''));

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $limit);
    }

    /**
     * Resolves a card image against the page it came from. Anything that is not
     * already absolute is rebuilt from the base URL's origin, which also means a
     * `javascript:` value can never survive as a usable image source.
     */
    private function absolute(string $url, string $baseUrl): ?string
    {
        if (preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        $base = parse_url($baseUrl);

        if (! is_array($base) || ! isset($base['scheme'], $base['host'])) {
            return null;
        }

        if (str_starts_with($url, '//')) {
            return $base['scheme'].':'.$url;
        }

        $origin = $base['scheme'].'://'.$base['host'].(isset($base['port']) ? ':'.$base['port'] : '');

        if (str_starts_with($url, '/')) {
            return $origin.$url;
        }

        $path = $base['path'] ?? '/';
        $directory = substr($path, 0, (int) strrpos($path, '/') + 1);

        return $origin.($directory ?: '/').$url;
    }
}
