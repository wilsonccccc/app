<?php

namespace App\Http\Resources\Analytics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One account's full analytics report, byte-for-byte what the Inertia page
 * receives in its `report` prop.
 *
 * The keys are listed literally and each composite passes through a typed
 * accessor, so the generated OpenAPI schema is a named object whose properties
 * carry their real types. Returning the service array straight from the
 * controller instead produces an anonymous blob typed as strings, and whatever
 * the spec says is what the docs and the SDK say.
 *
 * @property array<string, mixed> $resource
 */
class AccountReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** The payload contract version, e.g. `analytics.v2`. The URL is never versioned. */
            'contract' => (string) $this->resource['contract'],
            /** The account the report describes. */
            'account' => $this->account(),
            /** The reporting window, its timezone and the preceding comparison window. */
            'range' => $this->range(),
            /** What the numbers are counted on, and whether the comparison cohort has had time to mature. */
            'basis' => $this->basis(),
            /** Whether collection is ok, partial, paused, disconnected, unsupported or has never run. */
            'collection' => $this->collectionStatus(),
            /** How many posts and days the range actually rests on. */
            'coverage' => $this->coverage(),
            /** Every metric this platform declares, with its definition, unit and current health. */
            'metrics' => $this->metrics(),
            /** The key of the metric this platform leads with, if any. */
            'headline_metric' => $this->resource['headline_metric'] === null ? null : (string) $this->resource['headline_metric'],
            /** Summed post metrics for the range, each against the previous window. */
            'totals' => $this->totals(),
            /** The account's interaction score, whether the platform reports one natively, and what this range's score was built from. */
            'interactions' => $this->interactions(),
            /** Declared rates, each naming what it divided by. */
            'rates' => $this->rates(),
            /** The daily publish-date cohort series. */
            'series' => $this->series(),
            /** Account-level history — followers and every other declared account metric. */
            'audience' => $this->audience(),
        ];
    }

    /**
     * The account the report describes.
     *
     * @return array{id: int, social: string, display_name: string, handler: string|null, avatar: string|null, disconnected_at: string|null}
     */
    private function account(): array
    {
        return $this->resource['account'];
    }

    /**
     * The reporting window, its timezone and the preceding comparison window.
     *
     * @return array{from: string, to: string, timezone: string, days: int, previous_from: string, previous_to: string}
     */
    private function range(): array
    {
        return $this->resource['range'];
    }

    /**
     * What the numbers are counted on, and whether the comparison cohort has
     * had time to mature. Null when the platform has no analytics driver.
     *
     * `series` is always `published_cohort`. `values` is the platform's own
     * accumulation — `lifetime_to_date`, `rolling_window` or `mixed` — and is
     * derived from the account's catalogue rather than asserted, because a
     * Pinterest figure that falls as its posts age out of a 90-day window is not
     * a lifetime count. `note` is the same claim as a sentence.
     *
     * @return array{series: string, values: string, note: string, comparison_immature: bool}|null
     */
    private function basis(): ?array
    {
        return $this->resource['basis'];
    }

    /**
     * Whether collection is ok, partial, paused, disconnected, unsupported or
     * has never run, with the reason and the remedy.
     *
     * @return array{state: string, reason: string|null, remedy: string|null, last_collected_at: string|null, cadence_hours: int, polling_window_days: int}
     */
    private function collectionStatus(): array
    {
        return $this->resource['collection'];
    }

    /**
     * How many posts and days the range actually rests on. Imported posts are
     * counted separately from authored ones. Null when the platform has no
     * analytics driver.
     *
     * @return array{posts_in_range: int, posts_imported: int, days_in_range: int, days_with_posts: int}|null
     */
    private function coverage(): ?array
    {
        return $this->resource['coverage'];
    }

    /**
     * Every metric this platform declares, in its own vocabulary, with the
     * plain-English definition, the unit it counts in and its current health.
     *
     * @return list<array{key: string, label: string, definition: string, unit: string, accumulation: string, scope: string, role: string, window_days: int|null, headline: bool, chartable: bool, status: string, reason: string|null, remedy: string|null}>
     */
    private function metrics(): array
    {
        return $this->resource['metrics'];
    }

    /**
     * Summed post metrics for the range, each against the previous window.
     * A metric that cannot be trusted is null, never a coalesced zero.
     *
     * A metric the platform reports over a rolling window — every Pinterest post
     * metric is a trailing 90-day counter — has no comparison: `previous` and
     * `change_pct` are both null, because the previous window's posts are still
     * decaying and their difference measures the window moving rather than the
     * audience changing.
     *
     * @return list<array{key: string, label: string, unit: string, value: int|null, previous: int|null, change_pct: float|null, change_unit: string, status: string, reason: string|null, remedy: string|null}>
     */
    private function totals(): array
    {
        return $this->resource['totals'];
    }

    /**
     * The account's interaction score, whether the platform reported it or it
     * was summed here, and which metrics went into it.
     *
     * `native` is the platform's declaration: true where it publishes a total of
     * its own under a key of its own. It does not change with the range, so it is
     * what a client gates on when deciding whether to present the figure as the
     * network's own rather than as Zilfu's arithmetic.
     *
     * `source` and `components` describe THIS RANGE, not the declaration, and
     * take one of three values. `native` — every scored post carried the
     * platform's own total, and `components` names that one key. `summed` — none
     * did, so the score fell back to the component metrics and `components` names
     * the keys it really added up. `mixed` — the range holds both kinds of post,
     * which Instagram produces routinely because it omits `total_interactions`
     * for some media types; there `components` is the UNION of what contributed
     * to some post, so it must NOT be added up: the native total and the parts
     * that make it up both appear, and summing them double-counts every post that
     * carried the total. A range with no posts lists what the score could have
     * been built from and reports the declaration's own source.
     *
     * @return array{key: string, label: string, definition: string, native: bool, source: string, components: list<string>, value: int|null, previous: int|null, change_pct: float|null, change_unit: string, status: string, reason: string|null, remedy: string|null}|null
     */
    private function interactions(): ?array
    {
        return $this->resource['interactions'];
    }

    /**
     * Declared rates, pooled across the range and also averaged per post, each
     * naming what it divided by. Rates move in percentage points.
     *
     * @return list<array{key: string, label: string, definition: string, numerator_key: string, denominator_key: string, denominator_label: string|null, denominator_unit: string|null, basis: string, value: float|null, per_post_mean: float|null, previous: float|null, change_pp: float|null, change_unit: string, status: string, reason: string|null, remedy: string|null}>
     */
    private function rates(): array
    {
        return $this->resource['rates'];
    }

    /**
     * The daily publish-date cohort: each day totals the current performance of
     * the posts published that day. What "current" means is the platform's
     * choice, not ours, so the payload states it rather than assuming it —
     * `values` is `lifetime_to_date` where the figures only ever grow,
     * `rolling_window` where they are trailing counters that also FALL as a
     * day's posts age out of the window (every Pinterest post metric is a
     * trailing 90-day count), and `mixed` where one account's chartable metrics
     * disagree; `note` says the same thing in a sentence fit to show a reader.
     * `basis` stays `published_cohort` on every platform: which day a post
     * belongs to is our decision and it is the publish date everywhere.
     *
     * A day that published nothing carries a null, and so does a metric that
     * could not be collected. Null altogether when the platform has no
     * analytics driver.
     *
     * @return array{basis: string, values: string, note: string, interval: string, timezone: string, metrics: list<string>, points: list<array{date: string, posts: int, values: array<string, int|null>|null}>}|null
     */
    private function series(): ?array
    {
        return $this->resource['series'];
    }

    /**
     * Account-level history — followers and every other declared account
     * metric. `supported` is false on platforms that expose none.
     *
     * @return array{supported: bool, metrics: list<string>, points: list<array{date: string, values: array<string, int>}>, labels?: array<string, string>, latest?: array{date: string, values: array<string, int>}|null, change?: array<string, int>}
     */
    private function audience(): array
    {
        return $this->resource['audience'];
    }
}
