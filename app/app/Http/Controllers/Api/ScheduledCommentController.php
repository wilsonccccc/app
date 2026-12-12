<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Posts\StoreScheduledCommentRequest;
use App\Http\Requests\Posts\UpdateScheduledCommentRequest;
use App\Http\Resources\ScheduledCommentResource;
use App\Models\Post;
use App\Models\ScheduledComment;
use App\Models\Space;
use App\Services\Posts\FollowUpComments;
use App\Traits\RespondsToInertia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ScheduledCommentController extends Controller
{
    use RespondsToInertia;

    /**
     * Attach a follow-up comment to an existing post. If the post has already
     * published, the comment is armed immediately against its remote id.
     */
    public function store(StoreScheduledCommentRequest $request, Space $space, Post $post, FollowUpComments $comments): ScheduledCommentResource|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertPostInSpace($space, $post);

        $validated = $request->validated();

        $comment = $comments->attach($post, $request->user(), $validated['content'], $validated['delay_minutes']);

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => new ScheduledCommentResource($comment));
    }

    /**
     * Edit a pending or armed follow-up comment.
     */
    public function update(UpdateScheduledCommentRequest $request, Space $space, ScheduledComment $scheduledComment, FollowUpComments $comments): ScheduledCommentResource|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertCommentInSpace($space, $scheduledComment);

        $comments->edit($scheduledComment, $request->validated());

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => new ScheduledCommentResource($scheduledComment));
    }

    /**
     * Cancel a follow-up comment before it publishes.
     */
    public function destroy(Request $request, Space $space, ScheduledComment $scheduledComment, FollowUpComments $comments): Response|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertCommentInSpace($space, $scheduledComment);

        abort_unless($scheduledComment->user_id === $request->user()->id, 403);

        $comments->cancel($scheduledComment);

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => response()->noContent());
    }

    private function assertPostInSpace(Space $space, Post $post): void
    {
        abort_unless($space->accounts()->whereKey($post->account_id)->exists(), 404);
    }

    private function assertCommentInSpace(Space $space, ScheduledComment $comment): void
    {
        abort_unless($space->accounts()->whereKey($comment->account_id)->exists(), 404);
    }
}
