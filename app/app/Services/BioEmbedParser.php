<?php

namespace App\Services;

class BioEmbedParser
{
    /**
     * Parse a URL into a whitelisted embed definition.
     *
     * The iframe src is always rebuilt from extracted IDs — user input is
     * never passed through to the embed URL, so only the providers below
     * can ever be framed.
     *
     * @return array{provider: string, src: string, aspect: string|null, height: int|null}|null
     */
    public function parse(string $url): ?array
    {
        $parts = parse_url(trim($url));

        if (! isset($parts['host']) || ! in_array($parts['scheme'] ?? '', ['http', 'https'])) {
            return null;
        }

        $host = preg_replace('/^(www|m)\./', '', strtolower($parts['host']));
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        return match ($host) {
            'youtube.com', 'youtube-nocookie.com' => $this->youtube($path, $query),
            'youtu.be' => $this->youtubeVideo(ltrim($path, '/')),
            'vimeo.com' => $this->vimeo($path),
            'open.spotify.com' => $this->spotify($path),
            'soundcloud.com' => $this->soundcloud($path),
            default => null,
        };
    }

    /** @param  array<string, mixed>  $query */
    private function youtube(string $path, array $query): ?array
    {
        if ($path === '/watch' && is_string($query['v'] ?? null)) {
            return $this->youtubeVideo($query['v']);
        }

        if (preg_match('#^/(?:shorts|embed|live)/([A-Za-z0-9_-]{6,20})#', $path, $matches)) {
            return $this->youtubeVideo($matches[1]);
        }

        return null;
    }

    private function youtubeVideo(string $id): ?array
    {
        if (! preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id)) {
            return null;
        }

        return [
            'provider' => 'youtube',
            'src' => "https://www.youtube-nocookie.com/embed/{$id}",
            'aspect' => '16/9',
            'height' => null,
        ];
    }

    private function vimeo(string $path): ?array
    {
        if (! preg_match('#^/(\d+)$#', $path, $matches)) {
            return null;
        }

        return [
            'provider' => 'vimeo',
            'src' => "https://player.vimeo.com/video/{$matches[1]}",
            'aspect' => '16/9',
            'height' => null,
        ];
    }

    private function spotify(string $path): ?array
    {
        if (! preg_match('#^(?:/intl-[a-z]{2})?/(track|album|playlist|artist|show|episode)/([A-Za-z0-9]{15,30})#', $path, $matches)) {
            return null;
        }

        $height = match ($matches[1]) {
            'track' => 152,
            'episode' => 232,
            default => 352,
        };

        return [
            'provider' => 'spotify',
            'src' => "https://open.spotify.com/embed/{$matches[1]}/{$matches[2]}",
            'aspect' => null,
            'height' => $height,
        ];
    }

    private function soundcloud(string $path): ?array
    {
        if (! preg_match('#^/([\w-]+/(?:sets/)?[\w-]+)$#', $path, $matches)) {
            return null;
        }

        $canonical = urlencode("https://soundcloud.com/{$matches[1]}");

        return [
            'provider' => 'soundcloud',
            'src' => "https://w.soundcloud.com/player/?url={$canonical}&visual=false",
            'aspect' => null,
            'height' => 166,
        ];
    }
}
