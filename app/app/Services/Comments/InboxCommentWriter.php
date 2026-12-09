<?php

namespace App\Services\Comments;

use App\Enums\CommentReplyStatus;
use App\Enums\InboxCommentStatus;
use App\Models\Account;
use App\Models\CommentReply;
use App\Models\InboxComment;
use App\Models\Post;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

class InboxCommentWriter
{
    /** @var list<string> */
    private const PERSISTED_COLUMNS = [
        'status',
        'account_id',
        'post_id',
        'remote_comment_id',
        'remote_parent_id',
        'thread_root_remote_id',
        'remote_post_id',
        'remote_author_id',
        'author_username',
        'author_name',
        'author_avatar',
        'content',
        'permalink',
        'is_owned_by_me',
        'remote_created_at',
        'latest_activity_at',
        'removed_at',
        'metadata',
        'created_at',
        'updated_at',
    ];

    /**
     * Idempotently upsert an inbound comment. Safe under at-least-once delivery:
     * a concurrent insert of the same (account, remote_comment_id) is caught and
     * folded into an update. `wasRecentlyCreated` is true only for the row that
     * actually created the record, so callers can fire "received" exactly once.
     *
     * On update, cosmetic fields (avatar/name) only overwrite when the incoming
     * value is non-null — so a webhook re-delivery (no avatar) never wipes an
     * avatar the reconciliation poll backfilled.
     *
     * @param  array<string, mixed>  $row
     */
    public function store(Account $account, ?Post $post, array $row): InboxComment
    {
        $key = [
            'account_id' => $account->id,
            'remote_comment_id' => (string) $row['remote_comment_id'],
        ];

        $threadRoot = $this->resolveThreadRoot($account, $row);

        $existing = InboxComment::query()->where($key)->first();

        if ($existing !== null) {
            $this->applyUpdate($existing, $post, $row, $threadRoot);
            $comment = $existing;
        } else {
            try {
                $comment = InboxComment::query()->create(
                    $this->createAttributes($account, $post, $row, $threadRoot),
                );
            } catch (UniqueConstraintViolationException) {
                $comment = InboxComment::query()->where($key)->firstOrFail();
                $this->applyUpdate($comment, $post, $row, $threadRoot);
            }
        }

        // A reply can arrive before its parent (a webhook for someone answering a
        // reply we only have as a pending CommentReply, say). Once the parent is
        // here, pull any comments that self-rooted in the meantime into this thread.
        $this->regroupDescendants($account, (string) $row['remote_comment_id'], $threadRoot);

        $this->settleThread($account, $threadRoot);

        return $comment;
    }

    /**
     * @param  iterable<int, array<string, mixed>>  $rows
     * @return Collection<int, InboxComment>
     */
    public function storeMany(Account $account, Post $post, iterable $rows): Collection
    {
        return $this->storeReconciliations($account, [[
            'post' => $post,
            'rows' => $rows,
        ]])->get($post->id, collect());
    }

