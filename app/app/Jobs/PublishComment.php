<?php

namespace App\Jobs;

use App\Enums\PostStatus;
use App\Enums\ScheduledCommentStatus;
use App\Enums\WebhookEvent;
use App\Exceptions\OAuthRefreshException;
use App\Jobs\Middleware\IdentifyUser;
use App\Mail\Alerts\CommentPublishFailed;
use App\Models\Account;
use App\Models\ScheduledComment;
use App\Services\OAuth\OAuthManager;
use App\Services\Publishing\PublishManager;
use App\Services\WebhookDispatcher;
use App\Support\ReplyTarget;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class PublishComment implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Mirrors PublishPost: media-bearing replies poll for platform processing,
     * so the job needs headroom beyond the default 60 second timeout.
     */
    public int $timeout = 600;

    /** @var int[] */
    public array $backoff = [30, 120, 300];

    public int $uniqueFor = 3600;

    public function __construct(public ScheduledComment $comment)
    {
        $this->onQueue('publishing');
    }

    public function uniqueId(): string
    {
        return (string) $this->comment->id;
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new IdentifyUser($this->comment->user_id)];
    }

    public function handle(PublishManager $manager): void
    {
        $comment = $this->comment;

        if (! in_array($comment->status, [ScheduledCommentStatus::Scheduled, ScheduledCommentStatus::Processing])) {
            return;
        }

        // Idempotency: a prior attempt may have published on the platform but
        // failed to persist the status (job crash between the call and the
        // write). Never double-post — settle the row as Published and stop.
        if (($comment->metadata['platform_id'] ?? null) !== null) {
            $comment->update([
                'status' => ScheduledCommentStatus::Published,
                'published_at' => $comment->published_at ?? now(),
            ]);

            return;
        }

        $post = $comment->post;

        if ($post->status !== PostStatus::Published || ($post->metadata['platform_id'] ?? null) === null) {
            $this->markError($comment, 'Parent post is not published.');

            return;
        }

        if ($comment->scheduled_at !== null && now()->greaterThan($comment->scheduled_at->copy()->addDay())) {
            $this->markError($comment, 'Scheduled comment expired before it could publish.');

            return;
        }

        $comment->update(['status' => ScheduledCommentStatus::Processing]);

        $this->ensureFreshToken($comment->account);

        $driver = $manager->driver($comment->account->social);
        $kind = $driver->replyKind();

        if ($kind === null || ! $manager->supportsReplyFor($comment->account)) {
            $this->markError($comment, "Replies are not supported on {$comment->account->social}.");

            return;
        }

        $result = $driver->publishReply($comment->account, [
            'content' => $comment->content,
            'media' => collect(),
            'topic_tag' => null,
        ], new ReplyTarget($comment->reply_to_platform_id, $kind));

        $comment->update([
            'status' => ScheduledCommentStatus::Published,
            'published_at' => now(),
            'metadata' => array_merge($comment->metadata ?? [], [
                'platform_id' => $result['id'],
                'permalink' => $result['permalink'],
                'reply_kind' => $kind->value,
            ]),
        ]);

        app(WebhookDispatcher::class)->dispatch(WebhookEvent::CommentPublished, $comment->account->space, [
            'comment_id' => $comment->id,
            'post_id' => $comment->post_id,
            'account_id' => $comment->account_id,
            'platform_id' => $result['id'],
            'permalink' => $result['permalink'],
            'published_at' => $comment->published_at->toIso8601String(),
        ]);
    }

    private function markError(ScheduledComment $comment, string $message): void
    {
        $comment->update([
            'status' => ScheduledCommentStatus::Error,
            'metadata' => array_merge($comment->metadata ?? [], [
                'error' => $message,
                'failed_at' => now()->toIso8601String(),
            ]),
        ]);
    }

    private function ensureFreshToken(Account $account): void
    {
        try {
            app(OAuthManager::class)->ensureFreshToken($account);
        } catch (OAuthRefreshException $e) {
            $this->fail($e);

            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        $comment = $this->comment;

        if ($comment->status !== ScheduledCommentStatus::Published) {
            $comment->update([
                'status' => ScheduledCommentStatus::Error,
                'metadata' => array_merge($comment->metadata ?? [], [
                    'error' => $exception->getMessage(),
                    'failed_at' => now()->toIso8601String(),
                ]),
            ]);
        }

        app(WebhookDispatcher::class)->dispatch(WebhookEvent::CommentFailed, $comment->account->space, [
            'comment_id' => $comment->id,
            'post_id' => $comment->post_id,
            'account_id' => $comment->account_id,
            'error' => $exception->getMessage(),
        ]);

        Mail::to($comment->user)->send(
            new CommentPublishFailed($comment, $exception->getMessage())
        );
    }
}
