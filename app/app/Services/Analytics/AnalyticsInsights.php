<?php

namespace App\Services\Analytics;

use App\Models\Account;
use App\Models\MetricSnapshot;
use App\Services\Analytics\Metrics\MetricSet;
use Carbon\Carbon;

/**
 * Insights for a single account.
 *
 * Every method here used to take a set of account ids and pool the answer
 * across platforms, which produced figures belonging to no network in
 * particular. Scoring now comes from the account's own metric catalogue, so a
 * Threads repost and a Pinterest save are never added together.
 *
 * Ranking posts lives in PostList, not here: the page lists every post in the
 * range rather than a fixed five, and its ordering is the reader's to choose.
 */
class AnalyticsInsights
{
    /**
     * Daily account-level metrics from this account's snapshots.
     *
     * Every key the account's catalogue declares is returned, not followers
     * alone — Pinterest monthly views, pin and board counts, Instagram's
     * following and media totals are all already on disk and were previously
     * collected and then discarded at read time.
     *
     * The window is compared as local date strings, not as instants: `date` is
     * a DATE column holding the day a snapshot describes, so binding a
     * timezone-aware midnight would ask the database to compare a day against
     * a moment and lose the range's first or last day depending on the offset.
     *
     * @return array{supported: bool, metrics: list<string>, points: list<array{date: string, values: array<string, int>}>}
     */
    public function audienceSeries(Account $account, MetricSet $set, Carbon $from, Carbon $to): array
    {
        $declared = array_map(
            fn ($metric): string => $metric->key,
            $set->accountMetrics(),
        );

        if ($declared === []) {
            return ['supported' => false, 'metrics' => [], 'points' => []];
        }

        $snapshots = MetricSnapshot::query()
            ->where('subject_type', (new Account)->getMorphClass())
            ->where('subject_id', $account->id)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->orderBy('date')
            ->get();

        $points = [];
        $seen = [];

        foreach ($snapshots as $snapshot) {
            $values = [];

            foreach ($declared as $key) {
                if (isset($snapshot->metrics[$key])) {
                    $values[$key] = (int) $snapshot->metrics[$key];
                    $seen[$key] = true;
                }
            }

            if ($values === []) {
                continue;
            }

            $points[] = [
                'date' => $snapshot->date->toDateString(),
                'values' => $values,
            ];
        }

        return [
            'supported' => true,
            'metrics' => array_values(array_filter($declared, fn (string $key): bool => isset($seen[$key]))),
            'points' => $points,
        ];
    }
}
