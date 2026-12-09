<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

/**
 * The URLs here are IP literals so {@see App\Services\LinkPreview\UrlGuard}
 * short-circuits its host resolution: the suite must not depend on DNS.
 */
const PUBLIC_URL = 'https://93.184.216.34/article';

it('returns the open graph card for a url', function () {
    Http::fake([
        '93.184.216.34/*' => Http::response(
            '<html><head>
                <meta property="og:title" content="A post worth sharing">
                <meta property="og:description" content="What it is about.">
                <meta property="og:image" content="/card.png">
                <meta property="og:site_name" content="Example">
            </head></html>',
            headers: ['Content-Type' => 'text/html; charset=utf-8'],
        ),
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/link-preview?url='.urlencode(PUBLIC_URL))
        ->assertOk()
        ->assertExactJson([
            'preview' => [
                'url' => PUBLIC_URL,
                'title' => 'A post worth sharing',
                'description' => 'What it is about.',
                'image' => 'https://93.184.216.34/card.png',
                'site_name' => 'Example',
            ],
        ]);
});

it('returns no preview for a host that is not publicly routable', function () {
    Http::fake();

    $this->actingAs(User::factory()->create())
        ->getJson('/link-preview?url='.urlencode('http://169.254.169.254/latest/meta-data/'))
        ->assertOk()
        ->assertExactJson(['preview' => null]);

    Http::assertNothingSent();
});

it('returns no preview when the response is not html', function () {
    Http::fake([
        '93.184.216.34/*' => Http::response('{"ok":true}', headers: ['Content-Type' => 'application/json']),
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/link-preview?url='.urlencode('https://93.184.216.34/data.json'))
        ->assertOk()
        ->assertExactJson(['preview' => null]);
});

it('returns no preview when the page cannot be fetched', function () {
    Http::fake([
        '93.184.216.34/*' => Http::response('nope', 500),
    ]);

    $this->actingAs(User::factory()->create())
        ->getJson('/link-preview?url='.urlencode('https://93.184.216.34/missing'))
        ->assertOk()
        ->assertExactJson(['preview' => null]);
});

it('rejects a url that is missing or not http', function (?string $url) {
    $this->actingAs(User::factory()->create())
        ->getJson('/link-preview'.($url === null ? '' : '?url='.urlencode($url)))
        ->assertUnprocessable();
})->with([
    'missing' => null,
    'not a url' => 'nope',
    'javascript' => 'javascript:alert(1)',
    'file' => 'file:///etc/passwd',
]);

it('requires authentication', function () {
    $this->getJson('/link-preview?url='.urlencode(PUBLIC_URL))->assertUnauthorized();
});