    /**
     * Store every successful post reconciliation without repeating the same
     * reads and maintenance work per comment or per post. Single-event ingestion
     * continues to use store(), where immediate descendant repair is desirable.
     *
     * @param  iterable<int, array{post: Post, rows: iterable<int, array<string, mixed>>}>  $reconciliations
     * @return Collection<int, Collection<int, InboxComment>> Comments keyed by post id.
     */
    public function storeReconciliations(Account $account, iterable $reconciliations): Collection
    {
        $items = collect($reconciliations)
            ->flatMap(function (array $reconciliation): Collection {
                return collect($reconciliation['rows'])->map(fn (array $row): array => [
                    'post' => $reconciliation['post'],
                    'row' => $row,
                ]);
            })
            ->sortBy(fn (array $item) => $item['row']['remote_created_at'] ?? '')
            ->reverse()
            ->unique(fn (array $item) => (string) $item['row']['remote_comment_id'])
            ->reverse()
            ->values();

        if ($items->isEmpty()) {
            return collect();
        }

        $rows = $items->pluck('row');
        $postByRemoteId = $items->mapWithKeys(fn (array $item): array => [
            (string) $item['row']['remote_comment_id'] => $item['post'],
        ]);

        $remoteIds = $rows
            ->map(fn (array $row) => (string) $row['remote_comment_id'])
            ->all();

        $commentsByRemoteId = InboxComment::query()
            ->where('account_id', $account->id)
            ->whereIn('remote_comment_id', $remoteIds)
            ->get()
            ->keyBy('remote_comment_id');

        $parentIds = $rows
            ->filter(function (array $row): bool {
                $parentId = isset($row['remote_parent_id']) ? (string) $row['remote_parent_id'] : '';
                $postId = isset($row['remote_post_id']) ? (string) $row['remote_post_id'] : '';

                return $parentId !== '' && ($postId === '' || $parentId !== $postId);
            })
            ->map(fn (array $row) => (string) $row['remote_parent_id'])
            ->unique()
            ->values();

        $knownParents = $parentIds->isEmpty()
            ? collect()
            : InboxComment::query()
                ->where('account_id', $account->id)
                ->whereIn('remote_comment_id', $parentIds)
                ->get(['remote_comment_id', 'thread_root_remote_id']);

        $rootByRemoteId = [];

        foreach ($knownParents->concat($commentsByRemoteId) as $knownComment) {
            $rootByRemoteId[$knownComment->remote_comment_id] = $knownComment->thread_root_remote_id
                ?? $knownComment->remote_comment_id;
        }

        $unknownParentIds = $parentIds
            ->reject(fn (string $parentId): bool => isset($rootByRemoteId[$parentId]))
            ->values();
        $anchorRootByParentId = $this->loadAnchorRoots($account, $unknownParentIds);
        $resolvedRoots = $this->resolveThreadRootsFromMaps($rows, $rootByRemoteId, $anchorRootByParentId);

        $storedByPostId = collect();
        $dirtyComments = collect();
        $touchedRoots = [];
        $processedRoots = [];

        foreach ($rows as $row) {
            $remoteId = (string) $row['remote_comment_id'];
            $threadRoot = $resolvedRoots[$remoteId];
            $post = $postByRemoteId->get($remoteId);
            $comment = $commentsByRemoteId->get($remoteId);

            if ($comment === null) {
                try {
                    $comment = InboxComment::query()->create($this->createAttributes($account, $post, $row, $threadRoot));
                } catch (UniqueConstraintViolationException) {
                    $comment = InboxComment::query()
                        ->where('account_id', $account->id)
                        ->where('remote_comment_id', $remoteId)
                        ->firstOrFail();
                    $this->fillUpdate($comment, $post, $row, $threadRoot);
                }
            } else {
                $this->rememberRoot($touchedRoots, $comment->thread_root_remote_id);
                $this->fillUpdate($comment, $post, $row, $threadRoot);
            }

            if ($comment->isDirty()) {
                $dirtyComments->put($remoteId, $comment);
            }

            $commentsByRemoteId->put($remoteId, $comment);
            $processedRoots[$remoteId] = $threadRoot;
            $this->rememberRoot($touchedRoots, $threadRoot);
            $storedByPostId->put(
                $post->id,
                $storedByPostId->get($post->id, collect())->push($comment),
            );
        }

        $this->persistDirtyComments($dirtyComments);

        foreach ($this->regroupDescendantsMany($account, $processedRoots) as $root) {
            $this->rememberRoot($touchedRoots, $root);
        }

        $this->settleThreads($account, array_keys($touchedRoots));

        return $storedByPostId;
    }

