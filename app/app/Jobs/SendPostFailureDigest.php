<?php

namespace App\Jobs;

use App\Enums\PostStatus;
use App\Mail\Alerts\PostFailureDigest;
use App\Models\PendingPostFailure;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Mail;

class SendPostFailureDigest implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    // Recover at the next digest interval if queue dispatch loses its lock owner.
    public int $uniqueFor = 900;

    public function __construct(public int $userId) {}

    public function middleware(): array
    {
        // A queued job can outlive the dispatch lock during a backlog.
        // Skip concurrent copies; pending rows remain for the next digest.
        return [(new WithoutOverlapping((string) $this->userId))->dontRelease()->expireAfter(180)];
    }

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $user = User::find($this->userId);

        if ($user === null) {
            return;
        }

        $pending = PendingPostFailure::query()->where('user_id', $user->id)
            ->with('post.account.space')->get();
        $spaceIds = $user->accessibleSpaces()->pluck('spaces.id');
        $posts = $pending->pluck('post')->filter(fn ($post) => $post !== null
            && $post->user_id === $user->id
            && $post->status === PostStatus::Error
            && $post->account?->space !== null
            && $spaceIds->contains($post->account->space_id));

        if ($posts->isNotEmpty()) {
            Mail::to($user)->send(new PostFailureDigest($posts));
        }

        // Only acknowledge the versions read above, and only after delivery.
        // Mail failures leave the rows for the next scheduled run.
        foreach ($pending->pluck('version')->chunk(500) as $versions) {
            PendingPostFailure::query()->where('user_id', $user->id)
                ->whereIn('version', $versions)->delete();
        }
    }
}
