<?php

namespace App\Jobs;

use App\Contracts\AccountAnalyticsDriver;
use App\Contracts\AnalyticsDriver;
use App\Enums\Analytics\MetricScope;
use App\Enums\PostStatus;
use App\Exceptions\OAuthRefreshException;
use App\Jobs\Middleware\IdentifyUser;
use App\Models\Account;
use App\Models\MetricSnapshot;
use App\Models\Post;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\Analytics\ReportCache;
use App\Services\OAuth\OAuthManager;
use App\Support\BulkJsonUpdate;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

class FetchPostAnalytics implements ShouldQueue
{
    use Queueable;

    private const LINKEDIN_MEMBER_POSTS_PER_JOB = 5;

    public int $tries = 3;

    /** @var int[] */
    public array $backoff = [60, 300, 900];

    /** @var list<int>|null */
    public ?array $postIds = null;

    /**
     * @param  list<int>|null  $postIds
     */
    public function __construct(public Account $account, ?array $postIds = null)
    {
        $this->postIds = $postIds;
        $this->onQueue('sync');
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new IdentifyUser($this->account->space?->user_id)];
    }

    /**
     * Accounts that have never published are not polled at all — refreshing
     * their tokens and calling platform APIs every cycle would burn quota and
     * could surface a dead refresh token as a surprise disconnect. Once an
     * account has published anything, account snapshots keep collecting even
     * after its posts age out of the 90-day fetch window.
     *
     * The disabled-social check is re-run here rather than only at dispatch, so
     * flipping config('analytics.disabled_socials') also drains jobs already
     * queued or awaiting a retry.
     */
    public function handle(AnalyticsManager $manager, OAuthManager $oauth): void
    {
        if (in_array($this->account->social, config('analytics.disabled_socials', []), true)) {
            return;
        }

        $hasPublishedPosts = Post::query()
            ->where('account_id', $this->account->id)
            ->where('status', PostStatus::Published)
            ->exists();

        if (! $hasPublishedPosts) {
            return;
        }

        try {
            $oauth->ensureFreshToken($this->account);
        } catch (OAuthRefreshException $e) {
            if (! $e->requiresReconnect) {
                report($e);
            }

            return;
        }

        $driver = $manager->driver($this->account->social);

        $date = $this->snapshotDate();

        if ($this->postIds === null) {
            $accountMetrics = $this->snapshotAccountMetrics($driver, $date);

            $this->recordCollection(array_keys($accountMetrics), MetricScope::Account);

            $this->bustReportCache();
        }

        $postsQuery = Post::query()
            ->where('account_id', $this->account->id)
            ->where('status', PostStatus::Published)
            ->whereNotNull('metadata->platform_id')
            ->whereNull('platform_unavailable_at')
            ->where('published_at', '>=', now()->subDays(90))
            ->orderByDesc('published_at');

        if ($this->postIds !== null) {
            $postsQuery->whereKey($this->postIds);
        }

        $posts = $postsQuery->get();

        if ($posts->isEmpty()) {
            return;
        }

        if ($this->dispatchLinkedInMemberChunks($posts)) {
            return;
        }

        $analytics = $driver->fetch($this->account, $posts);

        $posts = $posts->keyBy('id');
        $updates = [];
        $snapshots = [];

        foreach ($analytics as $postId => $metrics) {
            $post = $posts->get($postId);

            if (! $post) {
                continue;
            }

            $merged = array_merge($post->analytics ?? [], $metrics);
            $encoded = json_encode($merged, JSON_THROW_ON_ERROR);

            // Unchanged rows are skipped, as a dirty-checked save() would.
            if ($merged !== $post->analytics) {
                $updates[$post->id] = $encoded;
            }

            $snapshots[] = [
                'subject_type' => $post->getMorphClass(),
                'subject_id' => $post->id,
                'date' => $date->toDateString(),
                'metrics' => $encoded,
            ];
        }

        // One UPDATE for the whole batch: saving each post was a query per post.
        BulkJsonUpdate::run('posts', 'analytics', $updates, now());

        if ($snapshots !== []) {
            MetricSnapshot::query()->upsert(
                $snapshots,
                ['subject_type', 'subject_id', 'date'],
                ['metrics'],
            );
        }

        $this->recordCollection($this->collectedKeys($analytics), MetricScope::Post);

        $this->bustReportCache();
    }

    /**
     * LinkedIn's member endpoint accepts one metric for one post per request.
     * A busy profile can therefore turn the 90-day polling window into several
     * hundred serial requests and exceed the queue worker timeout before the
     * collection stamp is written. Keep every post in scope, but process small
     * chunks sequentially so each queue attempt has a bounded request count.
     *
     * Organization analytics stay in the parent job because their driver
     * already batches up to 20 posts into one request.
     *
     * @param  Collection<int, Post>  $posts
     */
    private function dispatchLinkedInMemberChunks(Collection $posts): bool
    {
        if ($this->postIds !== null
            || $this->account->social !== 'linkedin'
            || str_starts_with((string) $this->account->sid, 'urn:li:organization:')
            || $posts->count() <= self::LINKEDIN_MEMBER_POSTS_PER_JOB) {
            return false;
        }

        $jobs = $posts
            ->chunk(self::LINKEDIN_MEMBER_POSTS_PER_JOB)
            ->map(fn (Collection $chunk): self => new self(
                $this->account,
                $chunk->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
            ))
            ->values()
            ->all();

        Bus::chain($jobs)->onQueue('sync')->dispatch();

        return true;
    }

    /**
     * Record a successful collection: clear the health flag on every metric
     * that came back with a value, and stamp when collection last ran at this
     * scope.
     *
     * An empty key list is not a collection. Drivers swallow per-post failures
     * and answer with an empty array, so stamping unconditionally marked an
     * account whose every insights call failed as freshly collected — the page
     * then reads "synced 2 minutes ago" over a screen of measured-looking
     * zeros instead of saying nothing has come back yet.
     *
     * Called at both exits, mirroring bustReportCache, because an account whose
     * posts have all aged out of the 90-day window still snapshots its account
     * metrics and returns early — that is a successful collection, and skipping
     * it would freeze `last_collected_at` and leave a reconnected account
     * claiming permission_missing forever.
     *
     * Flags on metrics the driver just failed to collect survive: only the keys
     * passed here are cleared, and only at the scope they were collected at —
     * a Facebook Page fan count says nothing about post Like reactions.
     *
     * @param  list<string>  $keys
     */
    private function recordCollection(array $keys, MetricScope $scope): void
    {
        if ($keys === []) {
            return;
        }

        app(MetricHealthRecorder::class)->collected($this->account, $keys, $scope);

        $this->account->forceFill([$this->stampFor($scope) => now()])->save();
    }

    /**
     * The column this scope's collection is stamped in.
     *
     * The two calls above are two different collections, and one column could
     * not tell them apart: the account snapshot ran first and stamped, the post
     * fetch came back empty and correctly declined to, and the report read the
     * one stamp and served every post metric as a freshly measured zero. Each
     * scope now answers only for itself, which is what `CollectionStatus` asks
     * it. The post scope keeps the unscoped column name it shipped with,
     * because that is what nearly every declared metric is.
     */
    private function stampFor(MetricScope $scope): string
    {
        return $scope === MetricScope::Account
            ? 'analytics_account_fetched_at'
            : 'analytics_fetched_at';
    }

    /**
     * Every post metric key this run actually brought back, deduplicated across
     * posts — a key missing from one post but present on another was collected.
     *
     * @param  array<int, array<string, int|float|string>>  $analytics
     * @return list<string>
     */
    private function collectedKeys(array $analytics): array
    {
        $keys = [];

        foreach ($analytics as $metrics) {
            $keys = [...$keys, ...array_keys($metrics)];
        }

        return array_values(array_unique($keys));
    }

    /**
     * Invalidate every cached analytics report.
     *
     * Called once before the post fetch and once after it, because an account
     * whose posts have all aged out of the 90-day window still snapshots
     * follower counts and then returns early — leaving its audience series
     * frozen behind a six-hour cache for as long as it keeps publishing
     * nothing.
     */
    private function bustReportCache(): void
    {
        ReportCache::bust();
    }

    /**
     * The calendar day both snapshot writes are filed under, in the space's
     * timezone, resolved once per run.
     *
     * Every other day-bucketed figure on the analytics page is bucketed in the
     * organization timezone — the daily series buckets `published_at` that way —
     * while snapshots were stamped in the app timezone. On `Pacific/Auckland` the four-hourly run at 20:00 UTC is
     * 08:00 the next morning locally, so a follower count measured on a NZ
     * Tuesday was filed under the Monday the audience chart sat above; two
     * charts on one screen attributed the same instant to different days, and
     * the read side compares the range's local date strings against those
     * stamps, so a day's growth could be counted twice or dropped entirely.
     *
     * A local midnight is returned rather than a bare string because the
     * account row is matched on it by updateOrCreate, and only an instant binds
     * the way the column was written; the per-post rows go through a raw upsert
     * and take `toDateString()`, as they always did. `date` is a DATE column, so
     * both reduce to the same single day.
     *
     * The space relation is read here, once, and the per-post loop reuses the
     * returned value rather than asking again per row.
     *
     * Changing the basis leaves one transitional seam: the pre-change run of a
     * UTC day and the first post-change run can land on two different dates for
     * what is nearly the same instant, so an account can hold both a UTC-dated
     * and a space-dated row across the changeover. That is accepted rather than
     * backfilled. The unique key is (subject_type, subject_id, date), so each
     * day still holds at most one row and the audience series still plots each
     * date once; the only artefact is that the day either side of the switch was
     * measured over a window whose edge moved by the offset.
     */
    private function snapshotDate(): Carbon
    {
        $timezone = $this->account->space?->timezone ?? 'UTC';

        return now($timezone)->startOfDay();
    }

    /**
     * Account-level metrics are a per-driver capability; the job runs every
     * four hours but snapshots are keyed by date, so the last fetch of the
     * space's local day wins and one row per account per local day
     * accumulates. See snapshotDate() for why the organization timezone decides which
     * day that is.
     *
     * @return array<string, int>
     */
    private function snapshotAccountMetrics(AnalyticsDriver $driver, Carbon $date): array
    {
        if (! $driver instanceof AccountAnalyticsDriver) {
            return [];
        }

        $metrics = $driver->fetchAccountMetrics($this->account);

        if ($metrics === []) {
            return [];
        }

        $this->account->snapshots()->updateOrCreate(
            ['date' => $date],
            ['metrics' => $metrics],
        );

        return $metrics;
    }
}
