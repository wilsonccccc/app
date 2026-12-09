<?php

namespace App\Services\Analytics\Reporting;

use App\Enums\Analytics\CollectionState;
use App\Enums\Analytics\MetricAccumulation;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\Metrics\MetricDefinition;
use App\Services\Analytics\Metrics\MetricSet;
use Carbon\Carbon;

/**
 * The daily series for one account.
 *
 * What this series is, precisely: for each day, the current totals of the posts
 * published that day, as last refreshed. It is a cohort view, not a trend — it
 * is labelled as such in the payload rather than presented as "views on
 * Tuesday", which is what the previous chart implied. A true day-over-day
 * activity series is possible by differencing post snapshots and is a later
 * addition on the same shape, which is why the catalogue records each metric's
 * accumulation.
 *
 * Which way a day's bar can MOVE, though, is not the same on every platform,
 * and this class used to assert one answer for all of them: a constant note
 * saying a day "keeps growing as its posts keep earning views". That is true
 * only where the stored metrics are lifetime counters. Pinterest declares its
 * post metrics Windowed over 90 days, so a pin's impressions and saves are a
 * rolling counter that FALLS as the pin ages out of the window — the exact
 * opposite of what the payload asserted, printed verbatim under the Performance
 * heading and handed to MCP agents as fact. The accumulation claim is therefore
 * derived from what the account's own chartable metrics declare; only the
 * cohort framing, which holds everywhere, stayed constant.
 */
class SeriesBuilder
{
    public const BASIS = 'published_cohort';

    /** Every value is a lifetime counter: a day can only grow. */
    public const VALUES_LIFETIME = 'lifetime_to_date';

    /** Every value is a platform-supplied rolling window: a day can fall. */
    public const VALUES_ROLLING = 'rolling_window';

    /** The account's chartable metrics do not agree, so no single claim holds. */
    public const VALUES_MIXED = 'mixed';

    public const NOTE_LIFETIME = 'Each day totals the all-time performance of the posts published that day, so a day keeps growing as its posts keep earning views.';

    public const NOTE_ROLLING = 'Each day totals how the posts published that day are performing over the platform\'s rolling %s, so a day can fall as its posts age out of that window.';

    public const NOTE_MIXED = 'Each day totals the current performance of the posts published that day. This platform does not report every metric the same way — some are lifetime counters that only grow, others are rolling windows that fall as posts age out — so read a day\'s rise or fall per metric.';

    public function __construct(private readonly CollectionStatus $collection) {}

    /**
     * What the series values ARE, in the account's own terms.
     *
     * Read off the chartable metrics because those are the only ones the series
     * plots: `values` is a payload contract, so `lifetime_to_date` still means
     * exactly what it always meant and existing consumers keep working — it is
     * simply no longer claimed for a platform that cannot honour it.
     *
     * A platform declaring nothing chartable per post draws no lines at all and
     * lands on the lifetime wording with the cumulative platforms: post metrics
     * are lifetime counters by default, so that note describes an empty chart's
     * framing rather than asserting a direction for a metric that is not there.
     *
     * @return array{values: string, note: string}
     */
    public function accumulation(MetricSet $set): array
    {
        $metrics = $set->chartableMetrics();

        $accumulations = array_values(array_unique(array_map(
            fn (MetricDefinition $metric): MetricAccumulation => $metric->accumulation,
            $metrics,
        ), SORT_REGULAR));

        if ($accumulations === [MetricAccumulation::Windowed]) {
            return [
                'values' => self::VALUES_ROLLING,
                'note' => sprintf(self::NOTE_ROLLING, $this->windowLabel($metrics)),
            ];
        }

        if ($accumulations === [] || $accumulations === [MetricAccumulation::Cumulative]) {
            return ['values' => self::VALUES_LIFETIME, 'note' => self::NOTE_LIFETIME];
        }

        return ['values' => self::VALUES_MIXED, 'note' => self::NOTE_MIXED];
    }

