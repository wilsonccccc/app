<?php

namespace App\Services\Posts;

use App\Enums\PostStatus;
use App\Enums\ScheduledCommentStatus;
use App\Models\Post;
use App\Models\ScheduledComment;
use App\Models\User;
use App\Services\Publishing\PublishManager;

/**
 * The comment a post can carry, added some minutes after it goes live.
 *
 * Callers check who may act first. What is refused here is what the post or
 * the comment itself rules out.
 */
class FollowUpComments
{
    public function __construct(private PublishManager $publish) {}

    /**
     * Attach a follow-up comment to an existing post. If the post has already
     * published, the comment is armed immediately against its remote id.
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    public function attach(Post $post, User $user, string $content, int $delayMinutes): ScheduledComment
    {
        if (! $this->publish->supportsReply($post->account->social)) {
            abort(422, "Scheduled comments aren't supported on {$post->account->social} yet.");
        }

        $exists = $post->scheduledComments()
            ->whereNotIn('status', [ScheduledCommentStatus::Cancelled, ScheduledCommentStatus::Error])
            ->exists();

        if ($exists) {
            abort(422, 'This post already has a scheduled comment.');
        }

        $comment = $post->scheduledComments()->create([
            'content' => $content,
            'delay_minutes' => $delayMinutes,
            'status' => ScheduledCommentStatus::Pending,
            'account_id' => $post->account_id,
            'user_id' => $user->id,
        ]);

        $platformId = $post->metadata['platform_id'] ?? null;

        if ($post->status === PostStatus::Published && $platformId !== null) {
            $comment->update([
                'status' => ScheduledCommentStatus::Scheduled,
                'reply_to_platform_id' => $platformId,
                'scheduled_at' => ($post->published_at ?? now())->copy()->addMinutes($comment->delay_minutes),
            ]);
        }

        return $comment;
    }

    /**
     * Change the text or the delay of a comment that has not gone out. Only
     * the keys `$changes` carries are written.
     *
     * @param  array{content?: string, delay_minutes?: int}  $changes
     */
    public function edit(ScheduledComment $comment, array $changes): ScheduledComment
    {
        $updates = [];

        if (array_key_exists('content', $changes)) {
            $updates['content'] = $changes['content'];
        }

        if (array_key_exists('delay_minutes', $changes)) {
            $updates['delay_minutes'] = $changes['delay_minutes'];

            if ($comment->status === ScheduledCommentStatus::Scheduled && $comment->post->published_at !== null) {
                $updates['scheduled_at'] = $comment->post->published_at->copy()->addMinutes($changes['delay_minutes']);
            }
        }

        if (! empty($updates)) {
            $comment->update($updates);
        }

        return $comment;
    }

    /**
     * Cancel a comment before it publishes.
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    public function cancel(ScheduledComment $comment): void
    {
        if (in_array($comment->status, [ScheduledCommentStatus::Published, ScheduledCommentStatus::Processing], true)) {
            abort(422, 'This comment can no longer be cancelled.');
        }

        $comment->update(['status' => ScheduledCommentStatus::Cancelled]);
    }
}