    /**
     * Re-point comments that replied to $parentRemoteId (directly or transitively)
     * into $root. Only touches rows currently rooted elsewhere, so a settled
     * thread is a no-op; the guard caps pathological/cyclic data.
     */
    private function regroupDescendants(Account $account, string $parentRemoteId, string $root): void
    {
        $queue = [$parentRemoteId];
        $guard = 0;

        while ($queue !== [] && $guard++ < 500) {
            $current = array_shift($queue);

            $children = InboxComment::query()
                ->where('account_id', $account->id)
                ->where('remote_parent_id', $current)
                ->where('thread_root_remote_id', '!=', $root)
                ->get(['id', 'remote_comment_id']);

            foreach ($children as $child) {
                $child->update(['thread_root_remote_id' => $root]);
                $queue[] = $child->remote_comment_id;
            }
        }
    }

    /**
     * Repair descendants of every processed comment one level at a time. Stable
     * children are not traversed, matching regroupDescendants(), while a real
     * fragment is followed transitively without one empty query per input row.
     *
     * @param  array<string, string>  $parentRoots
     * @return list<string>
     */
    private function regroupDescendantsMany(Account $account, array $parentRoots): array
    {
        $frontier = $parentRoots;
        $visited = array_fill_keys(array_keys($parentRoots), true);
        $dirtyComments = collect();
        $touchedRoots = [];
        $guard = 0;

        while ($frontier !== [] && $guard++ < 500) {
            $children = InboxComment::query()
                ->where('account_id', $account->id)
                ->whereIn('remote_parent_id', array_keys($frontier))
                ->get();
            $next = [];

            foreach ($children as $child) {
                $remoteId = (string) $child->remote_comment_id;

                if (isset($visited[$remoteId])) {
                    continue;
                }

                $visited[$remoteId] = true;
                $root = $frontier[(string) $child->remote_parent_id];

                if ($child->thread_root_remote_id === $root) {
                    continue;
                }

                $this->rememberRoot($touchedRoots, $child->thread_root_remote_id);
                $this->rememberRoot($touchedRoots, $root);
                $child->thread_root_remote_id = $root;
                $dirtyComments->put($remoteId, $child);
                $next[$remoteId] = $root;
            }

            $frontier = $next;
        }

        $this->persistDirtyComments($dirtyComments);

        return array_keys($touchedRoots);
    }

