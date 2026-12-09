<?php

namespace App\Http\Resources\Analytics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One compact row per account for the discovery call.
 *
 * Rows are never merged: each carries its own collection state, so a caller
 * listing a space sees which accounts are paused, disconnected or unsupported
 * before drilling into one of them, instead of reading a pooled number that
 * quietly excludes them.
 *
 * @property array<string, mixed> $resource
 */
class AccountReportSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** The account this row describes. */
            'account' => $this->account(),
            /** Whether collection is ok, partial, paused, disconnected, unsupported or has never run. */
            'collection' => $this->collectionStatus(),
            /** The key of the metric this platform leads with, if any. */
            'headline_metric' => $this->resource['headline_metric'] === null ? null : (string) $this->resource['headline_metric'],
            /** Summed post metrics for the range, each against the previous window. */
            'totals' => $this->totals(),
            /** The account's interaction score, whether the platform reports one natively, and what this range's score was built from. */
            'interactions' => $this->interactions(),
            /** Declared rates, each naming what it divided by. */
            'rates' => $this->rates(),
            /** How many posts and days the range actually rests on. */
            'coverage' => $this->coverage(),
        ];
    }

    /**
     * The account this row describes.
     *
     * @return array{id: int, social: string, display_name: string, handler: string|null, avatar: string|null, disconnected_at: string|null}
     */
    private function account(): array
    {
        return $this->resource['account'];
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
     * Summed post metrics for the range, each against the previous window.
     *
     * A metric the platform reports over a rolling window — every Pinterest post
     * metric is a trailing 90-day counter — has no comparison: `previous` and
     * `change_pct` are both null, because differencing two overlapping windows
     * measures the window moving rather than the audience changing.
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
     * `native` is the platform's declaration and never changes with the range;
     * `source` and `components` describe this range. `source` is `native` when
     * every scored post carried the platform's own total, `summed` when none did
     * and the components named are the keys really added up, and `mixed` when the
     * range holds both — there `components` is the union of what contributed to
     * some post and is NOT summable to the total, because the native figure and
     * the parts behind it both appear. A range with no posts lists what the score
     * could have been built from.
     *
     * @return array{key: string, label: string, definition: string, native: bool, source: string, components: list<string>, value: int|null, previous: int|null, change_pct: float|null, change_unit: string, status: string, reason: string|null, remedy: string|null}|null
     */
    private function interactions(): ?array
    {
        return $this->resource['interactions'];
    }

    /**
     * Declared rates, pooled across the range, each naming what it divided by.
     *
     * @return list<array{key: string, label: string, definition: string, numerator_key: string, denominator_key: string, denominator_label: string|null, denominator_unit: string|null, basis: string, value: float|null, per_post_mean: float|null, previous: float|null, change_pp: float|null, change_unit: string, status: string, reason: string|null, remedy: string|null}>
     */
    private function rates(): array
    {
        return $this->resource['rates'];
    }

    /**
     * How many posts and days the range actually rests on. Null when the
     * platform has no analytics driver.
     *
     * @return array{posts_in_range: int, posts_imported: int, days_in_range: int, days_with_posts: int}|null
     */
    private function coverage(): ?array
    {
        return $this->resource['coverage'];
    }
}
