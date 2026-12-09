<?php

namespace App\Services\Publishing\Drivers;

use App\Contracts\PublishDriver;
use App\Enums\MediaType;
use App\Models\Account;
use App\Services\Publishing\Drivers\Concerns\WithoutReplies;
use App\Support\PollStatus;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PinterestPublishDriver implements PublishDriver
{
    use WithoutReplies;

    public function publish(Account $account, array $payload, ?string $replyToId = null): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];
        $media = $payload['media'];
        $metadata = $payload['metadata'] ?? [];
        $boardId = $metadata['board_id'] ?? null;

        if ($media->isEmpty()) {
            throw new RuntimeException('Pinterest requires at least one image or video.');
        }

        if (! $boardId) {
            throw new RuntimeException('Pinterest requires a board_id.');
        }

        $firstItem = $media->first();

        if ($firstItem->type === MediaType::Video) {
            $coverImage = $media->first(fn ($m) => $m->type === MediaType::Image);
            $coverUrl = $coverImage?->url ?? ($metadata['cover_image_url'] ?? null);

            return $this->publishVideo($token, $firstItem->url, $payload['content'], $boardId, $coverUrl, $metadata);
        }

        return $this->publishImage($token, $firstItem->url, $payload['content'], $boardId, $metadata);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{id: string, permalink: ?string}
     */
    private function publishImage(string $token, string $imageUrl, ?string $content, string $boardId, array $metadata): array
    {
        $body = [
            'board_id' => $boardId,
            'media_source' => [
                'source_type' => 'image_url',
                'url' => $imageUrl,
            ],
        ];

        if ($content) {
            $body['description'] = $content;
        }

        if (! empty($metadata['title'])) {
            $body['title'] = $metadata['title'];
        }

        if (! empty($metadata['link'])) {
            $body['link'] = $metadata['link'];
        }

        $response = Http::withToken($token)
            ->post('https://api.pinterest.com/v5/pins', $body)
            ->throw()
            ->json();

        $id = $response['id'];

        return [
            'id' => $id,
            'permalink' => "https://www.pinterest.com/pin/{$id}/",
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{id: string, permalink: ?string}
     */
    private function publishVideo(string $token, string $videoUrl, ?string $content, string $boardId, ?string $coverImageUrl, array $metadata): array
    {
        $registerResponse = Http::withToken($token)
            ->post('https://api.pinterest.com/v5/media', [
                'media_type' => 'video',
            ])
            ->throw()
            ->json();

        $mediaId = $registerResponse['media_id'];
        $uploadUrl = $registerResponse['upload_url'];
        $uploadParameters = $registerResponse['upload_parameters'] ?? [];

        $videoContents = Http::get($videoUrl)->throw()->body();

        Http::asMultipart()
            ->post($uploadUrl, [
                ...collect($uploadParameters)->map(fn ($value, $key) => [
                    'name' => $key,
                    'contents' => $value,
                ])->values()->all(),
                [
                    'name' => 'file',
                    'contents' => $videoContents,
                    'filename' => 'video.mp4',
                ],
            ])
            ->throw();

        $this->waitUntilUploaded($token, $mediaId);

        $mediaSource = [
            'source_type' => 'video_id',
            'media_id' => $mediaId,
        ];

        if (! $coverImageUrl) {
            throw new RuntimeException('Pinterest video pins require a cover image.');
        }

        $mediaSource['cover_image_url'] = $coverImageUrl;

        $body = [
            'board_id' => $boardId,
            'media_source' => $mediaSource,
        ];

        if ($content) {
            $body['description'] = $content;
        }

        if (! empty($metadata['title'])) {
            $body['title'] = $metadata['title'];
        }

        if (! empty($metadata['link'])) {
            $body['link'] = $metadata['link'];
        }

        $response = Http::withToken($token)
            ->post('https://api.pinterest.com/v5/pins', $body)
            ->throw()
            ->json();

        $id = $response['id'];

        return [
            'id' => $id,
            'permalink' => "https://www.pinterest.com/pin/{$id}/",
        ];
    }

    private function waitUntilUploaded(string $token, string $mediaId): void
    {
        PollStatus::request(fn () => Http::withToken($token)
            ->get("https://api.pinterest.com/v5/media/{$mediaId}")
            ->throw()
            ->json())
            ->onResolve(fn (array $r) => match ($r['status'] ?? null) {
                'succeeded' => 'success',
                'failed' => 'failed',
                default => null,
            })
            ->onFail(fn (array $r) => throw new RuntimeException(
                "Pinterest media upload {$mediaId} failed: ".($r['failure_code'] ?? 'unknown')
            ))
            ->every(3)
            ->timeout(fn () => throw new RuntimeException(
                "Pinterest media upload {$mediaId} timed out waiting for succeeded status"
            ))
            ->start();
    }
}
