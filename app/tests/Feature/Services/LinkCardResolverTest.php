<?php

use App\Services\LinkPreview\LinkCardResolver;
use Illuminate\Support\Facades\Http;

/**
 * The URL is an IP literal so {@see App\Services\LinkPreview\UrlGuard}
 * short-circuits its host resolution: the suite must not depend on DNS.
 */
const RESOLVER_URL = 'https://93.184.216.34/post';

beforeEach(function () {
    $this->resolver = app(LinkCardResolver::class);
});

describe('firstUrl', function () {
    it('returns null when there is no url', function () {
        expect($this->resolver->firstUrl('just some thoughts'))->toBeNull()
            ->and($this->resolver->firstUrl(''))->toBeNull();
    });

    it('takes the first url when the body has several', function () {
        expect($this->resolver->firstUrl('see https://one.example and https://two.example'))
            ->toBe('https://one.example');
    });

    it('finds a url anywhere in the body', function () {
        expect($this->resolver->firstUrl("thoughts below\n\nhttps://example.com/post"))
            ->toBe('https://example.com/post');
    });

    it('keeps query strings and fragments', function () {
        expect($this->resolver->firstUrl('https://example.com/p?utm_source=zilfu#top'))
            ->toBe('https://example.com/p?utm_source=zilfu#top');
    });

    it('drops punctuation that ends the sentence rather than the url', function () {
        expect($this->resolver->firstUrl('read this: https://example.com/post.'))
            ->toBe('https://example.com/post')
            ->and($this->resolver->firstUrl('(https://example.com/post)'))
            ->toBe('https://example.com/post');
    });

    it('ignores bare domains and other schemes', function () {
        expect($this->resolver->firstUrl('example.com is nice'))->toBeNull()
            ->and($this->resolver->firstUrl('ftp://example.com/file'))->toBeNull();
    });
});

describe('resolve', function () {
    it('returns the card for the first url in the body', function () {
        Http::fake([
            '93.184.216.34/*' => Http::response(
                '<html><head>
                    <meta property="og:title" content="A post worth sharing">
                    <meta property="og:image" content="/card.png">
                </head></html>',
                headers: ['Content-Type' => 'text/html'],
            ),
        ]);

        expect($this->resolver->resolve('read this: '.RESOLVER_URL))
            ->toMatchArray([
                'url' => RESOLVER_URL,
                'title' => 'A post worth sharing',
                'image' => 'https://93.184.216.34/card.png',
            ]);
    });

    it('resolves nothing for a body with no link, without reaching for the network', function () {
        Http::fake();

        expect($this->resolver->resolve('just some thoughts'))->toBeNull();

        Http::assertNothingSent();
    });

    it('swallows a refused host rather than letting it reach the caller', function () {
        Http::fake();

        expect($this->resolver->resolve('http://169.254.169.254/latest/meta-data/'))->toBeNull();

        Http::assertNothingSent();
    });
});
