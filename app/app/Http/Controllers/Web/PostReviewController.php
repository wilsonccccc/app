<?php

namespace App\Http\Controllers\Web;

use App\Enums\PostStatus;
use App\Enums\SpacePermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reviews\RequestChangesRequest;
use App\Http\Requests\Reviews\StoreReviewCommentRequest;
use App\Http\Requests\Reviews\SubmitForApprovalRequest;
use App\Models\Post;
use App\Models\PostReview;
use App\Models\Space;
use App\Services\Posts\PostReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class PostReviewController extends Controller
{
    public function __construct(private PostReviewService $reviews) {}

    /**
     * Submit a single draft post for approval.
     */
    public function submit(SubmitForApprovalRequest $request, Space $space): RedirectResponse
    {
        $user = $request->user();

        if ($space->hasPermission($user, SpacePermission::PublishPosts)) {
            abort(422, 'You can publish directly, so this post does not need approval.');
        }

        $post = Post::query()
            ->whereKey($request->validated('post_id'))
            ->whereNull('parent_id')
            ->whereHas('account', fn ($query) => $query->where('space_id', $space->id))
            ->first();

        abort_if($post === null, 404);
        abort_unless(
            $post->status === PostStatus::Draft,
            422,
            'Only drafts can be submitted for approval.'
        );

        $at = $request->validated('at');
        $scheduledAt = $at !== null ? Carbon::createFromTimestampMs($at) : null;
        $publishNow = $scheduledAt === null;

        $this->reviews->submit($space, $post, $user, $publishNow, $scheduledAt);

        return redirect()->back()->with('success', 'Submitted for approval.');
    }

    /**
     * Approve a pending post.
     */
    public function approve(Request $request, Space $space, Post $post): RedirectResponse
    {
        Gate::authorize('approvePosts', $space);

        $review = $this->resolveReview($space, $post);

        $this->reviews->approve($review, $request->user());

        return redirect()->back()->with('success', 'Post approved.');
    }

    /**
     * Send a pending post back to draft with actionable feedback.
     */
    public function requestChanges(RequestChangesRequest $request, Space $space, Post $post): RedirectResponse
    {
        $review = $this->resolveReview($space, $post);
        $user = $request->user();

        $this->reviews->requestChanges($review, $user, $request->validated('comment'));

        return redirect()->back()->with('success', 'Changes requested.');
    }

    /**
     * Author pulls a post back out of review.
     */
    public function withdraw(Request $request, Space $space, Post $post): RedirectResponse
    {
        $review = $this->resolveReview($space, $post);

        abort_unless($review->requested_by_user_id === $request->user()->id, 403);

        $this->reviews->withdraw($review);

        return redirect()->back()->with('success', 'Withdrawn from review.');
    }

    /** Add a comment that every review participant can see. */
    public function comment(StoreReviewCommentRequest $request, Space $space, Post $post): RedirectResponse
    {
        $review = $this->resolveReview($space, $post);
        $user = $request->user();

        $this->reviews->comment($review, $user, $request->validated('body'));

        return redirect()->back();
    }

    private function resolveReview(Space $space, Post $post): PostReview
    {
        return PostReview::query()
            ->where('space_id', $space->id)
            ->where('post_id', $post->id)
            ->firstOrFail();
    }
}
