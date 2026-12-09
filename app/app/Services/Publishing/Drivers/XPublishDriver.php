<?php

namespace App\Services\Publishing\Drivers;

use App\Contracts\PublishDriver;
use App\Enums\MediaType;
use App\Exceptions\PostUnpublishableException;
use App\Models\Account;
use App\Services\Publishing\Drivers\Concerns\WithoutReplies;
use App\Support\PollStatus;
use App\Support\XCharacterCounter;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class XPublishDriver implements PublishDriver
{
    use WithoutReplies;

    private const CHUNK_SIZE = 1048576;

    public function publish(Account $account, array $payload, ?string $replyToId = null): array
    {
        $content = $payload['content'] ?? '';
        $weightedLength = XCharacterCounter::count($content);

        if ($weightedLength > XCharacterCounter::LIMIT) {
            throw new PostUnpublishableException(
                "X counts this post as {$weightedLength} characters, over its 280-character limit. Shorten it before retrying."
            );
        }

        $session = json_decode($account->session, true);
        $token = $session['access_token'];
        $media = $payload['media'];

        $mediaIds = [];

        foreach ($media as $item) {
            $mediaIds[] = $this->uploadMedia($token, $item);
        }

        $body = ['text' => $content];

        if (! empty($mediaIds)) {
            $body['media'] = ['media_ids' => $mediaIds];
        }

        if ($replyToId) {
            $body['reply'] = ['in_reply_to_tweet_id' => $replyToId];
        }

        $response = Http::withToken($token)
            ->post('https://api.x.com/2/tweets', $body)
            ->throw()
            ->json();

        $id = $response['data']['id'];

        return [
            'id' => $id,
            'permalink' => "https://x.com/{$account->handler}/status/{$id}",
        ];
    }

    private function uploadMedia(string $token, $item): string
    {
        $bytes = Http::get($item->url)->throw()->body();
        $totalBytes = strlen($bytes);
        $isVideo = $item->type === MediaType::Video;
        $mimeType = $isVideo ? 'video/mp4' : 'image/webp';
        $category = $isVideo ? 'tweet_video' : 'tweet_image';

        $initResponse = Http::withToken($token)
            ->post('https://api.x.com/2/media/upload/initialize', [
                'media_type' => $mimeType,
                'media_category' => $category,
                'total_bytes' => $totalBytes,
            ])
            ->throw()
            ->json();

        $mediaId = $initResponse['media_id']
            ?? $initResponse['data']['id']
            ?? $initResponse['data']['media_id']
            ?? throw new RuntimeException('X media initialize did not return a media_id');

        $segmentIndex = 0;

        for ($offset = 0; $offset < $totalBytes; $offset += self::CHUNK_SIZE) {
            $chunk = substr($bytes, $offset, self::CHUNK_SIZE);

            Http::withToken($token)
                ->attach('media', $chunk, "chunk-{$segmentIndex}")
                ->post("https://api.x.com/2/media/upload/{$mediaId}/append", [
                    'segment_index' => $segmentIndex,
                ])
                ->throw();

            $segmentIndex++;
        }

        // X rejects the request unless the body is a JSON *object*; a bodyless
        // post encodes the default empty array as [] and 400s.
        $finalizeResponse = Http::withToken($token)
            ->post("https://api.x.com/2/media/upload/{$mediaId}/finalize", (object) [])
            ->throw()
            ->json();

        if (isset($finalizeResponse['data']['processing_info'])) {
            $this->waitUntilProcessed($token, $mediaId);
        }

        return $mediaId;
    }

    private function waitUntilProcessed(string $token, string $mediaId): void
    {
        PollStatus::request(fn () => Http::withToken($token)
            ->get('https://api.x.com/2/media/upload', ['media_id' => $mediaId])
            ->throw()
            ->json())
            ->onResolve(fn (array $r) => match ($r['data']['processing_info']['state'] ?? null) {
                'succeeded' => 'success',
                'failed' => 'failed',
                default => null,
            })
            ->onFail(fn (array $r) => throw new RuntimeException(
                "X media upload {$mediaId} failed: ".($r['data']['processing_info']['error']['message'] ?? 'unknown')
            ))
            ->every(3)
            ->timeout(fn () => throw new RuntimeException(
                "X media upload {$mediaId} timed out waiting for succeeded status"
            ))
            ->start();
    }
}
