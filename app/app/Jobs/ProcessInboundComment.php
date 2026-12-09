<?php

namespace App\Jobs;

use App\Enums\WebhookEvent;
use App\Models\Account;
use App\Models\CommentReply;
use App\Models\InboxComment;
use App\Models\Post;
use App\Models\ScheduledComment;
use App\Services\Comments\InboxCommentWriter;
use App\Services\WebhookDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ProcessInboundComment implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var int[] */
    public array $backoff = [30, 120, 300];

    /**
     * @param  array<string, mixed>  $row  Normalized comment row from the webhook.
     */
    public function __construct(public array $row) {}

    /**
     * Pure DB work — no platform API call. The webhook payload already carries
     * the handle, text and timestamp; the avatar/verified badge are backfilled
     * for free by the hourly reconciliation (which fetches them in its
     * one-call-per-post conversation read).
     */
    public function handle(InboxCommentWriter $writer, WebhookDispatcher $dispatcher): void
    {
        $resolved = $this->resolveOwner();

        if ($resolved === null) {
            if ($this->isOrphanedRecipient()) {
                // Allow a connection write to catch up, without reporting each
                // expected miss as an exception. The raw webhook is retained.
                if ($this->attempts() < $this->tries) {
                    $this->release($this->backoff[$this->attempts() - 1]);
                } elseif ($this->recipientIsDisconnected()) {
                    // Kept in failed_jobs for replay after reconnecting, but not
                    // thrown: fail() records the job without a Sentry report.
                    $this->fail(new \RuntimeException('Inbound comment for a disconnected account '.($this->row['remote_comment_id'] ?? 'unknown')));
                } else {
                    Log::info('Ignoring inbound comment for an unconnected recipient', [
                        'social' => $this->row['social'],
                        'recipient_id' => $this->row['root_owner_id'],
                        'remote_comment_id' => $this->row['remote_comment_id'] ?? null,
                    ]);
                }

                return;
            }

            // The target post/comment may not be readable yet (the webhook can beat
            // its own publish write). Throw so tries/backoff retry it rather than
            // dropping a real comment; a genuinely orphan comment lands in failed_jobs.
            throw new \RuntimeException('Unmappable inbound comment '.($this->row['remote_comment_id'] ?? 'unknown'));
        }

        [$account, $post] = $resolved;
        $row = $this->row;
        $row['metadata'] ??= [];

        // Ownership without an API call: the author id is authoritative when the
        // platform sends one (Instagram); otherwise fall back to the handle
        // heuristic (Threads handles are unique, so a matching handle means we
        // authored it — reconciliation later confirms via is_reply_owned_by_me).
        if (! ($row['is_owned_by_me'] ?? false)) {
            if (! empty($row['remote_author_id'])) {
                $row['is_owned_by_me'] = (string) $row['remote_author_id'] === (string) $account->sid;
            } elseif ($account->handler !== null && ! empty($row['author_username'])) {
                $row['is_owned_by_me'] = strcasecmp($row['author_username'], $account->handler) === 0;
            }
        }

        $comment = $writer->store($account, $post, $row);

        // A reply whose parent we have never seen self-roots into its own
        // conversation. Walk the chain up via the API (queued, so this job stays
        // API-free) and backfill the missed turns — reconciliation cannot heal
        // threads under posts we didn't publish.
        if (
            $comment->thread_root_remote_id === $comment->remote_comment_id
            && $comment->remote_parent_id !== null
            && $comment->remote_parent_id !== $comment->remote_post_id
        ) {
            ResolveCommentAncestry::dispatch($comment);
        }

        if ($comment->wasRecentlyCreated && ! $comment->is_owned_by_me) {
            $dispatcher->dispatch(WebhookEvent::CommentReceived, $account->space, [
                'inbox_comment_id' => $comment->id,
                'account_id' => $account->id,
                'post_id' => $comment->post_id,
                'remote_comment_id' => $comment->remote_comment_id,
                'author_username' => $comment->author_username,
                'content' => $comment->content,
                'permalink' => $comment->permalink,
            ]);
        }
    }

    private function isOrphanedRecipient(): bool
    {
        $social = $this->row['social'] ?? null;
        $ownerId = $this->row['root_owner_id'] ?? null;

        // Only these parsers take the recipient from Meta's entry.id. Threads'
        // root author can be somebody else, so a missing match is not proof.
        // A disconnected account counts as unconnected: its token is gone, so
        // its webhooks can't be unsubscribed and keep arriving until reconnect.
        return in_array($social, ['facebook', 'instagram'], true)
            && is_string($ownerId) && $ownerId !== ''
            && ! Account::query()
                ->where('social', $social)
                ->where('sid', $ownerId)
                ->whereNull('disconnected_at')
                ->exists();
    }

    private function recipientIsDisconnected(): bool
    {
        return Account::query()
            ->where('social', $this->row['social'])
            ->where('sid', $this->row['root_owner_id'])
            ->whereNotNull('disconnected_at')
            ->exists();
    }

    /**
     * Resolve which connected account (and which of our posts) a reply belongs
     * to. `target_id` is always media we own, so it is the primary key; we fall
     * back to the parent comment, then the root author id.
     *
     * @return array{0: Account, 1: ?Post}|null
     */
    private function resolveOwner(): ?array
    {
        $row = $this->row;
        $social = $row['social'] ?? 'threads';
        $targetId = $row['target_id'] ?? null;

        if ($targetId !== null) {
            $post = Post::query()
                ->where('metadata->platform_id', $targetId)
                ->whereHas('account', fn ($q) => $q->where('social', $social))
                ->first();

            if ($post !== null) {
                return [$post->account, $post];
            }

            $scheduled = ScheduledComment::query()
                ->where('metadata->platform_id', $targetId)
                ->whereHas('account', fn ($q) => $q->where('social', $social))
                ->first();

            if ($scheduled !== null) {
                return [$scheduled->account, $scheduled->post];
            }

            $reply = CommentReply::query()
                ->where('metadata->platform_id', $targetId)
                ->whereHas('account', fn ($q) => $q->where('social', $social))
                ->first();

            if ($reply !== null) {
                return [$reply->account, $reply->inboxComment?->post];
            }
        }

        $parentId = $row['remote_parent_id'] ?? null;

        if ($parentId !== null) {
            $parent = InboxComment::query()
                ->where('remote_comment_id', $parentId)
                ->whereHas('account', fn ($q) => $q->where('social', $social))
                ->first();

            if ($parent !== null) {
                return [$parent->account, $parent->post];
            }
        }

        $ownerId = $row['root_owner_id'] ?? null;

        if ($ownerId !== null) {
            $account = Account::query()
                ->where('sid', $ownerId)
                ->where('social', $social)
                ->whereNull('disconnected_at')
                ->first();

            if ($account !== null) {
                $post = isset($row['remote_post_id'])
                    ? Post::query()
                        ->where('account_id', $account->id)
                        ->where('metadata->platform_id', $row['remote_post_id'])
                        ->first()
                    : null;

                return [$account, $post];
            }
        }

        return null;
    }
}
