<?php

namespace App\Jobs;

use App\Contracts\PublishDriver;
use App\Enums\MediaType;
use App\Enums\PostStatus;
use App\Enums\ScheduledCommentStatus;
use App\Enums\WebhookEvent;
use App\Exceptions\AccountPausedException;
use App\Exceptions\OAuthRefreshException;
use App\Exceptions\PostUnpublishableException;
use App\Exceptions\TikTokRateLimitedException;
use App\Jobs\Middleware\IdentifyUser;
use App\Models\Account;
use App\Models\PendingPostFailure;
use App\Models\Post;
use App\Services\Concerns\DetectsMetaTokenRevocation;
use App\Services\FreeTrial;
use App\Services\Media\MediaLimits;
use App\Services\Media\MediaMeasurer;
use App\Services\Media\PublishMediaPreparer;
use App\Services\OAuth\OAuthManager;
use App\Services\PostQuota;
use App\Services\Publishing\PublishManager;
use App\Services\Publishing\PublishRefusal;
use App\Services\WebhookDispatcher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PublishPost implements ShouldBeUnique, ShouldQueue
{
    use DetectsMetaTokenRevocation;
    use Queueable;

    public int $tries = 3;

    public int $maxExceptions = 3;

    /**
     * Platform video processing is polled for up to 5 minutes per container,
     * so the job needs headroom beyond the default 60 second timeout.
     */
    public int $timeout = 600;

    /** @var int[] */
    public array $backoff = [30, 120, 300];

    public int $uniqueFor = 3600;

    public function __construct(public Post $post)
    {
        $this->onQueue('publishing');
    }

    public function uniqueId(): string
    {
        return (string) $this->post->id;
    }

    /**
     * Laravel stores this deadline in the queue payload at dispatch. Releases
     * for throttling or lock contention must not consume the three exceptions
     * allowed for real failures, nor extend the deadline on each attempt.
     */
    public function retryUntil(): ?\DateTimeInterface
    {
        return $this->post->account?->social === 'tiktok' ? now()->addMinutes(30) : null;
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        $middleware = [new IdentifyUser($this->post->user_id)];

        if ($this->post->account?->social === 'tiktok') {
            $middleware[] = $this->tikTokPostLock();
        }

        return $middleware;
    }

    public function handle(PublishManager $manager): void
    {
        if ($this->post->account?->social === 'tiktok') {
            $this->post->refresh();
        }

        $post = $this->post;
        $resumingChildren = $post->account?->social === 'tiktok'
            && $post->status === PostStatus::Published
            && $this->hasPendingChildren($post);

        if (! $resumingChildren && ! in_array($post->status, [PostStatus::Scheduled, PostStatus::Processing])) {
            return;
        }

        $space = $post->account?->space()->first();

        if ($space === null) {
            $post->update([
                'status' => PostStatus::Error,
                'metadata' => array_merge($post->metadata ?? [], [
                    'error' => 'The space was deleted before this post could be published.',
                    'failed_at' => now()->toIso8601String(),
                ]),
            ]);

            return;
        }

        $post->account->setRelation('space', $space);

        if ($this->failOnParkedAccount($post)) {
            return;
        }

        if (! $resumingChildren && $this->failOnUnpublishableMedia($post)) {
            return;
        }

        if (! $resumingChildren) {
            $post->update(['status' => PostStatus::Processing]);
        }

        $this->ensureFreshToken($post->account);

        $driver = $manager->driver($post->account->social);

        /**
         * A platform that refuses on grounds of identity or permission will
         * refuse the retries too, so those stop here instead of costing two
         * more API calls and two more Sentry events for the same failure.
         *
         * A driver's own refusal is final for the same reason and costs even
         * less to reach — it is a verdict on the post in hand, and the next
         * attempt is handed the very same post. Failing rather than throwing is
         * also the only thing that records it: a refusal thrown from a thread
         * child, whose parent published moments earlier, would be retried into
         * a job that returns at the status guard above and ends green, leaving
         * the child in Processing with no error on it and no mail about it.
         */
        try {
            $this->publishWithChildren($post, $driver);
        } catch (TikTokRateLimitedException $e) {
            $deadline = $this->job?->retryUntil();
            $this->release($deadline === null
                ? $e->retryAfter
                : min($e->retryAfter, max(1, $deadline - now()->getTimestamp() + 1)));
        } catch (PostUnpublishableException $e) {
            $this->fail($e);
        } catch (RequestException $e) {
            $refusal = app(PublishRefusal::class)->from($e, $post->account);

            if ($refusal === null) {
                throw $e;
            }

            $this->fail($refusal);

            // Flag it for reconnection, as comment sync does on the same signal.
            // After fail(): the flag mails the owner, and a mail error must not
            // undo the recorded refusal.
            if ($this->isTokenRevoked($e) && $post->account->disconnected_at === null) {
                $post->account->update(['disconnected_at' => now()]);
            }
        }
    }

    private function publishWithChildren(Post $post, PublishDriver $driver): void
    {
        $previousId = $post->metadata['platform_id'] ?? null;

        if ($post->status !== PostStatus::Published) {
            $space = $post->account->space;

            $result = $driver->publish($post->account, [
                'content' => $post->content,
                'media' => $this->mediaFor($post),
                'topic_tag' => $post->metadata['topic_tag'] ?? null,
                'metadata' => $post->metadata ?? [],
                'checkpoint' => fn (array $metadata) => $this->checkpoint($post, $metadata),
            ]);

            DB::transaction(function () use ($post, $space, $result) {
                app(PostQuota::class)->recordPublished($post, $space);

                $post->update([
                    'status' => PostStatus::Published,
                    'published_at' => now(),
                    'metadata' => $this->publishedMetadata($post, $result),
                ]);
            });

            app(WebhookDispatcher::class)->dispatch(WebhookEvent::PostPublished, $post->account->space, [
                'post_id' => $post->id,
                'cluster_id' => $post->cluster_id,
                'account_id' => $post->account_id,
                'platform_id' => $result['id'],
                'permalink' => $result['permalink'],
                'published_at' => $post->published_at->toIso8601String(),
            ]);

            $this->armScheduledComments($post);

            $previousId = $result['id'];
        }

        foreach ($post->children as $child) {
            if ($child->status === PostStatus::Published) {
                $previousId = $child->metadata['platform_id'] ?? $previousId;

                continue;
            }

            if ($this->failOnUnpublishableMedia($child)) {
                return;
            }

            $child->update(['status' => PostStatus::Processing]);

            $childResult = $driver->publish($child->account, [
                'content' => $child->content,
                'media' => $this->mediaFor($child),
                'metadata' => $child->metadata ?? [],
                'checkpoint' => fn (array $metadata) => $this->checkpoint($child, $metadata),
            ], $previousId);

            $child->update([
                'status' => PostStatus::Published,
                'published_at' => now(),
                'metadata' => $this->publishedMetadata($child, $childResult),
            ]);

            $previousId = $childResult['id'] ?? $previousId;
        }
    }

    /** @param  array<string, mixed>  $metadata */
    private function checkpoint(Post $post, array $metadata): void
    {
        $post->update([
            'metadata' => array_merge($post->metadata ?? [], $metadata),
        ]);
    }

    /**
     * The post's media, fitted to the network it is going to.
     *
     * An image too heavy for this platform publishes as a resized copy; the
     * library keeps the original untouched, so the same photo can go out at
     * full size to a network with room for it.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Media>
     */
    private function mediaFor(Post $post): Collection
    {
        return app(PublishMediaPreparer::class)->prepare($post->media, $post->account->social);
    }

    /**
     * Stop a post bound for an account that is switched off, and say which kind
     * of switched off it is.
     *
     * The first thing in the publish path to read account state at all.
     * AccountQuota gates connecting an account and nothing after it, so until
     * this guard a plan that lapsed went on publishing through every account it
     * had stopped paying for — the enforcement wrote `is_active = false` and the
     * queue never looked.
     *
     * `is_active` is the whole condition, whether enforcement parked the account
     * or its owner paused it. The composer hides both, so a post that reached
     * the queue against one was scheduled before the switch was thrown, and
     * "paused" that still publishes would mean nothing either way.
     * `quota_parked_at` only chooses the wording, and the two cases want
     * opposite things said: one is a plan limit nobody asked for, which
     * upgrading or freeing a slot lifts; the other is a switch the owner threw
     * and can throw back. Neither is a dead connection, so neither suggests
     * reconnecting — the one repair that would change nothing here.
     *
     * It fails rather than skipping quietly. Retrying cannot help, so this ends
     * the job like the media guard below; but a post that simply never went out
     * and never said so is the failure people leave a scheduler over, and the
     * error recorded here is what turns "my posts stopped" into "my plan
     * lapsed".
     */
    private function failOnParkedAccount(Post $post): bool
    {
        $account = $post->account;

        if ($account === null || $account->is_active) {
            return false;
        }

        $handle = "@{$account->handler}";

        /**
         * A free trial that ran out parks everything at once, and "fewer
         * accounts than you have connected" would send them hunting for an
         * account to pause when the only fix is a plan.
         */
        $owner = $account->space?->user;
        $trialEnded = $account->quota_parked_at !== null
            && $owner !== null
            && app(FreeTrial::class)->endedWithoutConverting($owner);

        $this->fail(new AccountPausedException(match (true) {
            $trialEnded => "{$handle} is paused because your free trial has ended, so this post could not go out. Nothing is wrong with the connection — choose a plan to switch your accounts back on, then schedule the post again.",
            $account->quota_parked_at !== null => "{$handle} is paused because your plan covers fewer accounts than you have connected, so this post could not go out. Nothing is wrong with the connection — upgrade your plan, or pause another account to make room for this one, then schedule the post again.",
            default => "{$handle} is paused, so this post could not go out. Switch the account back on in Accounts, then schedule the post again.",
        }));

        return true;
    }

    /**
     * Stop a post whose media the platforms will not take, and say why.
     *
     * The composer flags this while it is being written and saving refuses it
     * outright, so this is the backstop for whatever reached the queue anyway
     * — a limit tightened after scheduling, or a post created before the check
     * existed. It fails the job rather than throwing, because retrying will
     * not make the file any smaller.
     *
     * Which is exactly why an image is measured before it is judged: images
     * filed before ingest measured them carry a zero, the limits read that as a
     * file that could not be opened, and failing is final — a legacy photo that
     * would publish fine would never get another chance. Only images: a video we
     * cannot parse is let through anyway, so re-probing one would buy nothing.
     *
     * Shape is asked here and nowhere earlier. Saving cannot ask it — one set
     * of attachments is fanned out to every selected account, so refusing an
     * Instagram-shaped rule at save would refuse the LinkedIn post with it —
     * but by now the post belongs to one account, and Instagram would only
     * answer the container with a 400 the retries would earn twice more.
     */
    private function failOnUnpublishableMedia(Post $post): bool
    {
        $limits = app(MediaLimits::class);
        $measurer = app(MediaMeasurer::class);

        foreach ($post->media as $media) {
            if ($media->type === MediaType::Image && ($media->width ?? 0) <= 0) {
                $measurer->measure($media);
            }

            $violation = $limits->violation($media, $post->account?->social)
                ?? $limits->shapeViolation($media, $post->account?->social);

            if ($violation !== null) {
                $this->fail(new RuntimeException($violation));

                return true;
            }
        }

        return false;
    }

    /**
     * Fold a driver's result into the post's metadata.
     *
     * `platform_id` is written only when the driver named one: a platform can
     * accept a post and still have no id to give (TikTok withholds the video id
     * until moderation approves a public post, and withholds it for good on a
     * private one). Writing something unaddressable under that key is worse
     * than leaving it absent, because every consumer — analytics, comments, the
     * inbox — reads it as an id the platform will answer to.
     *
     * @param  array{id: ?string, permalink: ?string, metadata?: array<string, mixed>}  $result
     * @return array<string, mixed>
     */
    private function publishedMetadata(Post $post, array $result): array
    {
        $metadata = array_merge($post->metadata ?? [], $result['metadata'] ?? [], [
            'permalink' => $result['permalink'],
        ]);

        if ($result['id'] !== null) {
            $metadata['platform_id'] = $result['id'];
        }

        return $metadata;
    }

    /**
     * Arm any pending follow-up comments now that the parent post is live and
     * its remote id is known. The in-memory $post (already Published with its
     * platform_id) is reused so arming never depends on a re-read.
     */
    private function armScheduledComments(Post $post): void
    {
        foreach ($post->scheduledComments()->where('status', ScheduledCommentStatus::Pending)->get() as $comment) {
            $comment->setRelation('post', $post);
            $comment->arm();
        }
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
        /** A terminal timeout runs inside the worker that still owns the publishing lock. */
        if ($exception instanceof TimeoutExceededException
            || ! ($exception instanceof MaxAttemptsExceededException)
            || $this->post->account?->social !== 'tiktok') {
            $this->recordFailure($exception);

            return;
        }

        /** Expired jobs fail before middleware runs; they must honor the active publisher's lock too. */
        $lock = Cache::lock($this->tikTokPostLock()->getLockKey($this), $this->timeout + 30);

        if (! $lock->get()) {
            return;
        }

        try {
            $this->recordFailure($exception);
        } finally {
            $lock->release();
        }
    }

    private function recordFailure(\Throwable $exception): void
    {
        if ($this->post->account?->social === 'tiktok') {
            $this->post->refresh();

            if ($this->post->status === PostStatus::Published && ! $this->hasPendingChildren($this->post)) {
                return;
            }
        }

        if ($exception instanceof MaxAttemptsExceededException && $this->post->account?->social === 'tiktok') {
            $exception = new RuntimeException(
                $exception instanceof TimeoutExceededException
                    ? 'TikTok publishing timed out before completion could be confirmed. Please retry the post later.'
                    : 'TikTok publishing could not finish within the 30-minute retry window. Please retry the post later.',
                previous: $exception,
            );
        }

        $posts = collect([$this->post, ...$this->post->children]);

        $posts->each(function (Post $post) use ($exception) {
            if ($post->status === PostStatus::Published) {
                return;
            }

            $post->update([
                'status' => PostStatus::Error,
                'metadata' => array_merge($post->metadata ?? [], [
                    'error' => $exception->getMessage(),
                    'failed_at' => now()->toIso8601String(),
                ]),
            ]);
        });

        if ($this->post->status !== PostStatus::Published) {
            $this->post->scheduledComments()
                ->where('status', ScheduledCommentStatus::Pending)
                ->update(['status' => ScheduledCommentStatus::Skipped]);
        }

        app(WebhookDispatcher::class)->dispatch(WebhookEvent::PostFailed, $this->post->account->space, [
            'post_id' => $this->post->id,
            'cluster_id' => $this->post->cluster_id,
            'account_id' => $this->post->account_id,
            'error' => $exception->getMessage(),
        ]);

        /**
         * Every other failure enters the digest. This one does not: a lapse parks
         * every account over the cap in one webhook, so a loaded queue fails in
         * bulk seconds later, after the account pause was already communicated.
         * The error is on each post either way, and the lapse has already been
         * communicated on its own.
         */
        if ($exception instanceof AccountPausedException) {
            return;
        }

        $posts->each(function (Post $post) {
            if ($post->status === PostStatus::Error) {
                PendingPostFailure::record($post);
            }
        });
    }

    private function hasPendingChildren(Post $post): bool
    {
        return $post->children->contains(fn (Post $child) => in_array($child->status, [PostStatus::Scheduled, PostStatus::Processing]));
    }

    private function tikTokPostLock(): WithoutOverlapping
    {
        return (new WithoutOverlapping('tiktok-post:'.$this->post->id))
            ->releaseAfter(5)
            ->expireAfter($this->timeout + 30);
    }
}
