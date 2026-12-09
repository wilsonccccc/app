<?php

namespace App\Services\Import\Drivers;

use App\Contracts\ImportDriver;
use App\Enums\MediaType;
use App\Enums\PostKind;
use App\Models\Account;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class FacebookImportDriver implements ImportDriver
{
    private const FIELDS = 'id,message,permalink_url,created_time,status_type,attachments{media_type,type,media,target,subattachments}';

    public function fetch(Account $account, string $platformId): ?array
    {
        $token = json_decode($account->session, true)['access_token'];

        $item = Http::get("https://graph.facebook.com/v22.0/{$platformId}", [
            'fields' => self::FIELDS,
            'access_token' => $token,
        ])->throw()->json();

        return $this->normalize($item);
    }

    public function recent(Account $account, int $days): array
    {
        $token = json_decode($account->session, true)['access_token'];

        $posts = [];

        $response = Http::get("https://graph.facebook.com/v22.0/{$account->sid}/posts", [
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
            config('import.facebook.skip', [PostKind::Repost->value]),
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
            'permalink' => $item['permalink_url'] ?? null,
            'text' => $item['message'] ?? '',
            'published_at' => Carbon::parse($item['created_time']),
            'kind' => $kind,
            'media' => $this->mapMedia($item),
        ];
    }

    /** @param array<string, mixed> $item */
    private function classify(array $item): PostKind
    {
        return match (true) {
            ($item['status_type'] ?? null) === 'shared_story' => PostKind::Repost,
            default => PostKind::Original,
        };
    }

    /**
     * A post carries at most one attachment; multi-photo albums nest the
     * individual items under its subattachments edge.
     *
     * @param  array<string, mixed>  $item
     * @return array<int, array<string, mixed>>
     */
    private function mapMedia(array $item): array
    {
        $attachment = $item['attachments']['data'][0] ?? null;

        if (! $attachment) {
            return [];
        }

        $subattachments = $attachment['subattachments']['data'] ?? null;

        if (is_array($subattachments)) {
            return array_values(array_filter(array_map(
                fn (array $subattachment) => $this->mapMediaItem($subattachment),
                $subattachments,
            )));
        }

        $media = $this->mapMediaItem($attachment);

        return $media ? [$media] : [];
    }

    /**
     * Photos expose their CDN URL at media.image.src, videos at media.source
     * (absent on crossposted or rights-restricted videos, which are dropped).
     * Link and share attachments carry only a preview thumbnail, so they are
     * not media and the post imports as text-only.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function mapMediaItem(array $item): ?array
    {
        $attachmentType = $item['media_type'] ?? $item['type'] ?? '';

        $type = match (true) {
            $attachmentType === 'photo' => MediaType::Image,
            str_starts_with($attachmentType, 'video') => MediaType::Video,
            default => null,
        };

        $url = $type === MediaType::Video
            ? ($item['media']['source'] ?? null)
            : ($item['media']['image']['src'] ?? null);

        $sourceId = $item['target']['id'] ?? null;

        if (! $type || ! $url || ! $sourceId) {
            return null;
        }

        return [
            'source_id' => $sourceId,
            'type' => $type,
            'source_url' => $url,
            'mime' => null,
        ];
    }
}
