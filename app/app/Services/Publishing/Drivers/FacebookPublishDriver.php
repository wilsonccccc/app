<?php

namespace App\Services\Publishing\Drivers;

use App\Contracts\PublishDriver;
use App\Enums\AccountCapability;
use App\Enums\MediaType;
use App\Enums\ReplyKind;
use App\Models\Account;
use App\Services\OAuth\Concerns\DetectsScopeDenial;
use App\Support\ReplyTarget;
use Illuminate\Support\Facades\Http;

class FacebookPublishDriver implements PublishDriver
{
    use DetectsScopeDenial;

    public function replyKind(): ?ReplyKind
    {
        return ReplyKind::Comment;
    }

    /**
     * Posts a text comment under one of the page's own published posts, or
     * replies to an existing comment (the inbox path). Facebook uses the same
     * /comments edge for both — a comment target nests the reply under it, so
     * unlike Instagram no ReplyTargetType branch is needed. Requires
     * pages_manage_engagement (approved 2026-07-07; pages imported before the
     * scope joined the base list lack it until they are re-imported).
     *
     * @param  array{content: string, media: \Illuminate\Support\Collection, topic_tag: ?string}  $payload
     * @return array{id: string, permalink: ?string}
     */
    public function publishReply(Account $account, array $payload, ReplyTarget $target): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];

        try {
            $response = Http::asForm()->post("https://graph.facebook.com/v22.0/{$target->remoteId}/comments", [
                'message' => $payload['content'],
                'access_token' => $token,
            ])->throw()->json();
        } catch (\Throwable $e) {
            $this->recordScopeDenial($account, AccountCapability::FirstComment, $e);

            throw $e;
        }

        return [
            'id' => $response['id'],
            'permalink' => $this->fetchPermalink($token, $response['id']),
        ];
    }

    public function publish(Account $account, array $payload, ?string $replyToId = null): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];
        $pageId = $account->sid;
        $media = $payload['media'];

        if ($media->isEmpty()) {
            return $this->publishText($pageId, $token, $payload['content']);
        }

        $firstItem = $media->first();

        if ($media->count() === 1 && $firstItem->type === MediaType::Video) {
            return $this->publishVideo($pageId, $token, $firstItem->url, $payload['content']);
        }

        if ($media->count() === 1 && $firstItem->type === MediaType::Image) {
            return $this->publishSingleImage($pageId, $token, $firstItem->url, $payload['content']);
        }

        return $this->publishMultipleImages($pageId, $token, $media, $payload['content']);
    }

    /** @return array{id: string, permalink: ?string} */
    private function publishText(string $pageId, string $token, ?string $content): array
    {
        $response = Http::asForm()->post("https://graph.facebook.com/v22.0/{$pageId}/feed", [
            'message' => $content ?? '',
            'access_token' => $token,
        ])->throw()->json();

        return [
            'id' => $response['id'],
            'permalink' => $this->fetchPermalink($token, $response['id']),
        ];
    }

    /** @return array{id: string, permalink: ?string} */
    private function publishSingleImage(string $pageId, string $token, string $imageUrl, ?string $content): array
    {
        $response = Http::asForm()->post("https://graph.facebook.com/v22.0/{$pageId}/photos", [
            'url' => $imageUrl,
            'message' => $content ?? '',
            'access_token' => $token,
        ])->throw()->json();

        $postId = $response['post_id'] ?? $response['id'];

        return [
            'id' => $postId,
            'permalink' => $this->fetchPermalink($token, $postId),
        ];
    }

    /** @return array{id: string, permalink: ?string} */
    private function publishMultipleImages(string $pageId, string $token, $media, ?string $content): array
    {
        $photoIds = [];

        foreach ($media as $item) {
            $response = Http::asForm()->post("https://graph.facebook.com/v22.0/{$pageId}/photos", [
                'url' => $item->url,
                'published' => 'false',
                'access_token' => $token,
            ])->throw()->json();

            $photoIds[] = $response['id'];
        }

        $params = [
            'message' => $content ?? '',
            'access_token' => $token,
        ];

        foreach ($photoIds as $i => $photoId) {
            $params["attached_media[{$i}]"] = json_encode(['media_fbid' => $photoId]);
        }

        $response = Http::asForm()->post("https://graph.facebook.com/v22.0/{$pageId}/feed", $params)->throw()->json();

        return [
            'id' => $response['id'],
            'permalink' => $this->fetchPermalink($token, $response['id']),
        ];
    }

    /**
     * The /videos edge answers with a VIDEO id, not the id of the post that
     * carries it — unlike /photos, which offers `post_id` alongside. Everything
     * downstream stores that id as `metadata.platform_id` and addresses it as a
     * post: /{id}/insights answers no post_* metric for a video node, and
     * `shares` is not a field on one, so an app-published video collected no
     * analytics at all and vanished from every report. So resolve the real post
     * id here, in the one call that was already being made for the permalink.
     *
     * A video still transcoding can answer without `post_id`; the video id is
     * kept in that case, because a wrong-but-addressable id beats none, and
     * `posts:repair-facebook-ids` sweeps the stragglers.
     *
     * @return array{id: string, permalink: ?string}
     */
    private function publishVideo(string $pageId, string $token, string $videoUrl, ?string $content): array
    {
        $response = Http::asForm()->post("https://graph.facebook.com/v22.0/{$pageId}/videos", [
            'file_url' => $videoUrl,
            'description' => $content ?? '',
            'access_token' => $token,
        ])->throw()->json();

        $node = $this->fetchNode($token, $response['id'], 'post_id,permalink_url');
        $postId = $node['post_id'] ?? null;

        return [
            'id' => is_string($postId) ? $this->qualifyPostId($pageId, $postId) : $response['id'],
            'permalink' => $this->absolutePermalink($node['permalink_url'] ?? null),
        ];
    }

    /**
     * Graph refuses to read a page post addressed by the bare half of its id —
     * it answers "(#12) singular statuses API is deprecated" — so only the
     * page-qualified form is usable. The video node answers `post_id` in either
     * form depending on the page, and the bare one took the first comment,
     * comment sync and analytics down together for the post that received it.
     */
    private function qualifyPostId(string $pageId, string $postId): string
    {
        return str_contains($postId, '_') ? $postId : "{$pageId}_{$postId}";
    }

    private function fetchPermalink(string $token, string $postId): ?string
    {
        return $this->absolutePermalink($this->fetchNode($token, $postId, 'permalink_url')['permalink_url'] ?? null);
    }

    /**
     * A video node answers `permalink_url` as a site-relative path
     * (`/reel/{id}/`), where a post or comment node answers an absolute URL.
     * The value is stored verbatim and rendered straight into an href, so a
     * relative one resolved against our own domain: the link button on a
     * Facebook video opened zilfu.app/reel/{id}/.
     */
    private function absolutePermalink(mixed $permalink): ?string
    {
        if (! is_string($permalink)) {
            return null;
        }

        return str_starts_with($permalink, '/') && ! str_starts_with($permalink, '//')
            ? 'https://www.facebook.com'.$permalink
            : $permalink;
    }

    /**
     * Read fields off a Graph node, answering an empty array rather than
     * throwing: every caller is decorating an already-published post, and
     * losing the permalink is not worth failing a publish that succeeded.
     *
     * @return array<string, mixed>
     */
    private function fetchNode(string $token, string $id, string $fields): array
    {
        try {
            return Http::get("https://graph.facebook.com/v22.0/{$id}", [
                'fields' => $fields,
                'access_token' => $token,
            ])->throw()->json();
        } catch (\Throwable) {
            return [];
        }
    }
}
