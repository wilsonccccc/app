<?php

namespace App\Services\Analytics\Reporting;

use App\Enums\Analytics\CollectionState;
use App\Enums\Analytics\MetricScope;
use App\Enums\Analytics\MetricStatus;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\AnalyticsInsights;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Metrics\MetricSet;
use App\Services\Analytics\ReportCache;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Everything the analytics surfaces know about one account over one range.
 *
 * One service, three consumers: the Inertia page, the REST endpoint and the
 * MCP tools all read this, so they cannot disagree about a number even
 * transiently. It is deliberately per-account — the URL nests the account, and
 * every figure is built from one account alone (summaries() takes a set only to
 * batch its cache reads), which is what makes pooling metrics across platforms
 * structurally impossible rather than merely discouraged.
 */
class AccountReport
{
    /**
     * Bumped in the payload when the shape changes; the URL is never versioned.
     *
     * Every analytics cache key is built on it — here and in PostList — so
     * bumping it is also what retires the warm entries written in the old shape.
     * Skip the bump on a shape change and a deploy keeps serving the old payload
     * for up to TTL_HOURS.
     */
    public const CONTRACT = 'analytics.v2';

    /** A cohort's current period is still maturing for about this long after publishing. */
    private const IMMATURITY_DAYS = 7;

    public function __construct(
        private readonly AnalyticsManager $manager,
        private readonly AnalyticsInsights $insights,
        private readonly CollectionStatus $collection,
        private readonly SeriesBuilder $series,
        private readonly KpiBuilder $kpis,
    ) {}

    /**
     * Cached on the generation token the fetch job already bumps, so a sync
     * invalidates the page, the API and MCP together.
     *
     * @return array<string, mixed>
     */
    public function cached(Account $account, Carbon $from, Carbon $to, string $timezone): array
    {
        return Cache::remember(
            $this->reportKey($account, $from, $to, $timezone),
            now()->addHours(ReportCache::TTL_HOURS),
            fn (): array => $this->for($account, $from, $to, $timezone),
        );
    }

