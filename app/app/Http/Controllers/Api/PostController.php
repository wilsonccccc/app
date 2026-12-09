<?php

namespace App\Http\Controllers\Api;

use App\Actions\CaptureProductEvent;
use App\Enums\PostCreatedWith;
use App\Enums\PostStatus;
use App\Enums\ScheduledCommentStatus;
use App\Enums\SpacePermission;
use App\Enums\WebhookEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Posts\IndexPostRequest;
use App\Http\Requests\Posts\PostFieldRules;
use App\Http\Requests\Posts\RetryPostRequest;
use App\Http\Requests\Posts\StorePostRequest;
use App\Http\Requests\Posts\UpdatePostRequest;
use App\Http\Resources\PostResource;
use App\Jobs\PublishPost;
use App\Models\Media;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\Media\MediaResolver;
use App\Services\PostQuota;
use App\Services\Posts\PostCreator;
use App\Services\Posts\PostReviewService;
use App\Services\WebhookDispatcher;
use App\Traits\RespondsToInertia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PostController extends Controller
{
    use RespondsToInertia;

    /**
     * List posts.
     *
     * Filterable by status, account, and date range. Pass `statuses[]` or
     * `account_ids[]` to filter by several statuses or accounts at once.
     */
    public function index(IndexPostRequest $request, Space $space): AnonymousResourceCollection
    {
        Gate::authorize('view', $space);

        $validated = $request->validated();

        $status = $validated['status'] ?? null;
        $accountId = $validated['account_id'] ?? null;
        $statuses = array_map('intval', $validated['statuses'] ?? []);
        $accountIds = array_map('intval', $validated['account_ids'] ?? []);
        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;

        $posts = Post::query()
            ->whereIn('account_id', $space->accounts()->pluck('id'))
            ->whereNull('parent_id')
            ->when($status !== null, fn ($q) => $q->where('status', (int) $status))
            ->when($accountId !== null, fn ($q) => $q->where('account_id', (int) $accountId))
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->when($accountIds, fn ($q) => $q->whereIn('account_id', $accountIds))
            ->when($from, fn ($q) => $q->where(function ($q) use ($from) {
                $q->where('scheduled_at', '>=', $from)->orWhere('published_at', '>=', $from);
            }))
            ->when($to, fn ($q) => $q->where(function ($q) use ($to) {
                $q->where('scheduled_at', '<=', $to)->orWhere('published_at', '<=', $to);
            }))
            ->with(['account', 'children.media', 'scheduledComments', 'media'])
            ->latest('scheduled_at')
            ->paginate(min((int) ($validated['per_page'] ?? 15), 200));

        return PostResource::collection($posts);
    }

    /**
     * Get a post.
     */
    public function show(Space $space, Post $post): PostResource
    {
        Gate::authorize('view', $space);
        Gate::authorize('view', $post);

        $post->load(['account', 'children.media', 'scheduledComments', 'media']);

        return new PostResource($post);
    }

    /**
     * Create posts.
     *
     * Creates one or more posts as a cluster. Supports draft, scheduled, or immediate publishing.
     */
    public function store(StorePostRequest $request, PostCreator $creator, PostQuota $quota, PostReviewService $reviews, CaptureProductEvent $events): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();
        $createdWith = $request->routeIs('api.*')
            ? ($request->header('X-Zilfu-Client') === 'cli' ? PostCreatedWith::Cli : PostCreatedWith::Api)
            : PostCreatedWith::Web;
        $space = Space::findOrFail($validated['space_id']);

        Gate::authorize('createPosts', $space);

        $isDraft = $validated['is_draft'] ?? false;
        $canPublish = $space->hasPermission($request->user(), SpacePermission::PublishPosts);
        $hadPosts = $request->user()->posts()->exists();

        if (! $isDraft && ! $canPublish) {
            // Members who can't publish send their posts into approval instead of going
            // live. Create them as drafts (nothing publishes), then submit each post for
            // its own approval carrying the schedule the author chose.
            $created = $creator->create(array_merge($validated, ['is_draft' => true]), $request->user(), $createdWith);

            $at = $validated['at'] ?? null;
            $scheduledAt = $at !== null ? Carbon::createFromTimestampMs($at) : null;

            $submittedReviews = collect();

            foreach ($created as $post) {
                $submittedReviews->push(
                    $reviews->submit(
                        $space,
                        $post,
                        $request->user(),
                        $scheduledAt === null,
                        $scheduledAt,
                        notifyApprovers: false,
                    )
                );
            }

            $reviews->notifyApprovers($submittedReviews);
        } else {
            if (! $isDraft) {
                Gate::authorize('publishPosts', $space);

                $owner = $space->user;
                $needed = count($validated['items']);

                if (! $quota->canCreatePosts($owner, $needed)) {
                    abort(422, $quota->limitMessage($owner, $needed));
                }
            }

            $created = $creator->create($validated, $request->user(), $createdWith);
        }

        $events->handle($request, 'post_created', [
            'first' => ! $hadPosts,
            'count' => count($created),
            'status' => match (true) {
                ! $isDraft && ! $canPublish => 'approval',
                $isDraft => 'draft',
                ($validated['at'] ?? null) !== null => 'scheduled',
                default => 'publish_now',
            },
        ]);

        $posts = Post::query()
            ->whereIn('id', collect($created)->pluck('id'))
            ->with(['account', 'children.media', 'scheduledComments', 'media'])
            ->get();

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => PostResource::collection($posts)->response()->setStatusCode(201),
        );
    }

    /**
     * Update a post.
     *
     * Updates content, media, thread replies, schedule, status, and metadata for a single post.
     */
    public function update(UpdatePostRequest $request, Space $space, Post $post, MediaResolver $resolver, PostQuota $quota): PostResource|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertPostInSpace($space, $post);

        $validated = $request->validated();

        if ($post->parent_id !== null && array_key_exists('children', $validated)) {
            abort(422, 'Cannot set thread replies on a child post.');
        }
        $hasAt = array_key_exists('at', $validated);
        $hasIsDraft = array_key_exists('is_draft', $validated);

        /**
         * Asked of the request rather than of `$validated`, which cannot answer
         * it: `metadata` is an array rule with child rules under it, so
         * Validator::validated() skips the parent key and rebuilds it from
         * whichever children were present — and an empty bag has none, so it
         * arrives as no key at all. Reading it there meant clearing the last
         * setting on a network silently did nothing, which is the very bug the
         * composer was changed to send an empty bag for. UpdatePostRequest arms
         * the YouTube title requirement off the same question.
         */
        $hasMetadata = $request->has('metadata');
        $isDraft = $hasIsDraft ? (bool) $validated['is_draft'] : null;

        if ($isDraft === false) {
            Gate::authorize('publishPosts', $space);
        }

        if ($isDraft === true && $post->status !== PostStatus::Draft) {
            Gate::authorize('publishPosts', $space);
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
        if ($this->conversionExceedsPostQuota($post, $isDraft, $quota)) {
            abort(422, $quota->limitMessage($post->account->space->user));
        }

        $resolved = $resolver->resolveItems([[
            'social' => $post->account->social,
            'main' => ['media' => $validated['media'] ?? []],
            'children' => $validated['children'] ?? [],
        ]], $request->user(), $space)[0];

        DB::transaction(function () use ($post, $validated, $statusOverride, $scheduledAt, $isDraft, $hasAt, $hasIsDraft, $hasMetadata, $resolved, $quota) {
            // Serialize the conversion gate against concurrent updates and creations,
            // mirroring PostCreator and PostReviewService: lock the owner's row before
            // counting and before writing, so two conversions can't both read the same
            // remaining count and land the workspace over the cap. Only conversions that
            // actually charge take the lock — a plain content edit must not queue behind
            // every other edit in the workspace.
            if ($this->conversionChargesPostQuota($post, $isDraft)) {
                $owner = $post->account->space->user;

                User::query()->whereKey($owner->getKey())->lockForUpdate()->first();

                if ($this->conversionExceedsPostQuota($post, $isDraft, $quota)) {
                    abort(422, $quota->limitMessage($owner));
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
            app(WebhookDispatcher::class)->dispatch(WebhookEvent::PostScheduled, $post->account->space, [
                'post_id' => $post->id,
                'cluster_id' => $post->cluster_id,
                'account_id' => $post->account_id,
                'scheduled_at' => $scheduledAt->toIso8601String(),
            ]);
        }

        $post->load(['account', 'children.media', 'scheduledComments', 'media']);

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => new PostResource($post));
    }

    /**
     * Delete a post.
     */
    public function destroy(Request $request, Space $space, Post $post): Response|RedirectResponse
    {
        Gate::authorize('delete', $post);

        $post->delete();

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => response()->noContent(),
        );
    }

    /**
     * Retry publishing a failed post.
     *
     * Resets the post (and any non-published children) from Error to Scheduled,
     * clears the stored error metadata, and re-dispatches the publish job.
     * For threads, already-published children are skipped on retry.
     */
    public function retry(RetryPostRequest $request, Space $space, Post $post): PostResource|RedirectResponse
    {
        Gate::authorize('publishPosts', $space);
        $this->assertPostInSpace($space, $post);

        if ($post->account->disconnected_at !== null) {
            abort(422, 'Account is disconnected. Reconnect before retrying.');
        }

        $clearError = fn (Post $p) => array_diff_key($p->metadata ?? [], array_flip(['error', 'failed_at']));

        DB::transaction(function () use ($post, $clearError) {
            $post->update([
                'status' => PostStatus::Scheduled,
                'metadata' => $clearError($post) ?: null,
            ]);

            foreach ($post->children as $child) {
                if ($child->status === PostStatus::Published) {
                    continue;
                }

                $child->update([
                    'status' => PostStatus::Scheduled,
                    'metadata' => $clearError($child) ?: null,
                ]);
            }

            $post->scheduledComments()
                ->where('status', ScheduledCommentStatus::Skipped)
                ->update(['status' => ScheduledCommentStatus::Pending]);
        });

        PublishPost::dispatch($post->fresh()->load('children'));

        $post->load(['account', 'children.media', 'scheduledComments', 'media']);

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => new PostResource($post));
    }

    /**
     * Whether turning this draft into a counted post would push the workspace owner past the monthly cap.
     *
     * The cap belongs to the space owner (post → account → space → user), not the post's creator, so a
     * member converting a draft draws down the owner's shared pool. Each account is billed separately, so
     * converting a single root draft always costs exactly one post — even when its fan-out siblings are
     * already counted. See conversionChargesPostQuota() for which conversions are charged at all.
     */
    private function conversionExceedsPostQuota(Post $post, ?bool $isDraft, PostQuota $quota): bool
    {
        if (! $this->conversionChargesPostQuota($post, $isDraft)) {
            return false;
        }

        return ! $quota->canCreatePost($post->account->space->user);
    }

    private function assertPostInSpace(Space $space, Post $post): void
    {
        abort_unless($space->accounts()->whereKey($post->account_id)->exists(), 404);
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
