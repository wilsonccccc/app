<?php

namespace App\Jobs;

use App\Jobs\Middleware\IdentifyUser;
use App\Models\InboxComment;
use App\Services\Comments\CommentAncestryResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ResolveCommentAncestry implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var int[] */
    public array $backoff = [60, 300];

    public function __construct(public InboxComment $comment) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new IdentifyUser($this->comment->account?->space?->user_id)];
    }

    public function handle(CommentAncestryResolver $resolver): void
    {
        $comment = $this->comment->fresh();

        // Deleted meanwhile, already healed (reconciliation or a sibling job got
        // there first), or actually a legitimate conversation opener.
        if (
            $comment === null
            || $comment->thread_root_remote_id !== $comment->remote_comment_id
            || $comment->remote_parent_id === null
            || $comment->remote_parent_id === $comment->remote_post_id
        ) {
            return;
        }

        $resolver->resolve($comment);
    }
}
