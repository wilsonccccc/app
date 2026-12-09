<?php

namespace App\Services\Import\Drivers;

use App\Contracts\ImportDriver;
use App\Enums\AccountCapability;
use App\Enums\MediaType;
use App\Enums\PostKind;
use App\Models\Account;
use App\Services\OAuth\Concerns\DetectsScopeDenial;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class ThreadsImportDriver implements ImportDriver
{
    use DetectsScopeDenial;

    private const FIELDS = 'id,media_type,media_url,permalink,text,timestamp,thumbnail_url,is_quote_post,replied_to,children{id,media_type,media_url,thumbnail_url}';

    public function fetch(Account $account, string $platformId): ?array
    {
        $token = json_decode($account->session, true)['access_token'];

        $item = Http::get("https://graph.threads.net/v1.0/{$platformId}", [
            'fields' => self::FIELDS,
            'access_token' => $token,
        ])->throw()->json();

        return $this->normalize($item);
    }

    public function recent(Account $account, int $days): array
    {
        $token = json_decode($account->session, true)['access_token'];

        $posts = [];

        try {
            $response = Http::get("https://graph.threads.net/v1.0/{$account->sid}/threads", [
                'fields' => self::FIELDS,
                'since' => now()->subDays($days)->timestamp,
                'until' => now()->timestamp,
                'limit' => 100,
                'access_token' => $token,
            ])->throw()->json();
        } catch (\Throwable $e) {
            // FIELDS asks for `replied_to`, which threads_read_replies makes
            // visible. A token predating that scope is refused here, and this
            // is the only place Threads ever tells us — it reports nothing at
            // connect and has no permissions endpoint to ask.
            $this->recordScopeDenial($account, AccountCapability::PostImport, $e);

            throw $e;
        }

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
            config('import.threads.skip', [PostKind::Reply->value, PostKind::Repost->value]),
        )));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function normalize(array $item): ?array
    {
        $kind = $this->classify($item);

        if (in_array($kind, $this->skips(), true)) {
            return null;
        }

        return [
            'platform_id' => $item['id'],
            'permalink' => $item['permalink'] ?? null,
            'text' => $item['text'] ?? '',
            'published_at' => Carbon::parse($item['timestamp']),
            'kind' => $kind,
            'media' => $this->mapMedia($item),
        ];
    }

    /** @param array<string, mixed> $item */
    private function classify(array $item): PostKind
    {
        return match (true) {
            ($item['media_type'] ?? null) === 'REPOST_FACADE' => PostKind::Repost,
            ! empty($item['replied_to']) => PostKind::Reply,
            ($item['is_quote_post'] ?? false) === true => PostKind::Quote,
            default => PostKind::Original,
        };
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
