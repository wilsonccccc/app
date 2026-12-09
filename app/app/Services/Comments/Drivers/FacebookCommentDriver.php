<?php

namespace App\Services\Comments\Drivers;

use App\Contracts\CommentDriver;
use App\Enums\CommentIngestion;
use App\Models\Account;
use App\Services\Comments\Drivers\Concerns\VerifiesMetaWebhookSignature;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class FacebookCommentDriver implements CommentDriver
{
    use VerifiesMetaWebhookSignature;

    private const BASE = 'https://graph.facebook.com/v22.0';

    private const COMMENT_FIELDS = 'id,message,from,created_time,parent,permalink_url';

    /** Page ceiling for the stream cursor. */
    private const MAX_PAGES = 50;

    public function commentIngestion(): ?CommentIngestion
    {
        return CommentIngestion::Webhook;
    }

    /**
     * All comments under one of our page posts — backstops missed webhooks and
     * detects remote deletes/hides. filter=stream flattens nested replies into
     * the one chronological cursor (each reply carries `parent`), so unlike
     * Instagram no per-comment replies drain is needed — but the cursor must
     * still be exhausted: the reconciliation diff tombstones anything absent
     * from this list, and a truncated page would archive live comments.
     */
    public function listComments(Account $account, string $rootRemoteId): array
    {
        $url = self::BASE."/{$rootRemoteId}/comments";
        $params = [
            'fields' => self::COMMENT_FIELDS,
            'filter' => 'stream',
            'access_token' => $this->token($account),
        ];
        $rows = [];

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            // Passing an (even empty) query array would strip the query string
            // already baked into a paging next link.
            $response = ($params === [] ? Http::get($url) : Http::get($url, $params))->throw()->json();

            foreach ($response['data'] ?? [] as $value) {
                if (is_array($value) && isset($value['id'])) {
                    $rows[] = $this->normalizeComment($account, $value, $rootRemoteId);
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
     * and objects we cannot read return null so callers stop walking. Facebook
     * comment nodes do not expose their containing post, so remote_post_id
     * stays null — the webhook row (which always carries post_id) anchors the
     * conversation instead.
     */
    public function fetchComment(Account $account, string $remoteId): ?array
    {
        $response = Http::get(self::BASE."/{$remoteId}", [
            'fields' => self::COMMENT_FIELDS,
            'access_token' => $this->token($account),
        ]);

        $value = $response->json();

        if ($response->failed() || ! is_array($value) || ! isset($value['id'])) {
            return null;
        }

        return $this->normalizeComment($account, $value, null);
    }

    protected function webhookSecret(): mixed
    {
        return config('services.facebook.client_secret');
    }

    /**
     * Facebook pages use the classic Meta shape (entry[].changes[] with
     * field=feed), where comments are one item type among many feed events —
     * only item=comment rows are ingested. The entry id is the page the
     * notification targets, which doubles as the ownership test: Facebook does
     * send webhooks for the page's own comments. Removals/hides are skipped;
     * reconciliation tombstones them. Top-level comments carry the post itself
     * as parent_id, which normalizes to null.
     */
    public function parseWebhookPayload(array $payload): array
    {
        $rows = [];

        foreach ($payload['entry'] ?? [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $pageId = isset($entry['id']) ? (string) $entry['id'] : null;

            foreach ($entry['changes'] ?? [] as $change) {
                if (! is_array($change) || ($change['field'] ?? null) !== 'feed') {
                    continue;
                }

                $value = $change['value'] ?? null;

                if (
                    ! is_array($value)
                    || ($value['item'] ?? null) !== 'comment'
                    || ! isset($value['comment_id'])
                    || ! in_array($value['verb'] ?? 'add', ['add', 'edit', 'edited'], true)
                ) {
                    continue;
                }

                $postId = isset($value['post_id']) ? (string) $value['post_id'] : null;
                $parentId = isset($value['parent_id']) ? (string) $value['parent_id'] : null;
                $authorId = isset($value['from']['id']) ? (string) $value['from']['id'] : null;

                $rows[] = [
                    'social' => 'facebook',
                    'remote_comment_id' => (string) $value['comment_id'],
                    'remote_parent_id' => $parentId === $postId ? null : $parentId,
                    'remote_post_id' => $postId,
                    'target_id' => $postId,
                    'remote_author_id' => $authorId,
                    'author_username' => null,
                    'author_name' => $value['from']['name'] ?? null,
                    'author_avatar' => null,
                    'content' => $value['message'] ?? null,
                    'permalink' => null,
                    'is_owned_by_me' => $pageId !== null && $authorId === $pageId,
                    'remote_created_at' => $this->timestamp($value['created_time'] ?? ($entry['time'] ?? null)),
                    'root_owner_id' => $pageId,
                    'metadata' => [],
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function normalizeComment(Account $account, array $value, ?string $postId): array
    {
        $authorId = isset($value['from']['id']) ? (string) $value['from']['id'] : null;
        $parentId = isset($value['parent']['id']) ? (string) $value['parent']['id'] : null;

        return [
            'social' => 'facebook',
            'remote_comment_id' => (string) $value['id'],
            'remote_parent_id' => $parentId === $postId ? null : $parentId,
            'remote_post_id' => $postId,
            'target_id' => null,
            'remote_author_id' => $authorId,
            'author_username' => null,
            'author_name' => $value['from']['name'] ?? null,
            'author_avatar' => null,
            'content' => $value['message'] ?? null,
            'permalink' => $value['permalink_url'] ?? null,
            'is_owned_by_me' => $authorId !== null && $authorId === $account->sid,
            'remote_created_at' => $value['created_time'] ?? null,
            'root_owner_id' => $account->sid,
            'metadata' => [],
        ];
    }

    /**
     * Feed webhook timestamps arrive as epoch seconds or milliseconds.
     */
    private function timestamp(mixed $time): ?string
    {
        if (! is_numeric($time)) {
            return is_string($time) ? $time : null;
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
