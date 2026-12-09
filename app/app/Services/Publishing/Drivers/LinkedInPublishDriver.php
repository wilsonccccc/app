<?php

namespace App\Services\Publishing\Drivers;

use App\Contracts\PublishDriver;
use App\Enums\MediaType;
use App\Enums\ReplyKind;
use App\Models\Account;
use App\Models\Media;
use App\Services\LinkPreview\LinkCardResolver;
use App\Services\LinkPreview\ThumbnailFetcher;
use App\Support\PollStatus;
use App\Support\ReplyTarget;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class LinkedInPublishDriver implements PublishDriver
{
    public function __construct(
        private readonly LinkCardResolver $cards,
        private readonly ThumbnailFetcher $thumbnails,
    ) {}

    public function replyKind(): ?ReplyKind
    {
        // The socialActions edge needs Community Management API access the app
        // is still waiting on — calls 403 until LinkedIn grants it.
        // linkedin stays off config('publishing.reply_enabled'), so only
        // app-owner accounts can exercise this while access is pending.
        return ReplyKind::Comment;
    }

    /**
     * Post a comment on the member/organization's own published post via the
     * socialActions comments edge (Community Management API). The parent post's
     * URN (its x-restli-id, captured at publish time) is the comment target.
     *
     * @param  array{content: string, media: \Illuminate\Support\Collection, topic_tag: ?string}  $payload
     * @return array{id: string, permalink: ?string}
     */
    public function publishReply(Account $account, array $payload, ReplyTarget $target): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];
        $author = $account->sid;

        $response = $this->http($token)
            ->post('https://api.linkedin.com/rest/socialActions/'.urlencode($target->remoteId).'/comments', [
                'actor' => $author,
                'object' => $target->remoteId,
                'message' => [
                    'text' => $payload['content'] ?? '',
                ],
            ])
            ->throw();

        return [
            'id' => $response->header('x-restli-id') ?: $target->remoteId,
            'permalink' => null,
        ];
    }

    public function publish(Account $account, array $payload, ?string $replyToId = null): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];
        $author = $account->sid;
        $content = $payload['content'] ?? '';

        /** @var Collection<int, Media> $media */
        $media = $payload['media'];

        if ($media->isEmpty()) {
            return $this->createPost($token, $author, $content, $this->articleContent($token, $author, $content));
        }

        $firstItem = $media->first();

        if ($media->count() === 1 && $firstItem->type === MediaType::Video) {
            $videoUrn = $this->uploadVideo($token, $author, $firstItem);

            return $this->createPost($token, $author, $content, [
                'media' => [
                    'id' => $videoUrn,
                    'title' => $firstItem->alt ?? 'Video',
                ],
            ]);
        }

        if ($media->count() === 1 && $firstItem->type === MediaType::Image) {
            $imageUrn = $this->uploadImage($token, $author, $firstItem);

            return $this->createPost($token, $author, $content, [
                'media' => [
                    'id' => $imageUrn,
                    'altText' => $firstItem->alt ?? '',
                ],
            ]);
        }

        $images = $media
            ->filter(fn (Media $item) => $item->type === MediaType::Image)
            ->map(fn (Media $item) => [
                'id' => $this->uploadImage($token, $author, $item),
                'altText' => $item->alt ?? '',
            ])
            ->values()
            ->all();

        if (empty($images)) {
            throw new RuntimeException('LinkedIn multi-image posts require at least one image.');
        }

        return $this->createPost($token, $author, $content, [
            'multiImage' => [
                'images' => $images,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $contentBlock
     * @return array{id: string, permalink: ?string}
     */
    private function createPost(string $token, string $author, string $content, ?array $contentBlock = null): array
    {
        $body = array_filter([
            'author' => $author,
            'commentary' => $this->escapeCommentary($content),
            'visibility' => 'PUBLIC',
            'distribution' => [
                'feedDistribution' => 'MAIN_FEED',
                'targetEntities' => [],
                'thirdPartyDistributionChannels' => [],
            ],
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
            'content' => $contentBlock,
        ], fn ($v) => $v !== null);

        $response = $this->http($token)
            ->post('https://api.linkedin.com/rest/posts', $body)
            ->throw();

        $postUrn = $response->header('x-restli-id');

        return [
            'id' => $postUrn,
            'permalink' => $postUrn ? "https://www.linkedin.com/feed/update/{$postUrn}/" : null,
        ];
    }

    /**
     * The link card for a post that is nothing but text and a URL.
     *
     * LinkedIn is the one network that will not build this itself — "the Posts
     * API does not support URL scraping for article post creation, as it
     * introduces unpredictability in how a post will appear when created by API
     * partners" — so what Threads or X unfurl from the page has to be assembled
     * here and handed over whole, thumbnail uploaded as an asset like any other
     * image. Without it a link goes out as bare text, which is how every
     * LinkedIn post published from here looked until this existed.
     *
     * Every step is best-effort and falls back to the next-simplest post rather
     * than failing one that would otherwise have gone out: no link in the body,
     * a page that will not load, a card with no title, or a thumbnail we cannot
     * fetch or upload. Attached media wins over a link, because `content` holds
     * one or the other and the picture someone chose is the more deliberate of
     * the two.
     *
     * @return array{article: array<string, string>}|null
     */
    private function articleContent(string $token, string $author, string $content): ?array
    {
        $card = $this->cards->resolve($content);

        if ($card === null || $card['title'] === null) {
            return null;
        }

        return [
            'article' => array_filter([
                'source' => $card['url'],
                'title' => $card['title'],
                'description' => $card['description'],
                'thumbnail' => $this->uploadThumbnail($token, $author, $card['image']),
            ], fn (?string $value): bool => $value !== null && $value !== ''),
        ];
    }

    /**
     * The card image, bounded by what LinkedIn takes for any other still image
     * so a page advertising an enormous one cannot cost the worker more than a
     * post's own photo would.
     */
    private function uploadThumbnail(string $token, string $owner, ?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $image = $this->thumbnails->fetch($url, (int) config('media.publish.linkedin.max_bytes'));

        if ($image === null) {
            return null;
        }

        try {
            return $this->uploadImageBytes($token, $owner, $image['bytes'], $image['mime']);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Escape reserved characters for LinkedIn's "little text" format used by the
     * Posts API `commentary` field. Any unescaped reserved character makes LinkedIn
     * silently truncate the post at that character, so they must be backslash-escaped
     * even when not part of a markup element. The same escaping applies to the
     * socialActions comment `message.text` field if publishReply() is ever re-enabled.
     *
     * @see https://learn.microsoft.com/en-us/linkedin/marketing/community-management/shares/little-text-format
     */
    private function escapeCommentary(string $text): string
    {
        return addcslashes($text, '\\()[]{}<>@#*~_|');
    }

    private function uploadImage(string $token, string $owner, Media $item): string
    {
        return $this->uploadImageBytes(
            $token,
            $owner,
            Http::get($item->url)->throw()->body(),
            $item->mime ?: 'application/octet-stream',
        );
    }

    /**
     * Registers an image with LinkedIn and pushes the bytes at the upload URL it
     * hands back, whichever they came from — a post's own attachment off S3, or
     * a link card's thumbnail off someone else's page.
     */
    private function uploadImageBytes(string $token, string $owner, string $bytes, string $mime): string
    {
        $init = $this->http($token)
            ->post('https://api.linkedin.com/rest/images?action=initializeUpload', [
                'initializeUploadRequest' => [
                    'owner' => $owner,
                ],
            ])
            ->throw()
            ->json();

        Http::withBody($bytes, $mime)
            ->put($init['value']['uploadUrl'])
            ->throw();

        return $init['value']['image'];
    }

    private function uploadVideo(string $token, string $owner, Media $item): string
    {
        $bytes = Http::get($item->url)->throw()->body();
        $size = strlen($bytes);

        $init = $this->http($token)
            ->post('https://api.linkedin.com/rest/videos?action=initializeUpload', [
                'initializeUploadRequest' => [
                    'owner' => $owner,
                    'fileSizeBytes' => $size,
                    'uploadCaptions' => false,
                    'uploadThumbnail' => false,
                ],
            ])
            ->throw()
            ->json();

        $videoUrn = $init['value']['video'];
        $uploadToken = $init['value']['uploadToken'] ?? '';
        $instructions = $init['value']['uploadInstructions'] ?? [];

        $partIds = [];

        foreach ($instructions as $instruction) {
            $first = (int) $instruction['firstByte'];
            $last = (int) $instruction['lastByte'];
            $chunk = substr($bytes, $first, $last - $first + 1);

            $response = Http::withBody($chunk, 'application/octet-stream')
                ->put($instruction['uploadUrl'])
                ->throw();

            $partIds[] = trim((string) $response->header('etag'), '"');
        }

        $this->http($token)
            ->post('https://api.linkedin.com/rest/videos?action=finalizeUpload', [
                'finalizeUploadRequest' => [
                    'video' => $videoUrn,
                    'uploadToken' => $uploadToken,
                    'uploadedPartIds' => $partIds,
                ],
            ])
            ->throw();

        $this->waitUntilVideoReady($token, $videoUrn);

        return $videoUrn;
    }

    private function waitUntilVideoReady(string $token, string $videoUrn): void
    {
        PollStatus::request(fn () => $this->http($token)
            ->get('https://api.linkedin.com/rest/videos/'.urlencode($videoUrn))
            ->throw()
            ->json())
            ->onResolve(fn (array $r) => match ($r['status'] ?? null) {
                'AVAILABLE' => 'success',
                'PROCESSING_FAILED' => 'failed',
                default => null,
            })
            ->onFail(fn (array $r) => throw new RuntimeException(
                "LinkedIn video {$videoUrn} failed: ".($r['status'] ?? 'unknown')
            ))
            ->every(3)
            ->attempts(60)
            ->timeout(fn () => throw new RuntimeException(
                "LinkedIn video {$videoUrn} timed out waiting for AVAILABLE status"
            ))
            ->start();
    }

    private function http(string $token): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withToken($token)
            ->withHeaders([
                'LinkedIn-Version' => config('services.linkedin.api_version'),
                'X-Restli-Protocol-Version' => '2.0.0',
            ]);
    }
}
