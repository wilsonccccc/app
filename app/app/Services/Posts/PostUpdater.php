<?php

namespace App\Services\Posts;

use App\Enums\PostStatus;
use App\Enums\WebhookEvent;
use App\Http\Requests\Posts\PostFieldRules;
use App\Jobs\PublishPost;
use App\Models\Media;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\Media\MediaResolver;
use App\Services\PostQuota;
use App\Services\WebhookDispatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PostUpdater
{
    public function __construct(
        private MediaResolver $resolver,
        private PostQuota $quota,
        private WebhookDispatcher $webhooks,
    ) {}

    /**
     * Apply a partial update to one post: content, media, thread replies,
     * schedule, status and settings. Only the keys `$validated` carries are
     * written.
     *
     * The caller has already checked that `$user` may edit the post and that
     * it belongs to `$space`. Publishing is checked here, because whether it is
     * needed depends on the payload.
     *
     * `$hasMetadata` says whether the payload carried a `metadata` key at all,
     * which `$validated` cannot: an empty bag is dropped by validation, and an
     * empty bag is how a caller clears the last setting.
     *
     * @param  array<string, mixed>  $validated
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    public function update(Post $post, Space $space, User $user, array $validated, bool $hasMetadata): Post
    {
        if ($post->parent_id !== null && array_key_exists('children', $validated)) {
            abort(422, 'Cannot set thread replies on a child post.');
        }
        $hasAt = array_key_exists('at', $validated);
        $hasIsDraft = array_key_exists('is_draft', $validated);

        $isDraft = $hasIsDraft ? (bool) $validated['is_draft'] : null;

        if ($isDraft === false) {
            Gate::forUser($user)->authorize('publishPosts', $space);
        }

        if ($isDraft === true && $post->status !== PostStatus::Draft) {
            Gate::forUser($user)->authorize('publishPosts', $space);
        }

        $scheduledAt = $hasAt && $validated['at'] !== null
            ? Carbon::createFromTimestampMs($validated['at'])
            : null;
        $publishNow = $isDraft === false && (! $hasAt || $validated['at'] === null);

        if ($publishNow) {
            $scheduledAt = now();
        }

        $statusOverride = match (true) {
            $isDraft === true => PostStatus::Draft,
            $isDraft === false => PostStatus::Scheduled,
            default => null,
        };

        // Refuse before resolving media, not just inside the transaction below.
        // resolveItems() creates Media rows and queues optimization outside the
        // transaction, so a conversion rejected later would leave them orphaned.
        // This check is unlocked and can be raced; the locked one inside the
        // transaction is what actually enforces the cap.
        if ($this->conversionExceedsPostQuota($post, $isDraft)) {
            abort(422, $this->quota->limitMessage($post->account->space->user));
        }

        $resolved = $this->resolver->resolveItems([[
            'social' => $post->account->social,
            'main' => ['media' => $validated['media'] ?? []],
            'children' => $validated['children'] ?? [],
        ]], $user, $space)[0];

        DB::transaction(function () use ($post, $validated, $statusOverride, $scheduledAt, $isDraft, $hasAt, $hasIsDraft, $hasMetadata, $resolved) {
            // Serialize the conversion gate against concurrent updates and creations,
            // mirroring PostCreator and PostReviewService: lock the owner's row before
            // counting and before writing, so two conversions can't both read the same
            // remaining count and land the workspace over the cap. Only conversions that
            // actually charge take the lock — a plain content edit must not queue behind
            // every other edit in the workspace.
            if ($this->conversionChargesPostQuota($post, $isDraft)) {
                $owner = $post->account->space->user;

                User::query()->whereKey($owner->getKey())->lockForUpdate()->first();

                if ($this->conversionExceedsPostQuota($post, $isDraft)) {
                    abort(422, $this->quota->limitMessage($owner));
                }
            }

            $updates = [];

            if (array_key_exists('content', $validated)) {
                $updates['content'] = $validated['content'];
            }

            if ($hasMetadata) {
                $metadata = array_filter($validated['metadata'] ?? [], fn ($v) => $v !== null && $v !== '');

                /**
                 * The request's bag replaces the *settings* in this column and
                 * nothing else. The same column carries what publishing wrote
                 * there — the error that explains an Error post, the permalink,
                 * the platform id — and a writer's bag never names any of them,
                 * so replacing it wholesale blanked them on an ordinary edit.
                 * The composer sends an empty bag whenever the platform has
                 * settings at all, which is precisely how a Threads post that
                 * failed lost the reason it failed.
                 */
                $kept = array_diff_key(
                    $post->metadata ?? [],
                    array_flip(PostFieldRules::metadataKeys()),
                );

                $merged = array_merge($kept, $metadata);
                $updates['metadata'] = $merged ?: null;
            }

            if ($statusOverride !== null) {
                $updates['status'] = $statusOverride;
            }

            if ($hasAt || $hasIsDraft) {
                $updates['scheduled_at'] = $isDraft === true ? null : $scheduledAt;
            }

            if (! empty($updates)) {
                $post->update($updates);
            }

            $detached = [];

            if (array_key_exists('media', $validated)) {
                $detached = [...$detached, ...$this->detachMedia($post)];
                $this->attachMedia($post, $resolved['main']);
            }

            if (array_key_exists('children', $validated)) {
                foreach ($post->children as $child) {
                    $detached = [...$detached, ...$this->detachMedia($child)];
                    $child->delete();
                }

                foreach ($validated['children'] ?? [] as $index => $child) {
                    $childPost = Post::create([
                        'content' => $child['content'],
                        'status' => $statusOverride ?? $post->status,
                        'order' => $index + 1,
                        'scheduled_at' => $isDraft === true ? null : ($scheduledAt ?? $post->scheduled_at),
                        'cluster_id' => $post->cluster_id,
                        'created_with' => $post->created_with,
                        'parent_id' => $post->id,
                        'user_id' => $post->user_id,
                        'account_id' => $post->account_id,
                    ]);
                    $this->attachMedia($childPost, $resolved['children'][$index] ?? []);
                }
            }

            $this->pruneDetachedMedia($detached);
        });

        if ($publishNow) {
            PublishPost::dispatch($post->fresh());
        }

        if ($isDraft === false && ! $publishNow && $scheduledAt !== null) {
            $this->webhooks->dispatch(WebhookEvent::PostScheduled, $post->account->space, [
                'post_id' => $post->id,
                'cluster_id' => $post->cluster_id,
                'account_id' => $post->account_id,
                'scheduled_at' => $scheduledAt->toIso8601String(),
            ]);
        }

        return $post;
    }

    /**
     * Whether turning this draft into a counted post would push the workspace owner past the monthly cap.
     *
     * The cap belongs to the space owner (post → account → space → user), not the post's creator, so a
     * member converting a draft draws down the owner's shared pool. Each account is billed separately, so
     * converting a single root draft always costs exactly one post — even when its fan-out siblings are
     * already counted. See conversionChargesPostQuota() for which conversions are charged at all.
     */
    private function conversionExceedsPostQuota(Post $post, ?bool $isDraft): bool
    {
        if (! $this->conversionChargesPostQuota($post, $isDraft)) {
            return false;
        }

        return ! $this->quota->canCreatePost($post->account->space->user);
    }

    /**
     * Whether this update converts a draft into a row the counter will charge for — the cheap,
     * count-free half of the gate, so callers can decide whether the owner's row needs locking.
     *
     * Thread replies (`parent_id` set) are exempt: PostQuota only counts root rows, so converting a
     * reply costs nothing and must never be refused — charging for it would 422 an action the counter
     * ignores. A draft carried over from a previous month was never charged against this month's pool,
     * mirroring PostQuota's created_at window.
     */
    private function conversionChargesPostQuota(Post $post, ?bool $isDraft): bool
    {
        if ($isDraft !== false || $post->status !== PostStatus::Draft) {
            return false;
        }

        if ($post->parent_id !== null) {
            return false;
        }

        return $post->created_at >= Carbon::now('UTC')->startOfMonth();
    }

    /**
     * Let go of a post's media without deleting it, and say what was let go of.
     *
     * The rows outlive the post they hung off deliberately — the replacements
     * this update is about to attach were resolved before the transaction
     * opened, and for a thread they may be these very rows, which a child's
     * cascade would otherwise take out from under it.
     *
     * A mass update fires no model events, so nothing observes the transition
     * and the ids have to be carried out by hand for {@see pruneDetachedMedia}
     * to finish the job.
     *
     * @return list<int>
     */
    private function detachMedia(Post $post): array
    {
        $ids = $post->media()->pluck('id')->all();

        $post->media()->update(['post_id' => null]);

        return $ids;
    }

    /**
     * Delete what nothing picked back up.
     *
     * A row detached above and not re-attached below is unreachable: the
     * library lists by `space_id`, which a replica never had, and no cascade
     * reaches a row attached to no post. Left behind it is worse than dead
     * weight — it still shares the upload's `path`, so it satisfies the "some
     * other row points here" guard that keeps the object and its derivatives
     * alive, forever, on behalf of a row nobody can see or delete.
     *
     * Only the rows this update let go of, and only while both keys are still
     * null: one re-adopted here, or belonging to the library, is neither.
     *
     * The objects are left alone — the row is what was unreachable, the upload
     * may still be shared, and `media:prune-objects` sweeps what ends up
     * pointed at by nothing. Storage IO does not belong in this transaction.
     *
     * @param  list<int>  $ids
     */
    private function pruneDetachedMedia(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        Media::query()
            ->whereIn('id', $ids)
            ->whereNull('post_id')
            ->whereNull('space_id')
            ->delete();
    }

    /**
     * @param  array<int, \App\Models\Media>  $rows
     */
    private function attachMedia(Post $post, array $rows): void
    {
        foreach ($rows as $media) {
            if ($media->post_id !== null || $media->space_id !== null) {
                $replica = $media->replicate(['id']);
                $replica->post_id = $post->id;
                $replica->space_id = null;
                $replica->save();
            } else {
                $media->update(['post_id' => $post->id]);
            }
        }
    }
}
