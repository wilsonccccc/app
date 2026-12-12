<?php

namespace App\Jobs;

use App\Contracts\BatchCommentDriver;
use App\Contracts\CommentDriver;
use App\Enums\AccountCapability;
use App\Enums\InboundWebhookEventKind;
use App\Enums\InboxCommentStatus;
use App\Enums\PostStatus;
use App\Exceptions\OAuthRefreshException;
use App\Jobs\Middleware\IdentifyUser;
use App\Models\Account;
use App\Models\InboundWebhookEvent;
use App\Models\InboxComment;
use App\Models\Post;
use App\Services\Comments\CommentManager;
use App\Services\Comments\InboxCommentWriter;
use App\Services\Concerns\DetectsMetaTokenRevocation;
use App\Services\OAuth\Concerns\DetectsScopeDenial;
use App\Services\OAuth\OAuthManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Reconciliation backstop: webhooks do not fire on third-party edits/deletes or
 * hide-state changes, so periodically re-read recent conversations and upsert.
 *
 * Activity-scoped to avoid re-polling the entire 30-day history every hour: a
 * post is re-read only when it's hot (recently published), has an active
 * conversation (a comment in the last 48h), or is due a daily catch-up (not
 * synced in the last 24h). This makes cost track activity, not post history.
 */
class SyncAccountComments implements ShouldQueue
{
    use DetectsMetaTokenRevocation;
    use DetectsScopeDenial;
    use Queueable;

    public int $tries = 3;

    /** @var int[] */
    public array $backoff = [60, 300, 900];

    /** Posts published or active within this window are polled every run. */
    private const HOT_HOURS = 48;

    /** Quiet posts still get a catch-up poll at most this stale. */
    private const CATCHUP_HOURS = 24;

    /** Oldest posts we reconcile at all. */
    private const WINDOW_DAYS = 30;

