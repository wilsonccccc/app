<?php

namespace App\Http\Controllers\Api;

use App\Actions\CaptureProductEvent;
use App\Enums\PostCreatedWith;
use App\Enums\SpacePermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Posts\IndexPostRequest;
use App\Http\Requests\Posts\RetryPostRequest;
use App\Http\Requests\Posts\StorePostRequest;
use App\Http\Requests\Posts\UpdatePostRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Models\Space;
use App\Services\PostQuota;
use App\Services\Posts\PostCreator;
use App\Services\Posts\PostRetrier;
use App\Services\Posts\PostReviewService;
use App\Services\Posts\PostUpdater;
use App\Traits\RespondsToInertia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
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
    public function update(UpdatePostRequest $request, Space $space, Post $post, PostUpdater $updater): PostResource|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertPostInSpace($space, $post);

        /**
         * `has()` is asked of the request rather than of the validated data,
         * which cannot answer it: `metadata` is an array rule with child rules
         * under it, so Validator::validated() skips the parent key and rebuilds
         * it from whichever children were present. An empty bag has none, so it
         * arrives as no key at all, and clearing the last setting on a network
         * would silently do nothing.
         */
        $updater->update($post, $space, $request->user(), $request->validated(), $request->has('metadata'));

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
    public function retry(RetryPostRequest $request, Space $space, Post $post, PostRetrier $retrier): PostResource|RedirectResponse
    {
        Gate::authorize('publishPosts', $space);
        $this->assertPostInSpace($space, $post);

        $retrier->retry($post);

        $post->load(['account', 'children.media', 'scheduledComments', 'media']);

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => new PostResource($post));
    }

    private function assertPostInSpace(Space $space, Post $post): void
    {
        abort_unless($space->accounts()->whereKey($post->account_id)->exists(), 404);
    }
}
