<?php

namespace App\Services\Comments\Drivers;

use App\Contracts\BatchCommentDriver;
use App\Enums\CommentIngestion;
use App\Models\Account;
use App\Services\Comments\Drivers\Concerns\VerifiesMetaWebhookSignature;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ThreadsCommentDriver implements BatchCommentDriver
{
    use VerifiesMetaWebhookSignature;

    private const BASE = 'https://graph.threads.net/v1.0';

    private const REPLY_FIELDS = 'id,text,username,permalink,timestamp,replied_to,root_post,is_reply_owned_by_me,is_verified,profile_picture_url';

    /** Page ceiling so a runaway thread can't loop forever; ample for real posts. */
    private const MAX_PAGES = 50;

    /** Keep the account sweep fast without bursting the Threads API. */
    private const RECONCILIATION_CONCURRENCY = 5;

    public function commentIngestion(): ?CommentIngestion
    {
        return CommentIngestion::Webhook;
    }

    /**
     * The flattened conversation under a published post — backstops missed
     * webhooks. Pages through the whole conversation (capped at MAX_PAGES) so the
     * reconciliation diff that tombstones removed comments sees the full set.
     */
    public function listComments(Account $account, string $rootRemoteId): array
    {
        return $this->collectConversation(
            Http::get($this->conversationUrl($rootRemoteId), $this->conversationParams($account)),
        );
    }

    /**
     * Fetch the first page for several posts concurrently. Each conversation's
     * cursor is still drained sequentially because the next URL is supplied by
     * the preceding page.
     *
     * @param  array<int|string, string>  $rootRemoteIds
     * @return array<int|string, array<int, array<string, mixed>>|\Throwable>
     */
    public function listCommentsBatch(Account $account, array $rootRemoteIds): array
    {
        if ($rootRemoteIds === []) {
            return [];
        }

        $params = $this->conversationParams($account);
        $requestKeys = [];

        $responses = Http::pool(function (Pool $pool) use ($rootRemoteIds, $params, &$requestKeys): void {
            foreach ($rootRemoteIds as $key => $rootRemoteId) {
                $requestKey = 'post-'.count($requestKeys);
                $requestKeys[$key] = $requestKey;

                $pool->as($requestKey)->get($this->conversationUrl($rootRemoteId), $params);
            }
        }, self::RECONCILIATION_CONCURRENCY);

        $results = [];

        foreach ($requestKeys as $key => $requestKey) {
            $response = $responses[$requestKey] ?? new \RuntimeException(
                "Threads comment request {$requestKey} returned no result.",
            );

            try {
                $results[$key] = $this->collectConversation($response);
            } catch (\Throwable $e) {
                $results[$key] = $e;
            }
        }

        return $results;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function collectConversation(Response|\Throwable $response): array
    {
        $rows = [];

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            if ($response instanceof \Throwable) {
                throw $response;
            }

            $payload = $response->throw()->json();

            foreach ($payload['data'] ?? [] as $value) {
                if (is_array($value) && isset($value['id'])) {
                    $rows[] = $this->normalizeReply($value, null);
                }
            }

            $next = $payload['paging']['next'] ?? null;

            if (! is_string($next) || $next === '') {
                break;
            }

            // The next link is a full URL already carrying cursor, fields and token.
            $response = Http::get($next);
        }

        return $rows;
    }

    private function conversationUrl(string $rootRemoteId): string
    {
        return self::BASE."/{$rootRemoteId}/conversation";
    }

    /** @return array{fields: string, access_token: string} */
    private function conversationParams(Account $account): array
    {
        return ['fields' => self::REPLY_FIELDS, 'access_token' => $this->token($account)];
    }

    /**
     * A single media object by id. Readable for our own replies (the case that
     * matters when healing a missed own-reply webhook); another user's media may
     * 403, and a root post has no replied_to — both return null so callers stop
     * walking.
     */
    public function fetchComment(Account $account, string $remoteId): ?array
    {
        $response = Http::get(self::BASE."/{$remoteId}", [
            'fields' => self::REPLY_FIELDS,
            'access_token' => $this->token($account),
        ]);

        $value = $response->json();

        if ($response->failed() || ! is_array($value) || ! isset($value['id'])) {
            return null;
        }

        return $this->normalizeReply($value, null);
    }

    protected function webhookSecret(): mixed
    {
        return config('services.threads.client_secret');
    }

    public function parseWebhookPayload(array $payload): array
    {
        $values = $payload['values'] ?? null;

        if (! is_array($values)) {
            return [];
        }

        $items = array_is_list($values) ? $values : [$values];
        $targetId = isset($payload['target_id']) ? (string) $payload['target_id'] : null;
        $rows = [];

        foreach ($items as $item) {
            if (! is_array($item) || ($item['field'] ?? null) !== 'replies') {
                continue;
            }

            $value = $item['value'] ?? null;

            if (! is_array($value) || ! isset($value['id'])) {
                continue;
            }

            $rows[] = $this->normalizeReply($value, $targetId);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function normalizeReply(array $value, ?string $targetId): array
    {
        $rootPost = $value['root_post'] ?? null;
        $remotePostId = is_array($rootPost) ? ($rootPost['id'] ?? null) : (is_string($rootPost) ? $rootPost : null);
        $rootOwnerId = is_array($rootPost) ? ($rootPost['owner_id'] ?? null) : null;

        return [
            'social' => 'threads',
            'remote_comment_id' => (string) $value['id'],
            'remote_parent_id' => isset($value['replied_to']['id']) ? (string) $value['replied_to']['id'] : null,
            'remote_post_id' => $remotePostId !== null ? (string) $remotePostId : null,
            'target_id' => $targetId,
            'remote_author_id' => null,
            'author_username' => $value['username'] ?? null,
            'author_name' => null,
            'author_avatar' => $value['profile_picture_url'] ?? null,
            'content' => $value['text'] ?? null,
            'permalink' => $value['permalink'] ?? null,
            'is_owned_by_me' => (bool) ($value['is_reply_owned_by_me'] ?? false),
            'remote_created_at' => $value['timestamp'] ?? null,
            'root_owner_id' => $rootOwnerId !== null ? (string) $rootOwnerId : null,
            'metadata' => array_filter([
                'media_type' => $value['media_type'] ?? null,
                'shortcode' => $value['shortcode'] ?? null,
                'is_verified' => $value['is_verified'] ?? null,
            ], fn ($v) => $v !== null),
        ];
    }

    private function token(Account $account): string
    {
        $session = json_decode($account->session, true);

        return $session['access_token'];
    }
}