    public function __construct(public Account $account)
    {
        $this->onQueue('sync');
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new IdentifyUser($this->account->space?->user_id)];
    }

    public function handle(CommentManager $comments, InboxCommentWriter $writer, OAuthManager $oauth): void
    {
        // Re-checked here, not only at dispatch, so removing a platform's
        // OAuth keys also drains jobs already queued.
        if (! $oauth->isEnabled($this->account->social)) {
            return;
        }

        $hotSince = now()->subHours(self::HOT_HOURS);
        $catchupSince = now()->subHours(self::CATCHUP_HOURS);

        $posts = Post::query()
            ->where('account_id', $this->account->id)
            ->where('status', PostStatus::Published)
            ->whereNotNull('metadata->platform_id')
            ->whereNull('platform_unavailable_at')
            ->where('published_at', '>=', now()->subDays(self::WINDOW_DAYS))
            ->where(function ($query) use ($hotSince, $catchupSince) {
                $query->where('published_at', '>=', $hotSince)
                    ->orWhereHas('inboxComments', fn ($c) => $c->where('remote_created_at', '>=', $hotSince))
                    ->orWhereNull('comments_synced_at')
                    ->orWhere('comments_synced_at', '<', $catchupSince);
            })
            ->orderByDesc('published_at')
            ->get();

        if ($posts->isEmpty()) {
            return;
        }

        // Only comments that existed before this reconciliation began may be
        // tombstoned. A webhook can insert a newer row while the remote post
        // snapshots are being fetched, and that row must survive this sweep.
        $tombstoneCandidateIdsByPost = InboxComment::query()
            ->where('account_id', $this->account->id)
            ->whereIn('post_id', $posts->modelKeys())
            ->whereNull('removed_at')
            ->get(['id', 'post_id'])
            ->groupBy('post_id')
            ->map(fn (Collection $comments): array => $comments->pluck('id')->all());

        try {
            $oauth->ensureFreshToken($this->account);
        } catch (OAuthRefreshException $e) {
            if (! $e->requiresReconnect) {
                report($e);
            }

            return;
        }

        $driver = $comments->driver($this->account->social);

        $reconciliations = collect();
        $stopAfterBatch = false;
        $remainingPosts = $posts->values();
        $firstPost = $remainingPosts->shift();

        // Probe one post before any concurrent fan-out. A revoked token or an
        // account-wide scope failure should still stop after a single request.
        if ($firstPost !== null) {
            $stopAfterBatch = ! $this->collectReconciliation(
                $reconciliations,
                $firstPost,
                $this->fetchComments($driver, $firstPost),
            );
        }

        if (! $stopAfterBatch && $remainingPosts->isNotEmpty()) {
            if ($driver instanceof BatchCommentDriver) {
                $remoteIds = $remainingPosts->mapWithKeys(
                    fn (Post $post): array => [$post->getKey() => (string) $post->metadata['platform_id']],
                )->all();
                $results = $driver->listCommentsBatch($this->account, $remoteIds);

                foreach ($remainingPosts as $post) {
                    $result = $results[$post->getKey()] ?? new \RuntimeException(
                        "Comment batch returned no result for post {$post->getKey()}.",
                    );

                    if (! $this->collectReconciliation($reconciliations, $post, $result)) {
                        $stopAfterBatch = true;

                        break;
                    }
                }
            } else {
                foreach ($remainingPosts as $post) {
                    if (! $this->collectReconciliation(
                        $reconciliations,
                        $post,
                        $this->fetchComments($driver, $post),
                    )) {
                        $stopAfterBatch = true;

                        break;
                    }
                }
            }
        }

        $storedByPostId = $writer->storeReconciliations($this->account, $reconciliations);
        $missed = [];
        $syncedPostIds = [];

        try {
            foreach ($reconciliations as $reconciliation) {
                $post = $reconciliation['post'];
                $stored = $storedByPostId->get($post->id, collect());
                $seen = [];
                $tombstoneCandidateIds = $tombstoneCandidateIdsByPost->get($post->id, []);

                foreach ($stored as $comment) {
                    $seen[] = $comment->remote_comment_id;

                    // A foreign comment old enough that its webhook should long have
                    // arrived, created only now by the poll on a post we had synced
                    // before — the webhook missed it. First syncs are excluded (their
                    // backfill is expected), as is anything younger than the grace
                    // window (its webhook may simply still be in flight).
                    if ($reconciliation['previously_synced']
                        && $comment->wasRecentlyCreated
                        && ! $comment->is_owned_by_me
                        && $comment->remote_created_at !== null
                        && $comment->remote_created_at->lt(now()->subMinutes(30))) {
                        $missed[] = $comment->remote_comment_id;
                    }
                }

                // Tombstone comments that vanished from the conversation (deleted/hidden
                // remotely — Threads emits no webhook for that). Only when we actually
                // got replies back, so an empty/failed page never mass-archives a post.
                if ($seen !== [] && $tombstoneCandidateIds !== []) {
                    InboxComment::query()
                        ->where('account_id', $this->account->id)
                        ->where('post_id', $post->id)
                        ->whereKey($tombstoneCandidateIds)
                        ->whereNotIn('remote_comment_id', $seen)
                        ->whereNull('removed_at')
                        ->update([
                            'removed_at' => now(),
                            'status' => InboxCommentStatus::Archived,
                        ]);
                }

                $syncedPostIds[] = $post->id;
            }
        } finally {
            if ($syncedPostIds !== []) {
                Post::query()
                    ->whereKey($syncedPostIds)
                    ->update(['comments_synced_at' => now()]);
            }
        }

        if ($stopAfterBatch) {
            return;
        }

        if ($missed !== []) {
            InboundWebhookEvent::record($this->account->social, InboundWebhookEventKind::SyncCaught, [
                'account_id' => $this->account->id,
                'remote_comment_ids' => $missed,
            ], count($missed));
        }
    }

    /**
     * @return array<int, array<string, mixed>>|\Throwable
     */
    private function fetchComments(CommentDriver $driver, Post $post): array|\Throwable
    {
        try {
            return $driver->listComments($this->account, (string) $post->metadata['platform_id']);
        } catch (\Throwable $e) {
            return $e;
        }
    }

    /**
     * Add one successful remote snapshot to the write batch. False means an
     * account-wide authentication failure should stop the sweep.
     *
     * @param  Collection<int, array{post: Post, rows: array<int, array<string, mixed>>, previously_synced: bool}>  $reconciliations
     * @param  array<int, array<string, mixed>>|\Throwable  $result
     */
    private function collectReconciliation(Collection $reconciliations, Post $post, array|\Throwable $result): bool
    {
        if ($result instanceof \Throwable) {
            // Meta revoked the token out-of-band (password change,
            // deauthorization). It cannot be refreshed and every post would
            // fail the same way, so flag the account for reconnection and stop.
            if ($this->isTokenRevoked($result)) {
                $this->account->update(['disconnected_at' => now()]);

                Log::warning('Comment sync: access token revoked, account flagged for reconnection', [
                    'account_id' => $this->account->id,
                    'social' => $this->account->social,
                ]);

                return false;
            }

            // A permission the token never carried fails identically on every
            // post, so record it once and stop rather than reporting the backlog.
            if ($this->isScopeDenied($result)) {
                $this->recordScopeDenial($this->account, AccountCapability::Inbox, $result);

                Log::warning('Comment sync: missing permission, account flagged for reconnection', [
                    'account_id' => $this->account->id,
                    'social' => $this->account->social,
                ]);

                return false;
            }

            report($result);

            return true;
        }

        $reconciliations->push([
            'post' => $post,
            'rows' => $result,
            'previously_synced' => $post->comments_synced_at !== null,
        ]);

        return true;
    }
}
