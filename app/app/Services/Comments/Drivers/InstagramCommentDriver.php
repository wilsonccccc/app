<?php

namespace App\Services\Comments\Drivers;

use App\Contracts\CommentDriver;
use App\Enums\CommentIngestion;
use App\Models\Account;
use App\Services\Comments\Drivers\Concerns\VerifiesMetaWebhookSignature;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class InstagramCommentDriver implements CommentDriver
{
    use VerifiesMetaWebhookSignature;

    private const BASE = 'https://graph.instagram.com/v22.0';

    private const COMMENT_FIELDS = 'id,text,username,from,timestamp,parent_id';

    /** Page ceiling shared by the top-level and nested-replies cursors. */
    private const MAX_PAGES = 50;

    public function commentIngestion(): ?CommentIngestion
    {
        return CommentIngestion::Webhook;
    }

    /**
     * All comments under one of our published media — backstops missed webhooks
     * and detects remote deletes/hides. Instagram nests replies one level deep,
     * so both the top-level cursor AND each comment's replies cursor must be
     * exhausted: the reconciliation diff tombstones anything absent from this
     * list, and a truncated page would archive live comments.
     */
    public function listComments(Account $account, string $rootRemoteId): array
    {
        $url = self::BASE."/{$rootRemoteId}/comments";
        $params = [
            'fields' => self::COMMENT_FIELDS.',replies{'.self::COMMENT_FIELDS.'}',
            'access_token' => $this->token($account),
        ];
        $rows = [];
        $pages = self::MAX_PAGES;

        for ($page = 0; $page < $pages; $page++) {
            // Passing an (even empty) query array would strip the query string
            // already baked into a paging next link.
            $response = ($params === [] ? Http::get($url) : Http::get($url, $params))->throw()->json();

            foreach ($response['data'] ?? [] as $value) {
                if (! is_array($value) || ! isset($value['id'])) {
                    continue;
                }

                $rows[] = $this->normalizeComment($account, $value, $rootRemoteId);

                foreach ($value['replies']['data'] ?? [] as $reply) {
                    if (is_array($reply) && isset($reply['id'])) {
                        $rows[] = $this->normalizeComment($account, $reply, $rootRemoteId, $value['id']);
                    }
                }

                $repliesNext = $value['replies']['paging']['next'] ?? null;

                if (is_string($repliesNext)) {
                    $rows = [...$rows, ...$this->drainReplies($account, $repliesNext, $rootRemoteId, (string) $value['id'], $pages)];
                }
            }

            $next = $response['paging']['next'] ?? null;

            if (! is_string($next)) {
                break;
            }

            // The next link is a full URL already carrying cursor, fields and token.
            $url = $next;
            $params = [];
        }

        return $rows;
    }

    /**
     * A single comment by id, used for the ancestry walk-up. Deleted comments
     * and media we cannot read return null so callers stop walking. The `media`
     * field anchors the row to its post.
     */
    public function fetchComment(Account $account, string $remoteId): ?array
    {
        $response = Http::get(self::BASE."/{$remoteId}", [
            'fields' => self::COMMENT_FIELDS.',media',
            'access_token' => $this->token($account),
        ]);

        $value = $response->json();

        if ($response->failed() || ! is_array($value) || ! isset($value['id'])) {
            return null;
        }

        $mediaId = isset($value['media']['id']) ? (string) $value['media']['id'] : null;

        return $this->normalizeComment($account, $value, $mediaId);
    }

    protected function webhookSecret(): mixed
    {
        return config('services.instagram.client_secret');
    }

    /**
     * Instagram uses the classic Meta shape (entry[].changes[] with
     * field=comments), unlike the flat values[] payload Threads sends. The
     * entry id is the IG user the notification targets, which doubles as the
     * ownership test — IG does send webhooks for the account's own comments.
     */
    public function parseWebhookPayload(array $payload): array
    {
        $rows = [];

        foreach ($payload['entry'] ?? [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $ownerId = isset($entry['id']) ? (string) $entry['id'] : null;
            $time = $entry['time'] ?? null;

            foreach ($entry['changes'] ?? [] as $change) {
                if (! is_array($change) || ($change['field'] ?? null) !== 'comments') {
                    continue;
                }

                $value = $change['value'] ?? null;

                if (! is_array($value) || ! isset($value['id'])) {
                    continue;
                }

                $mediaId = isset($value['media']['id']) ? (string) $value['media']['id'] : null;
                $authorId = isset($value['from']['id']) ? (string) $value['from']['id'] : null;

                $rows[] = [
                    'social' => 'instagram',
                    'remote_comment_id' => (string) $value['id'],
                    'remote_parent_id' => isset($value['parent_id']) ? (string) $value['parent_id'] : null,
                    'remote_post_id' => $mediaId,
                    'target_id' => $mediaId,
                    'remote_author_id' => $authorId,
                    'author_username' => $value['from']['username'] ?? null,
                    'author_name' => null,
                    'author_avatar' => null,
                    'content' => $value['text'] ?? null,
                    'permalink' => null,
                    'is_owned_by_me' => $ownerId !== null && $authorId === $ownerId,
                    'remote_created_at' => $this->timestamp($time),
                    'root_owner_id' => $ownerId,
                    'metadata' => array_filter([
                        'media_product_type' => $value['media']['media_product_type'] ?? null,
                    ], fn ($v) => $v !== null),
                ];
            }
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function drainReplies(Account $account, string $next, ?string $mediaId, string $parentId, int $maxPages): array
    {
        $rows = [];

        for ($page = 0; $page < $maxPages && is_string($next); $page++) {
            $response = Http::get($next)->throw()->json();

            foreach ($response['data'] ?? [] as $reply) {
                if (is_array($reply) && isset($reply['id'])) {
                    $rows[] = $this->normalizeComment($account, $reply, $mediaId, $parentId);
                }
            }

            $next = $response['paging']['next'] ?? null;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function normalizeComment(Account $account, array $value, ?string $mediaId, ?string $fallbackParentId = null): array
    {
        $authorId = isset($value['from']['id']) ? (string) $value['from']['id'] : null;

        return [
            'social' => 'instagram',
            'remote_comment_id' => (string) $value['id'],
            'remote_parent_id' => isset($value['parent_id']) ? (string) $value['parent_id'] : $fallbackParentId,
            'remote_post_id' => $mediaId,
            'target_id' => null,
            'remote_author_id' => $authorId,
            'author_username' => $value['username'] ?? ($value['from']['username'] ?? null),
            'author_name' => null,
            'author_avatar' => null,
            'content' => $value['text'] ?? null,
            'permalink' => null,
            'is_owned_by_me' => $authorId !== null && $authorId === $account->sid,
            'remote_created_at' => $value['timestamp'] ?? null,
            'root_owner_id' => $account->sid,
            'metadata' => [],
        ];
    }

    /**
     * Meta entry timestamps arrive as epoch seconds or milliseconds.
     */
    private function timestamp(mixed $time): ?string
    {
        if (! is_numeric($time)) {
            return null;
        }

        $time = (int) $time;

        if ($time > 9_999_999_999) {
            $time = intdiv($time, 1000);
        }

        return Carbon::createFromTimestamp($time)->toIso8601String();
    }

    private function token(Account $account): string
    {
        $session = json_decode($account->session, true);

        return $session['access_token'];
    }
}
