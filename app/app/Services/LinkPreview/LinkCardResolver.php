<?php

namespace App\Services\LinkPreview;

use Throwable;

/**
 * The card a post's body would unfurl to, resolved from the body itself.
 *
 * The composer already asks {@see LinkPreviewFetcher} this question while
 * someone is typing, but it asks it over HTTP and keeps the answer on the
 * client. A scheduled post is published days later by a queue worker that
 * never saw that answer, so publishing asks again — which also means a card
 * that has since been retitled goes out current rather than stale.
 */
class LinkCardResolver
{
    public function __construct(private readonly LinkPreviewFetcher $fetcher) {}

    /**
     * Nothing here is worth failing a publish over: a body with no link, a page
     * that will not load, and a host the guard refuses all answer the same way,
     * and the post goes out as plain text.
     *
     * @return array{url: string, title: ?string, description: ?string, image: ?string, site_name: ?string}|null
     */
    public function resolve(string $content): ?array
    {
        $url = $this->firstUrl($content);

        if ($url === null) {
            return null;
        }

        try {
            return $this->fetcher->fetch($url);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The first http(s) URL in the body — the one the platforms unfurl when a
     * post carries several. Mirrors `firstUrl()` in the composer's
     * resources/js/features/posts/domain/link-preview.ts, so the card shown
     * while writing is the card built at publish time.
     */
    public function firstUrl(string $content): ?string
    {
        if (preg_match('#https?://[^\s<>"\']+#i', $content, $matches) !== 1) {
            return null;
        }

        /** Trailing punctuation that ends a sentence rather than the URL inside it. */
        $url = (string) preg_replace('/[.,;:!?)\]}\'"]+$/', '', $matches[0]);

        return $url !== '' ? $url : null;
    }
}
