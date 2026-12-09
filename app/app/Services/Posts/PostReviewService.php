<?php

namespace App\Services\Posts;

use App\Enums\PostStatus;
use App\Enums\WebhookEvent;
use App\Jobs\PublishPost;
use App\Mail\Approvals\ApprovalRequested;
use App\Mail\Approvals\ChangesRequested;
use App\Mail\Approvals\NewReviewComment;
use App\Mail\Approvals\PostApproved;
use App\Models\Post;
use App\Models\PostReview;
use App\Models\ReviewComment;
use App\Models\Space;
use App\Models\User;
use App\Services\PostQuota;
use App\Services\WebhookDispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class PostReviewService
{
    public function __construct(
        private WebhookDispatcher $webhooks,
        private PostQuota $quota,
    ) {}

    /**
     * Submit a single post for approval. Reuses any existing review row for the
     * post (e.g. after a previous "request changes" round), resetting its
     * decision so the post re-enters the queue.
     *
     * This is where a draft starts costing: pending posts count toward the
     * owner's pool, so review is the charging moment and approval is free. A
     * post that already counts — one created straight to Scheduled and only then
     * routed to review — is charged nothing extra, hence the Draft-only gate.
     */
    public function submit(
        Space $space,
        Post $post,
        User $requester,
        bool $publishNow,
        ?Carbon $scheduledAt,
        bool $notifyApprovers = true,
    ): PostReview {
        $review = DB::transaction(function () use ($space, $post, $requester, $publishNow, $scheduledAt) {
            $owner = $space->user;

            if ($owner !== null && $this->submissionChargesQuota($post)) {
                // Serialize against concurrent creations, mirroring PostCreator's
                // lock so two submissions can't both slip past the cap.
                User::query()->whereKey($owner->getKey())->lockForUpdate()->first();

                if (! $this->quota->canCreatePost($owner)) {
                    abort(422, $this->quota->limitMessage($owner));
                }
            }

            $review = PostReview::query()
                ->where('post_id', $post->id)
                ->lockForUpdate()
                ->first();

            // Preserve a completed decision as immutable history before the row
            // is reset and reused for this fresh approval round.
            if ($review !== null && $review->decision !== null) {
                $this->archiveRound($review);
            }

            $review ??= new PostReview(['post_id' => $post->id]);

            $review->fill([
                'space_id' => $space->id,
                'requested_by_user_id' => $requester->id,
                'requested_at' => now(),
                'decided_by_user_id' => null,
                'decision' => null,
                'decided_at' => null,
                'publish_now' => $publishNow,
                'scheduled_at' => $publishNow ? null : $scheduledAt,
            ])->save();

            $this->threadQuery($post->id)->update([
                'status' => PostStatus::PendingApproval,
                'scheduled_at' => $publishNow ? null : $scheduledAt,
            ]);

            return $review;
        });

        if ($notifyApprovers) {
            $this->notifyApprovers(collect([$review]));
        }

        return $review;
    }

    /**
     * Notify once for one composer submission, even when it fanned out into
     * several per-account reviews. Decisions remain independent; the inbox
     * groups the variants under the same cluster.
     *
     * @param  Collection<int, PostReview>  $reviews
     */
    public function notifyApprovers(Collection $reviews): void
    {
        /** @var PostReview|null $first */
        $first = $reviews->first();

        if ($first === null) {
            return;
        }

        foreach ($first->approvers() as $approver) {
            Mail::to($approver->email)->send(new ApprovalRequested($first, $approver, $reviews->count()));
        }
    }

    /**
     * Approve a pending review: move the post to Scheduled (or publish it
     * immediately), exactly as if the requester had been allowed to publish.
     */
    public function approve(PostReview $review, User $decider): PostReview
    {
        $review = DB::transaction(function () use ($review, $decider) {
            $review = $this->lockPending($review);

            // No quota check here on purpose: a pending post was already charged
            // when it was submitted, and approving it only moves it from
            // PendingApproval to Scheduled — both of which count. Charging again
            // would double-bill, and refusing here is what used to publish a
            // fan-out to some of its accounts and not the rest.
            $this->threadQuery($review->post_id)->update([
                'status' => PostStatus::Scheduled,
                'scheduled_at' => $review->publish_now ? now() : $review->scheduled_at,
            ]);

            $review->fill([
                'decided_by_user_id' => $decider->id,
                'decision' => PostReview::DECISION_APPROVED,
                'decided_at' => now(),
            ])->save();

            return $review;
        });

        if ($review->publish_now) {
            if ($review->post !== null) {
                PublishPost::dispatch($review->post);
            }
        } else {
            $this->dispatchScheduledWebhooks($review);
        }

        Mail::to($review->requester->email)->send(new PostApproved($review));

        return $review;
    }

    /**
     * Send a pending review back to draft with actionable feedback.
     */
    public function requestChanges(
        PostReview $review,
        User $decider,
        ?string $comment,
    ): PostReview {
        $review = DB::transaction(function () use ($review, $decider, $comment) {
            $review = $this->lockPending($review);

            $this->threadQuery($review->post_id)->update([
                'status' => PostStatus::Draft,
                'scheduled_at' => null,
            ]);

            $review->fill([
                'decided_by_user_id' => $decider->id,
                'decision' => PostReview::DECISION_CHANGES_REQUESTED,
                'decided_at' => now(),
            ])->save();

            if ($comment !== null && trim($comment) !== '') {
                $review->comments()->create([
                    'user_id' => $decider->id,
                    'body' => $comment,
                ]);
            }

            return $review;
        });

        Mail::to($review->requester->email)->send(new ChangesRequested($review, $comment));

        return $review;
    }

    /**
     * Author pulls a post back out of review, restoring edit access.
     */
    public function withdraw(PostReview $review): void
    {
        DB::transaction(function () use ($review) {
            $review = $this->lockPending($review);

            $this->threadQuery($review->post_id)->update([
                'status' => PostStatus::Draft,
                'scheduled_at' => null,
            ]);

            $review->delete();
        });
    }

    /** Add a comment that every review participant can see. */
    public function comment(PostReview $review, User $author, string $body): ReviewComment
    {
        $comment = $review->comments()->create([
            'user_id' => $author->id,
            'body' => $body,
        ]);

        $this->notifyNewComment($review, $comment, $author);

        return $comment;
    }

    /**
     * The post under review plus its thread children — every row whose status
     * moves together through the approval lifecycle.
     */
    private function threadQuery(int $postId): Builder
    {
        return Post::query()->where(function (Builder $query) use ($postId) {
            $query->where('id', $postId)->orWhere('parent_id', $postId);
        });
    }

    /**
     * Snapshot a review's completed decision into its immutable round history
     * before the row is reused for a new approval cycle.
     */
    private function archiveRound(PostReview $review): void
    {
        $review->rounds()->create([
            'requested_by_user_id' => $review->requested_by_user_id,
            'requested_at' => $review->requested_at,
            'decided_by_user_id' => $review->decided_by_user_id,
            'decision' => $review->decision,
            'decided_at' => $review->decided_at,
            'publish_now' => $review->publish_now,
            'scheduled_at' => $review->scheduled_at,
        ]);
    }

    /**
     * Re-load and lock the review, failing fast if it is no longer awaiting a
     * decision (guards against concurrent approve / edit / re-submit races).
     */
    private function lockPending(PostReview $review): PostReview
    {
        $fresh = PostReview::query()->whereKey($review->getKey())->lockForUpdate()->first();

        $stillPending = $fresh !== null
            && $fresh->isPending()
            && Post::query()
                ->whereKey($fresh->post_id)
                ->where('status', PostStatus::PendingApproval)
                ->exists();

        if (! $stillPending) {
            abort(409, 'This post is no longer awaiting approval.');
        }

        return $fresh;
    }

    /**
     * Whether sending this post to review adds to the owner's monthly pool.
     *
     * Only a draft does: anything else already counts, so re-submitting it costs
     * nothing. Thread replies never count (only the root they hang off does),
     * and a post carried over from an earlier month was never charged against
     * this one, so neither can trip the cap.
     */
    private function submissionChargesQuota(Post $post): bool
    {
        if ($post->status !== PostStatus::Draft || $post->parent_id !== null) {
            return false;
        }

        return $post->created_at >= Carbon::now('UTC')->startOfMonth();
    }

    private function dispatchScheduledWebhooks(PostReview $review): void
    {
        $post = $review->post()->with('account.space')->first();
        $space = $post?->account?->space;

        if ($post === null || $space === null) {
            return;
        }

        $this->webhooks->dispatch(WebhookEvent::PostScheduled, $space, [
            'post_id' => $post->id,
            'cluster_id' => $post->cluster_id,
            'account_id' => $post->account_id,
            'scheduled_at' => $post->scheduled_at?->toIso8601String(),
        ]);
    }

    private function notifyNewComment(PostReview $review, ReviewComment $comment, User $author): void
    {
        $review->loadMissing(['requester', 'comments.author']);

        foreach ($review->participants() as $user) {
            if ($user->id === $author->id) {
                continue;
            }

            Mail::to($user->email)->send(new NewReviewComment($review, $comment));
        }
    }
}
