<?php

namespace App\Services\Publishing\Drivers;

use App\Contracts\PublishDriver;
use App\Enums\MediaType;
use App\Enums\ReplyKind;
use App\Models\Account;
use App\Support\PollStatus;
use App\Support\ReplyTarget;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

class ThreadsPublishDriver implements PublishDriver
{
    /** @var list<int> */
    private const PUBLISH_PROPAGATION_RETRY_DELAYS = [5, 10];

    public function replyKind(): ?ReplyKind
    {
        return ReplyKind::Thread;
    }

    /**
     * Threads replies are the same primitive as a top-level post carrying a
     * `reply_to_id`, so we reuse the publish path with the parent's remote id.
     *
     * @param  array{content: string, media: \Illuminate\Support\Collection, topic_tag: ?string}  $payload
     * @return array{id: string, permalink: ?string}
     */
    public function publishReply(Account $account, array $payload, ReplyTarget $target): array
    {
        return $this->publish($account, $payload, $target->remoteId);
    }

    public function publish(Account $account, array $payload, ?string $replyToId = null): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];
        $sid = $account->sid;

        $media = $payload['media'];

        if ($media->isEmpty()) {
            $containerId = $this->createContainer($sid, $token, array_filter([
                'media_type' => 'TEXT',
                'text' => $payload['content'],
                'reply_to_id' => $replyToId,
                'topic_tag' => $payload['topic_tag'] ?? null,
            ], fn ($v) => $v !== null));
        } elseif ($media->count() === 1) {
            $item = $media->first();
            $isImage = $item->type === MediaType::Image;

            $containerId = $this->createContainer($sid, $token, array_filter([
                'media_type' => $isImage ? 'IMAGE' : 'VIDEO',
                'text' => $payload['content'],
                $isImage ? 'image_url' : 'video_url' => $item->url,
                'reply_to_id' => $replyToId,
                'topic_tag' => $payload['topic_tag'] ?? null,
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
                'text' => $payload['content'],
                'children' => implode(',', $itemIds),
                'reply_to_id' => $replyToId,
                'topic_tag' => $payload['topic_tag'] ?? null,
            ], fn ($v) => $v !== null));
        }

        $this->waitUntilReady($token, $containerId);

        $publishedId = $this->publishContainer($sid, $token, $containerId);
        $permalink = $this->fetchPermalink($token, $publishedId);

        return ['id' => $publishedId, 'permalink' => $permalink];
    }

    private function createContainer(string $sid, string $token, array $params): string
    {
        $response = Http::post("https://graph.threads.net/v1.0/{$sid}/threads", [
            ...$params,
            'access_token' => $token,
        ])->throw()->json();

        return $response['id'];
    }

    private function publishContainer(string $sid, string $token, string $containerId): string
    {
        foreach ([0, ...self::PUBLISH_PROPAGATION_RETRY_DELAYS] as $attempt => $delay) {
            if ($delay > 0) {
                Sleep::for($delay)->seconds();
            }

            try {
                $response = Http::post("https://graph.threads.net/v1.0/{$sid}/threads_publish", [
                    'creation_id' => $containerId,
                    'access_token' => $token,
                ])->throw()->json();

                return $response['id'];
            } catch (RequestException $e) {
                $hasAnotherAttempt = $attempt < count(self::PUBLISH_PROPAGATION_RETRY_DELAYS);

                if (! $hasAnotherAttempt || ! $this->containerIsPendingPropagation($e)) {
                    throw $e;
                }
            }
        }

        throw new \LogicException('Threads publish attempts were exhausted without a response.');
    }

    /**
     * Threads can report FINISHED before the publish endpoint resolves a container.
     * Retry only the pending-propagation error; other rejections use queue retries.
     */
    private function containerIsPendingPropagation(RequestException $e): bool
    {
        return $e->response->status() === 400
            && $e->response->json('error.code') === 24
            && $e->response->json('error.error_subcode') === 4279009;
    }

    private function fetchPermalink(string $token, string $postId): ?string
    {
        $response = Http::get("https://graph.threads.net/v1.0/{$postId}", [
            'fields' => 'permalink',
            'access_token' => $token,
        ])->throw()->json();

        return $response['permalink'] ?? null;
    }

    private function waitUntilReady(string $token, string $containerId): void
    {
        PollStatus::request(fn () => Http::get("https://graph.threads.net/v1.0/{$containerId}", [
            'fields' => 'status,error_message',
            'access_token' => $token,
        ])->throw()->json())
            ->onResolve(fn (array $r) => match (true) {
                $r['status'] === 'FINISHED' => 'success',
                in_array($r['status'], ['ERROR', 'EXPIRED']) => 'failed',
                default => null,
            })
            ->onFail(fn (array $r) => throw new \RuntimeException(
                "Threads container {$containerId} failed: {$r['error_message']}"
            ))
            ->every(5)
            ->attempts(60)
            ->timeout(fn () => throw new \RuntimeException(
                "Threads container {$containerId} timed out waiting for FINISHED status"
            ))
            ->start();
    }
}
