<?php

namespace App\Http\Resources\Analytics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One account's published posts for a range, byte-for-byte what the Inertia
 * page receives in its `posts` prop.
 *
 * As in AccountReportResource the keys are listed literally and each composite
 * passes through a typed accessor: the docblocks below are what Scramble turns
 * into openapi.json, and openapi.json is what the docs and the published SDK
 * say. Nullability in particular has to be exact — `value`, `total` and
 * `components` are null whenever the metric behind them cannot be trusted, and
 * an SDK that types them as non-nullable turns a health gate into a crash.
 *
 * @property array<string, mixed> $resource
 */
class AccountPostsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** The payload contract version, e.g. `analytics.v2`. Shared with the report; the URL is never versioned. */
            'contract' => (string) $this->resource['contract'],
            /** The account whose posts these are. */
            'account' => $this->account(),
            /** The window the posts were published in, and its timezone. */
            'range' => $this->range(),
            /** Whether collection is ok, partial, paused, disconnected, unsupported or has never run. */
            'collection' => $this->collectionStatus(),
            /** The ordering that was applied, and every key this account can be ordered by. */
            'sort' => $this->sort(),
            /** The metric columns this platform declares, in catalogue order, each with its own health. */
            'columns' => $this->columns(),
            /** One row per post on this page. */
            'data' => $this->data(),
            /** Where this page sits in the range's posts. */
            'meta' => $this->meta(),
        ];
    }

    /**
     * The account whose posts these are.
     *
     * @return array{id: int, social: string, display_name: string, handler: string|null, avatar: string|null, disconnected_at: string|null}
     */
    private function account(): array
    {
        return $this->resource['account'];
    }

    /**
     * The window the posts were published in. It carries the report's
     * comparison window too, so one range type serves both payloads; nothing
     * here compares against it.
     *
     * @return array{from: string, to: string, timezone: string, days: int, previous_from: string, previous_to: string}
     */
    private function range(): array
    {
        return $this->resource['range'];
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
     * The ordering that was applied — which is the one that was asked for, or
     * the 422 was raised instead — and every key this account accepts.
     *
     * `sortable` is false for a metric the account declares but cannot
     * currently serve: ordering by it is accepted and answers with nulls, so
     * the header says so rather than pretending to rank.
     *
     * @return array{key: string, direction: string, options: list<array{key: string, label: string, sortable: bool, reason: string|null}>}
     */
    private function sort(): array
    {
        return $this->resource['sort'];
    }

    /**
     * The metric columns this platform declares, in catalogue order, each with
     * its plain-English definition, the unit it counts in and its health.
     *
     * @return list<array{key: string, label: string, definition: string, unit: string, headline: bool, status: string, reason: string|null}>
     */
    private function columns(): array
    {
        return $this->resource['columns'];
    }

    /**
     * One row per post on this page, in the requested order.
     *
     * `metrics` carries an entry for every column, keyed by metric key; a
     * metric that cannot be trusted serves a null value rather than a zero.
     * `interactions` is gated on the worst health across its components, so
     * `total` and `components` are null together whenever `status` is not
     * servable.
     *
     * `interactions.source` is how THIS post's score was arrived at, so it always
     * agrees with the `components` beside it: `native` means the total is the one
     * the platform published under a key of its own, `summed` means the stored
     * figures did not carry that total and the declared parts were added up
     * instead. It is per post, not per platform — Instagram omits its own total
     * for some media types, so one account's rows can carry both values in a
     * single response, and the report's range-wide `interactions.source` answers
     * `mixed` for exactly that case. A row is never `mixed`: one set of stored
     * figures either carried the platform's total or it did not.
     *
     * @return list<array{post_id: int, published_at: string|null, permalink: string|null, imported: bool, excerpt: string, thumbnail: string|null, metrics: array<string, array{value: int|null, status: string, reason: string|null}>, interactions: array{total: int|null, source: string, components: array<string, int>|null, status: string, reason: string|null}}>
     */
    private function data(): array
    {
        return $this->resource['data'];
    }

    /**
     * Where this page sits in the range's posts. `total` counts every eligible
     * post in the range, not the rows on this page.
     *
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    private function meta(): array
    {
        return $this->resource['meta'];
    }
}
