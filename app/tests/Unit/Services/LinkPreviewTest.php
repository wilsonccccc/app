<?php

use App\Services\LinkPreview\MetadataParser;
use App\Services\LinkPreview\UrlGuard;

describe('UrlGuard', function () {
    it('allows a publicly routable host', function () {
        expect(fn () => app(UrlGuard::class)->assertFetchable('https://1.1.1.1/post'))
            ->not->toThrow(InvalidArgumentException::class);
    });

    it('refuses a non-http scheme', function () {
        expect(fn () => app(UrlGuard::class)->assertFetchable('file:///etc/passwd'))
            ->toThrow(InvalidArgumentException::class);
    });

    it('refuses loopback, private and link-local addresses', function (string $url) {
        expect(fn () => app(UrlGuard::class)->assertFetchable($url))
            ->toThrow(InvalidArgumentException::class);
    })->with([
        'loopback' => 'http://127.0.0.1/',
        'loopback by name' => 'http://localhost/',
        'private class A' => 'http://10.0.0.5/',
        'private class B' => 'http://172.16.4.1/',
        'private class C' => 'http://192.168.1.1/',
        'cloud metadata' => 'http://169.254.169.254/latest/meta-data/',
        'ipv6 loopback' => 'http://[::1]/',
        'ipv6 unique local' => 'http://[fd00::1]/',
    ]);

    it('refuses a malformed URL', function () {
        expect(fn () => app(UrlGuard::class)->assertFetchable('not-a-url'))
            ->toThrow(InvalidArgumentException::class);
    });
});

describe('MetadataParser', function () {
    it('prefers open graph tags', function () {
        $html = <<<'HTML'
        <html><head>
            <title>Fallback title</title>
            <meta property="og:title" content="Open Graph title">
            <meta property="og:description" content="Open Graph description">
            <meta property="og:image" content="https://cdn.example.com/card.png">
            <meta property="og:site_name" content="Example">
        </head><body></body></html>
        HTML;

        expect(app(MetadataParser::class)->parse($html, 'https://example.com/post'))->toBe([
            'title' => 'Open Graph title',
            'description' => 'Open Graph description',
            'image' => 'https://cdn.example.com/card.png',
            'site_name' => 'Example',
        ]);
    });

    it('falls back to twitter tags and the document head', function () {
        $html = <<<'HTML'
        <html><head>
            <title>Fallback title</title>
            <meta name="description" content="Plain description">
            <meta name="twitter:image" content="/card.png">
        </head><body></body></html>
        HTML;

        expect(app(MetadataParser::class)->parse($html, 'https://example.com/blog/post'))->toBe([
            'title' => 'Fallback title',
            'description' => 'Plain description',
            'image' => 'https://example.com/card.png',
            'site_name' => 'example.com',
        ]);
    });

    it('resolves a relative image against the page it came from', function (string $image, string $expected) {
        $html = sprintf('<html><head><meta property="og:image" content="%s"></head></html>', $image);

        expect(app(MetadataParser::class)->parse($html, 'https://example.com/blog/post')['image'])
            ->toBe($expected);
    })->with([
        'root relative' => ['/card.png', 'https://example.com/card.png'],
        'document relative' => ['card.png', 'https://example.com/blog/card.png'],
        'protocol relative' => ['//cdn.example.com/card.png', 'https://cdn.example.com/card.png'],
        'absolute' => ['https://cdn.example.com/card.png', 'https://cdn.example.com/card.png'],
    ]);

    it('returns nulls for a page with no metadata', function () {
        expect(app(MetadataParser::class)->parse('<html><body>hi</body></html>', 'https://example.com'))
            ->toBe([
                'title' => null,
                'description' => null,
                'image' => null,
                'site_name' => 'example.com',
            ]);
    });
});
