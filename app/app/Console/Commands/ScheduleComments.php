<?php

namespace App\Console\Commands;

use App\Enums\PostStatus;
use App\Enums\ScheduledCommentStatus;
use App\Jobs\PublishComment;
use App\Models\ScheduledComment;
use Illuminate\Console\Command;

class ScheduleComments extends Command
{
    protected $signature = 'comments:schedule';

    protected $description = 'Dispatch publishing jobs for due scheduled follow-up comments';

    public function handle(): int
    {
        $this->reconcilePendingComments();

        $comments = ScheduledComment::query()
            ->where('status', ScheduledCommentStatus::Scheduled)
            ->whereNotNull('reply_to_platform_id')
            ->where('scheduled_at', '<=', now())
            ->get();

        foreach ($comments as $comment) {
            PublishComment::dispatch($comment);
        }

        $this->info("Dispatched {$comments->count()} comment(s).");

        return self::SUCCESS;
    }

    /**
     * Self-heal comments left Pending because arming never completed (e.g. the
     * publish job crashed after the post went live but before arming). Any
     * Pending comment whose parent is already published gets armed here so it
     * can never get stuck invisible to the scheduler.
     */
    private function reconcilePendingComments(): void
    {
        $pending = ScheduledComment::query()
            ->where('status', ScheduledCommentStatus::Pending)
            ->whereHas('post', fn ($query) => $query->where('status', PostStatus::Published))
            ->with('post')
            ->get();

        foreach ($pending as $comment) {
            if (($comment->post->metadata['platform_id'] ?? null) !== null && $comment->post->published_at !== null) {
                $comment->arm();
            }
        }
    }
}
