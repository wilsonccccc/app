<?php

namespace App\Services\Import\Drivers;

use App\Contracts\ImportDriver;
use App\Enums\MediaType;
use App\Enums\PostKind;
use App\Models\Account;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class InstagramImportDriver implements ImportDriver
{
    private const FIELDS = 'id,caption,media_type,media_url,permalink,timestamp,thumbnail_url,children{id,media_type,media_url,thumbnail_url}';

    public function fetch(Account $account, string $platformId): ?array
    {
        $token = json_decode($account->session, true)['access_token'];

        $item = Http::get("https://graph.instagram.com/v22.0/{$platformId}", [
            'fields' => self::FIELDS,
            'access_token' => $token,
        ])->throw()->json();

        return $this->normalize($item);
    }

    public function recent(Account $account, int $days): array
    {
        $token = json_decode($account->session, true)['access_token'];

        $posts = [];

        $response = Http::get("https://graph.instagram.com/v22.0/{$account->sid}/media", [
            'fields' => self::FIELDS,
            'since' => now()->subDays($days)->timestamp,
            'until' => now()->timestamp,
            'limit' => 100,
            'access_token' => $token,
        ])->throw()->json();

        while (true) {
            foreach ($response['data'] ?? [] as $item) {
                if ($normalized = $this->normalize($item)) {
                    $posts[] = $normalized;
                }
            }

            $next = $response['paging']['next'] ?? null;

            if (! $next) {
                break;
            }

            $response = Http::get($next)->throw()->json();
        }

        return $posts;
    }

    public function skips(): array
    {
        return array_values(array_filter(array_map(
            fn (string $kind) => PostKind::tryFrom($kind),
            config('import.instagram.skip', []),
        )));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function normalize(array $item): ?array
    {
        if (in_array(PostKind::Original, $this->skips(), true)) {
            return null;
        }

        return [
            'platform_id' => $item['id'],
            'permalink' => $item['permalink'] ?? null,
            'text' => $item['caption'] ?? '',
            'published_at' => Carbon::parse($item['timestamp']),
            'kind' => PostKind::Original,
            'media' => $this->mapMedia($item),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<int, array<string, mixed>>
     */
    private function mapMedia(array $item): array
    {
        $children = $item['children']['data'] ?? null;

        if (is_array($children)) {
            return array_values(array_filter(array_map(
                fn (array $child) => $this->mapMediaItem($child),
                $children,
            )));
        }

        $media = $this->mapMediaItem($item);

        return $media ? [$media] : [];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function mapMediaItem(array $item): ?array
    {
        $type = match ($item['media_type'] ?? null) {
            'IMAGE' => MediaType::Image,
            'VIDEO' => MediaType::Video,
            default => null,
        };

        if (! $type || empty($item['media_url'])) {
            return null;
        }

        return [
            'source_id' => $item['id'],
            'type' => $type,
            'source_url' => $item['media_url'],
            'mime' => null,
        ];
    }
}
