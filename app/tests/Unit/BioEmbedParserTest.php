<?php

use App\Services\BioEmbedParser;

it('parses supported embed urls', function (string $url, string $provider, string $src) {
    $embed = (new BioEmbedParser)->parse($url);

    expect($embed)->not->toBeNull()
        ->and($embed['provider'])->toBe($provider)
        ->and($embed['src'])->toBe($src);
})->with([
    'youtube watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'],
    'youtube short url' => ['https://youtu.be/dQw4w9WgXcQ', 'youtube', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'],
    'youtube shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', 'youtube', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'],
    'youtube mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'],
    'vimeo' => ['https://vimeo.com/76979871', 'vimeo', 'https://player.vimeo.com/video/76979871'],
    'spotify track' => ['https://open.spotify.com/track/4cOdK2wGLETKBW3PvgPWqT', 'spotify', 'https://open.spotify.com/embed/track/4cOdK2wGLETKBW3PvgPWqT'],
    'spotify intl track' => ['https://open.spotify.com/intl-it/track/4cOdK2wGLETKBW3PvgPWqT', 'spotify', 'https://open.spotify.com/embed/track/4cOdK2wGLETKBW3PvgPWqT'],
    'spotify playlist' => ['https://open.spotify.com/playlist/37i9dQZF1DXcBWIGoYBM5M', 'spotify', 'https://open.spotify.com/embed/playlist/37i9dQZF1DXcBWIGoYBM5M'],
    'soundcloud track' => ['https://soundcloud.com/forss/flickermood', 'soundcloud', 'https://w.soundcloud.com/player/?url='.urlencode('https://soundcloud.com/forss/flickermood').'&visual=false'],
]);

it('sets aspect ratio for video providers and height for audio providers', function () {
    $parser = new BioEmbedParser;

    expect($parser->parse('https://www.youtube.com/watch?v=dQw4w9WgXcQ'))
        ->aspect->toBe('16/9')
        ->height->toBeNull();

    expect($parser->parse('https://open.spotify.com/track/4cOdK2wGLETKBW3PvgPWqT'))
        ->aspect->toBeNull()
        ->height->toBe(152);

    expect($parser->parse('https://open.spotify.com/playlist/37i9dQZF1DXcBWIGoYBM5M'))
        ->height->toBe(352);

    expect($parser->parse('https://soundcloud.com/forss/flickermood'))
        ->height->toBe(166);
});

it('rejects unsupported or malformed urls', function (string $url) {
    expect((new BioEmbedParser)->parse($url))->toBeNull();
})->with([
    'arbitrary site' => 'https://example.com/video/123',
    'youtube lookalike' => 'https://youtube.com.evil.com/watch?v=dQw4w9WgXcQ',
    'youtube without id' => 'https://www.youtube.com/watch',
    'youtube invalid id' => 'https://www.youtube.com/watch?v=<script>',
    'vimeo non-numeric' => 'https://vimeo.com/not-a-video',
    'spotify unknown type' => 'https://open.spotify.com/concert/4cOdK2wGLETKBW3PvgPWqT',
    'soundcloud profile only' => 'https://soundcloud.com/forss',
    'javascript scheme' => 'javascript:alert(1)',
    'no scheme' => 'www.youtube.com/watch?v=dQw4w9WgXcQ',
]);