    /**
     * How long the rolling window is, named only where the account's own
     * windowed metrics agree on one length.
     *
     * A platform reporting a 90-day counter beside a 30-day one has no single
     * window to quote, and quoting either would be a specific false claim where
     * a generic true one is available.
     *
     * @param  list<MetricDefinition>  $metrics
     */
    private function windowLabel(array $metrics): string
    {
        $windows = array_values(array_unique(array_filter(
            array_map(fn (MetricDefinition $metric): ?int => $metric->windowDays, $metrics),
            fn (?int $days): bool => $days !== null,
        )));

        return count($windows) === 1 ? sprintf('%d-day window', $windows[0]) : 'reporting window';
    }

    /**
     * Days are bucketed in the organization timezone, matching the range the picker
     * sends and the timestamps the CSV stamps — the series once bucketed on
     * UTC dates instead, so the same post could land on different days in two
     * places on one page.
     *
     * A day with no posts carries a null value rather than a zero: zero-filling
     * made "published nothing" and "published something that got nothing" the
     * same shape, which flattened every average computed downstream.
     *
     * A metric that cannot be trusted carries a null on every day for the same
     * reason its KPI card does. Summing it would coalesce each missing key to
     * zero and draw a confident flat line under a card already saying the
     * metric could not be collected — the two readings sit on one screen.
     *
     * The cursor walks calendar days, not 24-hour steps, and re-anchors on
     * each day's own start. In a zone whose clocks jump AT midnight —
     * America/Santiago, America/Havana, Africa/Cairo and Asia/Beirut all do,
     * six times a year between them, and any of them can be a organization timezone —
     * the non-existent local midnight resolves an hour forward, and a bare
     * addDay() then carried that hour along for the rest of the walk until the
     * final day fell outside the range. The series silently lost its last day,
     * so the bars stopped summing to the KPI total above them and the plotted
     * points stopped matching the coverage day count beside them.
     *
     * @return array{basis: string, values: string, note: string, interval: string, timezone: string, metrics: list<string>, points: list<array{date: string, posts: int, values: array<string, int|null>|null}>}
     */
    public function build(Account $account, MetricSet $set, Carbon $from, Carbon $to, string $timezone, CollectionState $state): array
    {
        $keys = array_map(
            fn ($metric): string => $metric->key,
            $set->chartableMetrics(),
        );

        $trusted = array_values(array_filter(
            $keys,
            fn (string $key): bool => $this->collection->forMetric($account, $key, $state)['status']->servesValue(),
        ));

        $blank = [];

        foreach ($keys as $key) {
            $blank[$key] = in_array($key, $trusted, true) ? 0 : null;
        }

        $posts = Post::query()
            ->where('account_id', $account->id)
            ->analyticsEligible()
            ->publishedBetween($from, $to)
            ->get(['id', 'published_at', 'analytics']);

        $buckets = [];

        foreach ($posts as $post) {
            $date = $post->published_at->copy()->setTimezone($timezone)->toDateString();

            $buckets[$date] ??= ['posts' => 0, 'values' => $blank];
            $buckets[$date]['posts']++;

            foreach ($trusted as $key) {
                $buckets[$date]['values'][$key] += $set->value($key, $post->analytics);
            }
        }

        $points = [];
        $cursor = $from->copy()->setTimezone($timezone)->startOfDay();
        $last = $to->copy()->setTimezone($timezone)->toDateString();

        while ($cursor->toDateString() <= $last) {
            $date = $cursor->toDateString();
            $bucket = $buckets[$date] ?? null;

            $points[] = [
                'date' => $date,
                'posts' => $bucket['posts'] ?? 0,
                'values' => $bucket['values'] ?? null,
            ];

            $cursor->addDay()->startOfDay();
        }

        return [
            'basis' => self::BASIS,
            ...$this->accumulation($set),
            'interval' => 'day',
            'timezone' => $timezone,
            'metrics' => $keys,
            'points' => $points,
        ];
    }
}