    /**
     * Resolve the conversation root for an incoming row. A comment that replies
     * directly to the post (or has no parent) is its own root; otherwise it
     * inherits the parent's root. When the parent has not been ingested yet
     * (out-of-order delivery) we default to self — the chronological poll
     * re-runs `store()` once the parent exists and repoints it.
     *
     * @param  array<string, mixed>  $row
     */
    private function resolveThreadRoot(Account $account, array $row): string
    {
        $self = (string) $row['remote_comment_id'];
        $parentId = isset($row['remote_parent_id']) ? (string) $row['remote_parent_id'] : '';
        $postId = isset($row['remote_post_id']) ? (string) $row['remote_post_id'] : '';

        if ($parentId === '' || ($postId !== '' && $parentId === $postId)) {
            return $self;
        }

        $parent = InboxComment::query()
            ->where('account_id', $account->id)
            ->where('remote_comment_id', $parentId)
            ->first(['remote_comment_id', 'thread_root_remote_id']);

        if ($parent !== null) {
            return $parent->thread_root_remote_id ?? $parent->remote_comment_id;
        }

        // The parent may be a reply we published in-app that was never ingested
        // as an owned comment (Threads sends no webhook for our own replies).
        // Anchor to the comment that reply answered so the thread stays whole.
        $anchor = CommentReply::query()
            ->where('account_id', $account->id)
            ->where('metadata->platform_id', $parentId)
            ->first()?->inboxComment;

        if ($anchor !== null) {
            return $anchor->thread_root_remote_id ?? $anchor->remote_comment_id;
        }

        return $self;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, string>  $rootByRemoteId
     * @param  array<string, string>  $anchorRootByParentId
     * @return array<string, string>
     */
    private function resolveThreadRootsFromMaps(
        Collection $rows,
        array $rootByRemoteId,
        array $anchorRootByParentId,
    ): array {
        $rowsByRemoteId = $rows->keyBy(fn (array $row): string => (string) $row['remote_comment_id']);
        $resolvedRoots = [];
        $resolving = [];

        $resolve = function (string $remoteId) use (
            &$resolve,
            &$resolvedRoots,
            &$resolving,
            $rowsByRemoteId,
            $rootByRemoteId,
            $anchorRootByParentId,
        ): string {
            if (isset($resolvedRoots[$remoteId])) {
                return $resolvedRoots[$remoteId];
            }

            if (isset($resolving[$remoteId])) {
                return $remoteId;
            }

            $row = $rowsByRemoteId->get($remoteId);

            if ($row === null) {
                return $rootByRemoteId[$remoteId] ?? $anchorRootByParentId[$remoteId] ?? $remoteId;
            }

            $resolving[$remoteId] = true;
            $parentId = isset($row['remote_parent_id']) ? (string) $row['remote_parent_id'] : '';
            $postId = isset($row['remote_post_id']) ? (string) $row['remote_post_id'] : '';

            if ($parentId === '' || ($postId !== '' && $parentId === $postId)) {
                $root = $remoteId;
            } elseif ($rowsByRemoteId->has($parentId)) {
                $root = $resolve($parentId);
            } else {
                $root = $rootByRemoteId[$parentId] ?? $anchorRootByParentId[$parentId] ?? $remoteId;
            }

            unset($resolving[$remoteId]);

            return $resolvedRoots[$remoteId] = $root;
        };

        foreach ($rowsByRemoteId->keys() as $remoteId) {
            $resolve((string) $remoteId);
        }

        return $resolvedRoots;
    }

    /**
     * @param  Collection<int, string>  $parentIds
     * @return array<string, string>
     */
    private function loadAnchorRoots(Account $account, Collection $parentIds): array
    {
        if ($parentIds->isEmpty()) {
            return [];
        }

        $roots = [];
        $replies = CommentReply::query()
            ->with('inboxComment:id,remote_comment_id,thread_root_remote_id')
            ->where('account_id', $account->id)
            ->whereIn('metadata->platform_id', $parentIds)
            ->get(['id', 'inbox_comment_id', 'metadata']);

        foreach ($replies as $reply) {
            $parentId = $reply->metadata['platform_id'] ?? null;
            $anchor = $reply->inboxComment;

            if ($parentId === null || $anchor === null || isset($roots[$parentId])) {
                continue;
            }

            $roots[$parentId] = $anchor->thread_root_remote_id ?? $anchor->remote_comment_id;
        }

        return $roots;
    }

    /**
     * Recompute the conversation's surfaced state from the whole thread, storing
     * it on the lead comment (the first inbound message — the row we list).
     * Status follows who spoke last: Open when their newest turn is unanswered,
     * Replied when ours (a platform reply or a pending/published in-app reply) is
     * newest. An archived conversation stays archived on a plain reconcile, but
     * a genuinely new inbound turn reopens it so nothing is missed.
     * `latest_activity_at` always tracks the newest turn so active conversations
     * sort to the top.
     */
    private function settleThread(Account $account, string $threadRoot): void
    {
        $this->settleThreads($account, [$threadRoot]);
    }

    /** @param  list<string>  $threadRoots */
    private function settleThreads(Account $account, array $threadRoots): void
    {
        $threadRoots = array_values(array_unique(array_filter(
            $threadRoots,
            fn (string $threadRoot): bool => $threadRoot !== '',
        )));

        if ($threadRoots === []) {
            return;
        }

        $commentsByRoot = InboxComment::query()
            ->where('account_id', $account->id)
            ->whereIn('thread_root_remote_id', $threadRoots)
            ->get()
            ->groupBy('thread_root_remote_id');

        $commentIds = $commentsByRoot->flatten(1)->pluck('id');
        $repliesByCommentId = $commentIds->isEmpty()
            ? collect()
            : CommentReply::query()
                ->whereIn('inbox_comment_id', $commentIds)
                ->whereIn('status', [
                    CommentReplyStatus::Draft,
                    CommentReplyStatus::Processing,
                    CommentReplyStatus::Published,
                ])
                ->get(['inbox_comment_id', 'metadata', 'published_at', 'created_at'])
                ->groupBy('inbox_comment_id');
        $dirtyLeads = collect();

        foreach ($commentsByRoot as $comments) {
            $lead = $comments->where('is_owned_by_me', false)
                ->sortBy([['remote_created_at', 'asc'], ['id', 'asc']])
                ->first();

            if ($lead === null) {
                continue;
            }

            $ownedRemoteIds = $comments->where('is_owned_by_me', true)->pluck('remote_comment_id')->all();

            $lastInbound = $comments->where('is_owned_by_me', false)->max('remote_created_at');

            $threadReplies = $comments->flatMap(
                fn (InboxComment $comment) => $repliesByCommentId->get($comment->id, collect()),
            );
            $lastOwned = $comments->where('is_owned_by_me', true)
                ->pluck('remote_created_at')
                ->push($this->latestAppReplyAt($threadReplies, $ownedRemoteIds))
                ->filter()
                ->max();

            $weSpokeLast = $lastOwned !== null && ($lastInbound === null || $lastOwned >= $lastInbound);

            if ($lead->status === InboxCommentStatus::Archived) {
                // Archive stays put on a plain reconcile, but a genuinely new inbound
                // turn (newer than anything we'd already settled) reopens it so it
                // can't be missed.
                $hasNewInbound = $lastInbound !== null
                    && ($lead->latest_activity_at === null || $lastInbound > $lead->latest_activity_at);

                if ($hasNewInbound) {
                    $lead->status = InboxCommentStatus::Open;
                }
            } else {
                $lead->status = $weSpokeLast ? InboxCommentStatus::Replied : InboxCommentStatus::Open;
            }

            // Backfill the post link from any sibling that has it, so a reply that
            // self-rooted via webhook (no post mapping) still shows "in reply to…".
            if ($lead->post_id === null) {
                $siblingPostId = $comments->pluck('post_id')->filter()->first();

                if ($siblingPostId !== null) {
                    $lead->post_id = $siblingPostId;
                }
            }

            $lead->latest_activity_at = collect([$comments->max('remote_created_at'), $lastOwned])->filter()->max();

            if ($lead->isDirty()) {
                $dirtyLeads->put($lead->id, $lead);
            }
        }

        $this->persistDirtyComments($dirtyLeads);
    }

    /**
     * Newest moment we replied in-app within the thread, but only counting replies
     * not yet echoed back as an owned comment. Once a reply is mirrored on-platform
     * its owned comment carries the authoritative time; double-counting the in-app
     * row's server clock could wrongly beat a later inbound reply and mark the
     * conversation answered.
     *
     * @param  Collection<int, CommentReply>  $replies
     * @param  array<int, string>  $ownedRemoteIds
     */
    private function latestAppReplyAt(Collection $replies, array $ownedRemoteIds): mixed
    {
        return $replies
            ->reject(function (CommentReply $reply) use ($ownedRemoteIds) {
                $platformId = $reply->metadata['platform_id'] ?? null;

                return $platformId !== null && in_array($platformId, $ownedRemoteIds, true);
            })
            ->map(fn (CommentReply $reply) => $reply->published_at ?? $reply->created_at)
            ->max();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function applyUpdate(InboxComment $comment, ?Post $post, array $row, string $threadRoot): void
    {
        $this->fillUpdate($comment, $post, $row, $threadRoot);
        $comment->save();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function fillUpdate(InboxComment $comment, ?Post $post, array $row, string $threadRoot): void
    {
        $comment->fill([
            'remote_parent_id' => $row['remote_parent_id'] ?? $comment->remote_parent_id,
            'thread_root_remote_id' => $threadRoot,
            'remote_post_id' => $row['remote_post_id'] ?? $comment->remote_post_id,
            'remote_author_id' => $row['remote_author_id'] ?? $comment->remote_author_id,
            'author_username' => $row['author_username'] ?? $comment->author_username,
            'author_name' => $row['author_name'] ?? $comment->author_name,
            // Don't clobber a backfilled avatar with a null from a webhook re-delivery.
            'author_avatar' => $row['author_avatar'] ?? $comment->author_avatar,
            'content' => $row['content'] ?? $comment->content,
            'permalink' => $row['permalink'] ?? $comment->permalink,
            // Authorship never changes: once ours, stay ours. A later re-delivery with
            // a missing/mismatched handle must not flip it back to an unread comment.
            'is_owned_by_me' => $comment->is_owned_by_me || (bool) ($row['is_owned_by_me'] ?? false),
            'remote_created_at' => $row['remote_created_at'] ?? $comment->remote_created_at,
            'metadata' => array_merge($comment->metadata ?? [], $row['metadata'] ?? []),
        ]);

        if ($post !== null) {
            $comment->post_id = $post->id;
        }

        // Seeing the comment in a fetch means it is not removed; undo any prior
        // tombstone (handles a transient miss or an un-deleted comment).
        if ($comment->removed_at !== null) {
            $comment->removed_at = null;

            if ($comment->status === InboxCommentStatus::Archived) {
                $comment->status = InboxCommentStatus::Open;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function createAttributes(Account $account, ?Post $post, array $row, string $threadRoot): array
    {
        return [
            'account_id' => $account->id,
            'remote_comment_id' => (string) $row['remote_comment_id'],
            'post_id' => $post?->id,
            'remote_parent_id' => $row['remote_parent_id'] ?? null,
            'thread_root_remote_id' => $threadRoot,
            'remote_post_id' => $row['remote_post_id'] ?? null,
            'remote_author_id' => $row['remote_author_id'] ?? null,
            'author_username' => $row['author_username'] ?? null,
            'author_name' => $row['author_name'] ?? null,
            'author_avatar' => $row['author_avatar'] ?? null,
            'content' => $row['content'] ?? null,
            'permalink' => $row['permalink'] ?? null,
            'is_owned_by_me' => (bool) ($row['is_owned_by_me'] ?? false),
            'remote_created_at' => $row['remote_created_at'] ?? null,
            'metadata' => $row['metadata'] ?? [],
            'status' => InboxCommentStatus::Open,
        ];
    }

    /** @param  Collection<int|string, InboxComment>  $comments */
    private function persistDirtyComments(Collection $comments): void
    {
        $comments
            ->unique('id')
            ->filter(fn (InboxComment $comment): bool => $comment->isDirty())
            ->groupBy(function (InboxComment $comment): string {
                $columns = array_keys($comment->getDirty());
                sort($columns);

                return implode('|', $columns);
            })
            ->each(function (Collection $group): void {
                $updatedAt = now();

                foreach ($group as $comment) {
                    $comment->setUpdatedAt($updatedAt);
                }

                $updateColumns = array_values(array_diff(
                    array_keys($group->first()->getDirty()),
                    ['id', 'account_id', 'remote_comment_id', 'created_at'],
                ));
                $values = $group->map(function (InboxComment $comment): array {
                    $attributes = $comment->getAttributes();

                    return collect(self::PERSISTED_COLUMNS)
                        ->mapWithKeys(fn (string $column): array => [$column => $attributes[$column] ?? null])
                        ->all();
                })->values()->all();

                InboxComment::query()->upsert(
                    $values,
                    ['account_id', 'remote_comment_id'],
                    $updateColumns,
                );

                foreach ($group as $comment) {
                    $comment->syncChanges();
                    $comment->syncOriginal();
                }
            });
    }

    /** @param  array<string, true>  $roots */
    private function rememberRoot(array &$roots, mixed $root): void
    {
        if ($root !== null && $root !== '') {
            $roots[(string) $root] = true;
        }
    }
}
