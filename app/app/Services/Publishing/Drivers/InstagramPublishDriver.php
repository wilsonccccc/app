<?php

namespace App\Services\Publishing\Drivers;

use App\Contracts\PublishDriver;
use App\Enums\AccountCapability;
use App\Enums\MediaType;
use App\Enums\ReplyKind;
use App\Enums\ReplyTargetType;
use App\Models\Account;
use App\Services\OAuth\Concerns\DetectsScopeDenial;
use App\Support\PollStatus;
use App\Support\ReplyTarget;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class InstagramPublishDriver implements PublishDriver
{
    use DetectsScopeDenial;

    public function replyKind(): ?ReplyKind
    {
        return ReplyKind::Comment;
    }

    /**
     * Posts a text comment under the account's own published media (a media
     * target hits /{media-id}/comments) or replies to an existing comment (a
     * comment target hits /{comment-id}/replies — the inbox path). Requires
     * instagram_business_manage_comments (approved 2026-07-28; connections made
     * before then lack it until they reconnect). IG comments expose no
     * permalink, so it is always null.
     *
     * @param  array{content: string, media: \Illuminate\Support\Collection, topic_tag: ?string}  $payload
     * @return array{id: string, permalink: ?string}
     */
    public function publishReply(Account $account, array $payload, ReplyTarget $target): array
    {
        $session = json_decode($account->session, true);
        $edge = $target->targetType === ReplyTargetType::Comment ? 'replies' : 'comments';

        try {
            $response = Http::post("https://graph.instagram.com/v22.0/{$target->remoteId}/{$edge}", [
                'message' => $payload['content'],
                'access_token' => $session['access_token'],
            ])->throw()->json();
        } catch (\Throwable $e) {
            $this->recordScopeDenial($account, AccountCapability::FirstComment, $e);

            throw $e;
        }

        return ['id' => $response['id'], 'permalink' => null];
    }

    public function publish(Account $account, array $payload, ?string $replyToId = null): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];
        $sid = $account->sid;

        $media = $payload['media'];

        if ($media->isEmpty()) {
            throw new RuntimeException('Instagram requires at least one photo or video.');
        }

        if ($media->count() === 1) {
            $item = $media->first();
            $isImage = $item->type === MediaType::Image;

            $containerId = $this->createContainer($sid, $token, array_filter([
                'media_type' => $isImage ? 'IMAGE' : 'REELS',
                'caption' => $payload['content'],
                $isImage ? 'image_url' : 'video_url' => $item->url,
            ], fn ($v) => $v !== null));
        } else {
            $itemIds = [];

            foreach ($media as $item) {
                $isImage = $item->type === MediaType::Image;

                $itemId = $this->createContainer($sid, $token, [
                    'media_type' => $isImage ? 'IMAGE' : 'VIDEO',
                    $isImage ? 'image_url' : 'video_url' => $item->url,
                    'is_carousel_item' => true,
                ]);

                $this->waitUntilReady($token, $itemId);
                $itemIds[] = $itemId;
            }

            $containerId = $this->createContainer($sid, $token, array_filter([
                'media_type' => 'CAROUSEL',
                'caption' => $payload['content'],
                'children' => implode(',', $itemIds),
            ], fn ($v) => $v !== null));
        }

        $this->waitUntilReady($token, $containerId);

        $publishedId = $this->publishContainer($sid, $token, $containerId);
        $permalink = $this->fetchPermalink($token, $publishedId);

        return ['id' => $publishedId, 'permalink' => $permalink];
    }

    private function createContainer(string $sid, string $token, array $params): string
    {
        $response = Http::post("https://graph.instagram.com/v22.0/{$sid}/media", [
            ...$params,
            'access_token' => $token,
        ])->throw()->json();

        return $response['id'];
    }

    private function publishContainer(string $sid, string $token, string $containerId): string
    {
        $response = Http::post("https://graph.instagram.com/v22.0/{$sid}/media_publish", [
            'creation_id' => $containerId,
            'access_token' => $token,
        ])->throw()->json();

        return $response['id'];
    }

    private function fetchPermalink(string $token, string $postId): ?string
    {
        $response = Http::get("https://graph.instagram.com/v22.0/{$postId}", [
            'fields' => 'permalink',
            'access_token' => $token,
        ])->throw()->json();

        return $response['permalink'] ?? null;
    }

    private function waitUntilReady(string $token, string $containerId): void
    {
        PollStatus::request(fn () => Http::get("https://graph.instagram.com/v22.0/{$containerId}", [
            'fields' => 'status_code,status',
            'access_token' => $token,
        ])->throw()->json())
            ->onResolve(fn (array $r) => match (true) {
                $r['status_code'] === 'FINISHED' => 'success',
                in_array($r['status_code'], ['ERROR', 'EXPIRED']) => 'failed',
                default => null,
            })
            ->onFail(fn (array $r) => throw new RuntimeException(
                "Instagram container {$containerId} failed: {$r['status']}"
            ))
            ->every(2)
            ->attempts(60)
            ->timeout(fn () => throw new RuntimeException(
                "Instagram container {$containerId} timed out waiting for FINISHED status"
            ))
            ->start();
    }
}
