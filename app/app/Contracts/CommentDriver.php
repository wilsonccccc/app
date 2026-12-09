<?php

namespace App\Contracts;

use App\Enums\CommentIngestion;
use App\Models\Account;

/**
 * The read/ingest axis for the Inbox: how a platform surfaces comments
 * on our published posts and how we moderate them. Separate from PublishDriver,
 * which owns the reply/write axis (publishReply).
 *
 * A normalized comment row is the array shape both the webhook and the
 * reconciliation poll emit:
 *
 * @phpstan-type CommentRow array{
 *     social: string,
 *     remote_comment_id: string,
 *     remote_parent_id: ?string,
 *     remote_post_id: ?string,
 *     target_id: ?string,
 *     remote_author_id: ?string,
 *     author_username: ?string,
 *     author_name: ?string,
 *     author_avatar: ?string,
 *     content: ?string,
 *     permalink: ?string,
 *     is_owned_by_me: bool,
 *     remote_created_at: ?string,
 *     root_owner_id: ?string,
 *     metadata: array<string, mixed>,
 * }
 */
interface CommentDriver
{
    /**
     * How this platform delivers comments into the inbox, or null when it cannot
     * surface comments at all. Non-null is the read-axis capability marker.
     */
    public function commentIngestion(): ?CommentIngestion;

    /**
     * List all replies under one of our published posts (reconciliation backstop).
     *
     * @return list<CommentRow>
     */
    public function listComments(Account $account, string $rootRemoteId): array;

    /**
     * Fetch a single comment by its remote id, or null when it is not readable
     * (deleted, another user's media the token cannot see, root post, …). Used
     * to walk up a reply chain and backfill turns whose webhooks were missed.
     *
     * @return ?CommentRow
     */
    public function fetchComment(Account $account, string $remoteId): ?array;

    /**
     * Verify an inbound webhook request is authentic.
     */
    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool;

    /**
     * Normalize an inbound webhook payload into comment rows.
     *
     * @param  array<string, mixed>  $payload
     * @return list<CommentRow>
     */
    public function parseWebhookPayload(array $payload): array;
}
