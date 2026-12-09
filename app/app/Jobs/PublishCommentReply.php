<?php

namespace App\Jobs;

use App\Enums\CommentReplyStatus;
use App\Enums\InboxCommentStatus;
use App\Enums\ReplyTargetType;
use App\Exceptions\OAuthRefreshException;
use App\Jobs\Middleware\IdentifyUser;
use App\Mail\Alerts\CommentReplyPublishFailed;
use App\Models\Account;
use App\Models\CommentReply;
use App\Services\Comments\InboxCommentWriter;
use App\Services\OAuth\OAuthManager;
use App\Services\Publishing\PublishManager;
use App\Support\ReplyTarget;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class PublishCommentReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    /** @var int[] */
    public array $backoff = [30, 120, 300];

    /**
     * @param  bool  $notifyOnFailure  Whether to email the drafter if this ends
     *                                 in failure. Suppressed on manual retries,
     *                                 where the user is already watching.
     */
    public function __construct(public CommentReply $reply, public bool $notifyOnFailure = true)
    {
        $this->onQueue('publishing');
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new IdentifyUser($this->reply->user_id)];
    }

    public function handle(PublishManager $manager): void
    {
        $reply = $this->reply;

        if (! in_array($reply->status, [CommentReplyStatus::Draft, CommentReplyStatus::Processing], true)) {
            return;
        }

        // Idempotency: a prior attempt may have published but failed to persist.
        if (($reply->metadata['platform_id'] ?? null) !== null) {
            $reply->update([
                'status' => CommentReplyStatus::Published,
                'published_at' => $reply->published_at ?? now(),
            ]);

            // A prior attempt may have died before flipping the comment, leaving
            // it Open — settle it so the user isn't prompted to reply again.
            $this->echoAsOwnedComment($reply);
            $this->settleConversation($reply);

            return;
        }

        $inbox = $reply->inboxComment;

        if ($inbox === null) {
            $this->markError($reply, 'The comment this reply targets no longer exists.');

            return;
        }

        if ($inbox->removed_at !== null) {
            $this->markError($reply, 'The comment was removed before the reply could publish.');

            return;
        }

        $reply->update(['status' => CommentReplyStatus::Processing]);

        $this->ensureFreshToken($reply->account);

        $driver = $manager->driver($reply->account->social);
        $kind = $driver->replyKind();

        if ($kind === null) {
            $this->markError($reply, "Replies are not supported on {$reply->account->social}.");

            return;
        }

        $result = $driver->publishReply($reply->account, [
            'content' => $reply->content,
            'media' => collect(),
            'topic_tag' => null,
        ], new ReplyTarget($reply->reply_to_remote_id, $kind, targetType: ReplyTargetType::Comment));

        $reply->update([
            'status' => CommentReplyStatus::Published,
            'published_at' => now(),
            'metadata' => array_merge($reply->metadata ?? [], [
                'platform_id' => $result['id'],
                'permalink' => $result['permalink'],
            ]),
        ]);

        $this->echoAsOwnedComment($reply);
        $this->settleConversation($reply);
    }

    /**
     * Mirror the just-published reply into the inbox as an owned comment.
     * Threads sends no webhook for our own replies, so without this echo a
     * later answer to our reply cannot find its parent and fragments into a
     * new conversation; reconciliation backfills the authoritative row later.
     */
    private function echoAsOwnedComment(CommentReply $reply): void
    {
        $platformId = $reply->metadata['platform_id'] ?? null;
        $inbox = $reply->inboxComment;

        if ($platformId === null || $inbox === null) {
            return;
        }

        app(InboxCommentWriter::class)->store($reply->account, $inbox->post, [
            'remote_comment_id' => $platformId,
            'remote_parent_id' => $reply->reply_to_remote_id,
            'remote_post_id' => $inbox->remote_post_id,
            'author_username' => $reply->account->handler,
            'content' => $reply->content,
            'permalink' => $reply->metadata['permalink'] ?? null,
            'is_owned_by_me' => true,
            'remote_created_at' => $reply->published_at ?? now(),
        ]);
    }

    /**
     * Mark the conversation as answered now that our reply is live. Settling the
     * lead comment (the row the inbox lists) keeps the single entry in sync; a
     * manually archived conversation is left alone.
     */
    private function settleConversation(CommentReply $reply): void
    {
        $lead = $reply->inboxComment?->conversationLead();

        if ($lead === null || $lead->status === InboxCommentStatus::Archived) {
            return;
        }

        $lead->update([
            'status' => InboxCommentStatus::Replied,
            'latest_activity_at' => now(),
        ]);
    }

    private function markError(CommentReply $reply, string $message): void
    {
        $reply->update([
            'status' => CommentReplyStatus::Error,
            'metadata' => array_merge($reply->metadata ?? [], [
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
        $reply = $this->reply;

        if ($reply->status !== CommentReplyStatus::Published) {
            $reply->update([
                'status' => CommentReplyStatus::Error,
                'metadata' => array_merge($reply->metadata ?? [], [
                    'error' => $exception->getMessage(),
                    'failed_at' => now()->toIso8601String(),
                ]),
            ]);
        }

        if ($this->notifyOnFailure) {
            Mail::to($reply->user)->send(
                new CommentReplyPublishFailed($reply, $exception->getMessage())
            );
        }
    }
}
