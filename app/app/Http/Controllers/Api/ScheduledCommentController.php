<?php

namespace App\Http\Controllers\Api;

use App\Enums\PostStatus;
use App\Enums\ScheduledCommentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Posts\StoreScheduledCommentRequest;
use App\Http\Requests\Posts\UpdateScheduledCommentRequest;
use App\Http\Resources\ScheduledCommentResource;
use App\Models\Post;
use App\Models\ScheduledComment;
use App\Models\Space;
use App\Services\Publishing\PublishManager;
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
    public function store(StoreScheduledCommentRequest $request, Space $space, Post $post, PublishManager $manager): ScheduledCommentResource|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertPostInSpace($space, $post);

        if (! $manager->supportsReplyFor($post->account)) {
            abort(422, "Scheduled comments aren't supported on {$post->account->social} yet.");
        }

        $exists = $post->scheduledComments()
            ->whereNotIn('status', [ScheduledCommentStatus::Cancelled, ScheduledCommentStatus::Error])
            ->exists();

        if ($exists) {
            abort(422, 'This post already has a scheduled comment.');
        }

        $validated = $request->validated();

        $comment = $post->scheduledComments()->create([
            'content' => $validated['content'],
            'delay_minutes' => $validated['delay_minutes'],
            'status' => ScheduledCommentStatus::Pending,
            'account_id' => $post->account_id,
            'user_id' => $request->user()->id,
        ]);

        $platformId = $post->metadata['platform_id'] ?? null;

        if ($post->status === PostStatus::Published && $platformId !== null) {
            $comment->update([
                'status' => ScheduledCommentStatus::Scheduled,
                'reply_to_platform_id' => $platformId,
                'scheduled_at' => ($post->published_at ?? now())->copy()->addMinutes($comment->delay_minutes),
            ]);
        }

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => new ScheduledCommentResource($comment));
    }

    /**
     * Edit a pending or armed follow-up comment.
     */
    public function update(UpdateScheduledCommentRequest $request, Space $space, ScheduledComment $scheduledComment): ScheduledCommentResource|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertCommentInSpace($space, $scheduledComment);

        $validated = $request->validated();
        $updates = [];

        if (array_key_exists('content', $validated)) {
            $updates['content'] = $validated['content'];
        }

        if (array_key_exists('delay_minutes', $validated)) {
            $updates['delay_minutes'] = $validated['delay_minutes'];

            if ($scheduledComment->status === ScheduledCommentStatus::Scheduled && $scheduledComment->post->published_at !== null) {
                $updates['scheduled_at'] = $scheduledComment->post->published_at->copy()->addMinutes($validated['delay_minutes']);
            }
        }

        if (! empty($updates)) {
            $scheduledComment->update($updates);
        }

        return $this->inertiaOr($request, fn () => redirect()->back(), fn () => new ScheduledCommentResource($scheduledComment));
    }

    /**
     * Cancel a follow-up comment before it publishes.
     */
    public function destroy(Request $request, Space $space, ScheduledComment $scheduledComment): Response|RedirectResponse
    {
        Gate::authorize('editPosts', $space);
        $this->assertCommentInSpace($space, $scheduledComment);

        abort_unless($scheduledComment->user_id === $request->user()->id, 403);

        if (in_array($scheduledComment->status, [ScheduledCommentStatus::Published, ScheduledCommentStatus::Processing], true)) {
            abort(422, 'This comment can no longer be cancelled.');
        }

        $scheduledComment->update(['status' => ScheduledCommentStatus::Cancelled]);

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