    /**
     * The timezone belongs in the key: the payload buckets days in it and
     * stamps it into `range` and `series`. Leaving it out served a
     * UTC-bucketed chart after a timezone change, built from whichever zone
     * happened to warm the entry first.
     *
     * The contract belongs in it for a different reason: the generation token
     * only rotates on a fetch or a health write, and the cache store is the
     * database, so entries outlive a deploy. A release that changes the payload
     * shape would go on serving the old shape for up to TTL_HOURS — long enough
     * for a client typed against the new one to read a field that is simply
     * absent, and for claims the release corrected to keep being published.
     * Keying on CONTRACT makes that impossible as long as the constant is
     * bumped with the shape, which is what it is for.
     */
    private function reportKey(Account $account, Carbon $from, Carbon $to, string $timezone, ?string $generation = null): string
    {
        return sprintf(
            'analytics:report:%s:%s:%d:%s_%s:%s',
            self::CONTRACT,
            $generation ?? ReportCache::generation(),
            $account->id,
            $from->toDateString(),
            $to->toDateString(),
            $timezone,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function for(Account $account, Carbon $from, Carbon $to, string $timezone): array
    {
        $from = $from->copy();
        $to = $to->copy();

        $set = $this->manager->metricSet($account);
        $status = $this->collection->for($account, $set);
        $state = $status['state'];

        [$previousFrom, $previousTo] = $this->previousRange($from, $to);

        if ($set === null) {
            return $this->unsupported($account, $from, $to, $timezone, $status);
        }

        $posts = $this->posts($account, $from, $to);
        $previousPosts = $this->posts($account, $previousFrom, $previousTo);

        return [
            'contract' => self::CONTRACT,
            'account' => $this->account($account),
            'range' => $this->range($from, $to, $timezone),
            'basis' => $this->basis($set, $to),
            'collection' => [...$status, 'state' => $state->value],
            'coverage' => $this->coverage($account, $posts, $from, $to, $timezone),
            'metrics' => $this->metrics($account, $set, $state),
            'headline_metric' => $set->audienceMetric()?->key,
            'totals' => $this->kpis->totals($account, $set, $posts, $previousPosts, $state),
            'interactions' => $this->kpis->interactions($account, $set, $posts, $previousPosts, $state),
            'rates' => $this->kpis->rates($account, $set, $posts, $previousPosts, $state),
            'series' => $this->series->build($account, $set, $from, $to, $timezone, $state),
            'audience' => $this->audience($account, $set, $from, $to),
        ];
    }

    /**
     * A compact row per account for the index endpoint, so an agent can see
     * every account's health in one call before drilling into one of them.
     *
     * It builds only what it returns. Going through for() meant the discovery
     * call — the one the MCP tool description tells agents to make first — ran
     * the daily series and the audience snapshots for every account in the
     * space and then threw all but seven keys away, which on a cold cache is a
     * synchronous request doing a dozen accounts' worth of work nobody reads.
     *
     * It takes the whole set only to batch the cache: two reads (the generation
     * token, then every account's report and summary keys together) rather
     * than four lookups per account. Each row is still built from its own
     * account alone, so nothing is pooled across platforms.
     *
     * @param  iterable<Account>  $accounts
     * @return list<array<string, mixed>>
     */
    public function summaries(iterable $accounts, Carbon $from, Carbon $to, string $timezone): array
    {
        $generation = ReportCache::generation();
        $keys = [];

        foreach ($accounts as $account) {
            $keys[] = [
                'account' => $account,
                'report' => $this->reportKey($account, $from, $to, $timezone, $generation),
                'summary' => $this->summaryKey($account, $from, $to, $timezone, $generation),
            ];
        }

        if ($keys === []) {
            return [];
        }

        $cached = Cache::many([
            ...array_column($keys, 'report'),
            ...array_column($keys, 'summary'),
        ]);

        $built = [];
        $summaries = [];

        foreach ($keys as $entry) {
            $report = $cached[$entry['report']] ?? null;
            $summary = $cached[$entry['summary']] ?? null;

            if (is_array($report)) {
                $summaries[] = $this->slice($report);
            } elseif (is_array($summary)) {
                $summaries[] = $summary;
            } else {
                $summaries[] = $built[$entry['summary']] = $this->buildSummary($entry['account'], $from, $to, $timezone);
            }
        }

        if ($built !== []) {
            Cache::putMany($built, now()->addHours(ReportCache::TTL_HOURS));
        }

        return $summaries;
    }

    private function summaryKey(Account $account, Carbon $from, Carbon $to, string $timezone, string $generation): string
    {
        return sprintf(
            'analytics:summary:%s:%s:%d:%s_%s:%s',
            self::CONTRACT,
            $generation,
            $account->id,
            $from->toDateString(),
            $to->toDateString(),
            $timezone,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSummary(Account $account, Carbon $from, Carbon $to, string $timezone): array
    {
        $from = $from->copy();
        $to = $to->copy();

        $set = $this->manager->metricSet($account);
        $status = $this->collection->for($account, $set);
        $state = $status['state'];

        if ($set === null) {
            return $this->slice($this->unsupported($account, $from, $to, $timezone, $status));
        }

        [$previousFrom, $previousTo] = $this->previousRange($from, $to);

        $posts = $this->posts($account, $from, $to);
        $previousPosts = $this->posts($account, $previousFrom, $previousTo);

        return [
            'account' => $this->account($account),
            'collection' => [...$status, 'state' => $state->value],
            'headline_metric' => $set->audienceMetric()?->key,
            'totals' => $this->kpis->totals($account, $set, $posts, $previousPosts, $state),
            'interactions' => $this->kpis->interactions($account, $set, $posts, $previousPosts, $state),
            'rates' => $this->kpis->rates($account, $set, $posts, $previousPosts, $state),
            'coverage' => $this->coverage($account, $posts, $from, $to, $timezone),
        ];
    }

    /**
     * The summary's key set, taken out of a payload that already holds it, so
     * a warm full report is never recomputed just to answer the index.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function slice(array $report): array
    {
        return [
            'account' => $report['account'],
            'collection' => $report['collection'],
            'headline_metric' => $report['headline_metric'] ?? null,
            'totals' => $report['totals'] ?? [],
            'interactions' => $report['interactions'] ?? null,
            'rates' => $report['rates'] ?? [],
            'coverage' => $report['coverage'] ?? null,
        ];
    }

    /**
     * @param  array{state: CollectionState, reason: string|null, remedy: string|null, last_collected_at: string|null, cadence_hours: int, polling_window_days: int}  $status
     * @return array<string, mixed>
     */
    private function unsupported(Account $account, Carbon $from, Carbon $to, string $timezone, array $status): array
    {
        return [
            'contract' => self::CONTRACT,
            'account' => $this->account($account),
            'range' => $this->range($from, $to, $timezone),
            'basis' => null,
            'collection' => [...$status, 'state' => $status['state']->value],
            'coverage' => null,
            'metrics' => [],
            'headline_metric' => null,
            'totals' => [],
            'interactions' => null,
            'rates' => [],
            'series' => null,
            'audience' => ['supported' => false, 'metrics' => [], 'points' => []],
        ];
    }

    /**
     * @return Collection<int, Post>
     */
    private function posts(Account $account, Carbon $from, Carbon $to): Collection
    {
        return Post::query()
            ->where('account_id', $account->id)
            ->analyticsEligible()
            ->publishedBetween($from, $to)
            ->get(['id', 'published_at', 'analytics', 'metadata']);
    }

    /**
     * Public because PostList opens with the same envelope: two payloads
     * describing one account in one range must not describe it differently.
     *
     * @return array{id: int, social: string, display_name: string, handler: string|null, avatar: string|null, disconnected_at: string|null}
     */
    public function account(Account $account): array
    {
        return [
            'id' => $account->id,
            'social' => $account->social,
            'display_name' => $account->display_name,
            'handler' => $account->handler,
            'avatar' => $account->avatar,
            'disconnected_at' => $account->disconnected_at?->toIso8601String(),
        ];
    }

    /**
     * The reporting window, shared with PostList for the same reason account()
     * is. The comparison window travels with it even where nothing compares
     * against it, so one range type serves every analytics payload.
     *
     * @return array{from: string, to: string, timezone: string, days: int, previous_from: string, previous_to: string}
     */
    public function range(Carbon $from, Carbon $to, string $timezone): array
    {
        [$previousFrom, $previousTo] = $this->previousRange($from, $to);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'timezone' => $timezone,
            'days' => (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1,
            'previous_from' => $previousFrom->toDateString(),
            'previous_to' => $previousTo->toDateString(),
        ];
    }

    /**
     * @return array{Carbon, Carbon}
     */
    private function previousRange(Carbon $from, Carbon $to): array
    {
        $span = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay());
        $previousTo = $from->copy()->subDay()->endOfDay();

        return [$previousTo->copy()->startOfDay()->subDays($span), $previousTo];
    }

    /**
     * What every figure in this payload is a figure OF, in one block, so the
     * Performance heading on the page, the REST consumer and an MCP agent all
     * read the same sentence.
     *
     * `series` is the cohort framing and holds on every platform. The
     * accumulation claim beside it does not, so it is asked of the account's own
     * chartable metrics rather than stated as a constant: Pinterest's post
     * metrics are 90-day rolling counters, and the payload used to tell every
     * reader that a day "keeps growing" while a Pinterest day was quietly
     * shrinking as its pins aged out of the window.
     *
     * @return array{series: string, values: string, note: string, comparison_immature: bool}
     */
    private function basis(MetricSet $set, Carbon $to): array
    {
        return [
            'series' => SeriesBuilder::BASIS,
            ...$this->series->accumulation($set),
            'comparison_immature' => $this->comparisonIsImmature($to),
        ];
    }

    /**
     * A range ending in the last few days is compared against a cohort that
     * has had far longer to accumulate, which biases every delta downwards.
     * Saying so is the honest alternative to silently shipping the bias.
     */
    private function comparisonIsImmature(Carbon $to): bool
    {
        return $to->copy()->endOfDay()->gte(now()->subDays(self::IMMATURITY_DAYS));
    }

    /**
     * How much of the range the numbers actually rest on.
     *
     * Imported posts are counted separately: they were pulled in to give
     * analytics a history and are not the customer's own publishing, so any
     * "you published N posts" reading of the totals would be wrong.
     *
     * @param  Collection<int, Post>  $posts
     * @return array{posts_in_range: int, posts_imported: int, days_in_range: int, days_with_posts: int}
     */
    private function coverage(Account $account, Collection $posts, Carbon $from, Carbon $to, string $timezone): array
    {
        $days = $posts
            ->map(fn (Post $post): string => $post->published_at->copy()->setTimezone($timezone)->toDateString())
            ->unique();

        return [
            'posts_in_range' => $posts->count(),
            'posts_imported' => $posts->filter(fn (Post $post): bool => isset($post->metadata['imported_at']))->count(),
            'days_in_range' => (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1,
            'days_with_posts' => $days->count(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function metrics(Account $account, MetricSet $set, CollectionState $state): array
    {
        return array_map(function ($metric) use ($account, $state): array {
            $health = $this->collection->forMetric($account, $metric->key, $state, $metric->scope);

            return [
                'key' => $metric->key,
                'label' => $metric->label,
                'definition' => $metric->definition,
                'unit' => $metric->unit->value,
                'accumulation' => $metric->accumulation->value,
                'scope' => $metric->scope->value,
                'role' => $metric->role->value,
                'window_days' => $metric->windowDays,
                'headline' => $metric->headline,
                'chartable' => $metric->chartable,
                'status' => $health['status']->value,
                'reason' => $health['reason'],
                'remedy' => $health['remedy'],
            ];
        }, $set->metrics);
    }

    /**
     * @return array<string, mixed>
     */
    private function audience(Account $account, MetricSet $set, Carbon $from, Carbon $to): array
    {
        $series = $this->insights->audienceSeries($account, $set, $from, $to);

        $points = $series['points'];
        $latest = $points === [] ? null : $points[array_key_last($points)];
        $first = $points === [] ? null : $points[0];

        $change = [];

        foreach ($series['metrics'] as $key) {
            if ($latest === null || $first === null) {
                continue;
            }

            if (isset($latest['values'][$key], $first['values'][$key])) {
                $change[$key] = $latest['values'][$key] - $first['values'][$key];
            }
        }

        return [
            ...$series,
            'labels' => array_reduce(
                $series['metrics'],
                function (array $labels, string $key) use ($set): array {
                    $labels[$key] = $set->find($key, MetricScope::Account)?->label ?? $key;

                    return $labels;
                },
                [],
            ),
            'latest' => $latest,
            'change' => $change,
        ];
    }

    /**
     * A derived figure is only as trustworthy as its least trustworthy input.
     *
     * Public because the Interactions KPI and every row of the post list are
     * scored by the same total and must therefore be gated by the same health
     * — a page that blanks the card and then quotes the total underneath it is
     * worse than one that shows neither.
     *
     * @param  list<string>  $keys
     * @return array{status: MetricStatus, reason: string|null, remedy: string|null}
     */
    public function worstHealth(Account $account, array $keys, CollectionState $state): array
    {
        foreach ($keys as $key) {
            $health = $this->collection->forMetric($account, $key, $state);

            if ($health['status'] !== MetricStatus::Ok) {
                return $health;
            }
        }

        return ['status' => MetricStatus::Ok, 'reason' => null, 'remedy' => null];
    }
}
