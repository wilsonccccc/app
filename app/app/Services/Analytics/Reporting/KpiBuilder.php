<?php

namespace App\Services\Analytics\Reporting;

use App\Enums\Analytics\CollectionState;
use App\Enums\Analytics\MetricAccumulation;
use App\Enums\Analytics\MetricScope;
use App\Enums\Analytics\MetricStatus;
use App\Enums\Analytics\MetricUnit;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\Metrics\MetricSet;
use App\Services\Analytics\Metrics\RateDefinition;
use Illuminate\Support\Collection;

/**
 * Period totals, rates and period-over-period movement for one account.
 *
 * All of this used to happen in the browser, which meant the REST API and MCP
 * had no way to answer the same questions and the numbers existed in exactly
 * one place: a React component.
 */
class KpiBuilder
{
    public function __construct(private readonly CollectionStatus $collection) {}

    /**
     * One entry per headline metric, with the previous period alongside.
     *
     * Movement is expressed as a percentage change for counts, but rates move
     * in percentage POINTS — reporting 2% to 3% as "50% up" was true and
     * useless, so the unit travels with the number.
     *
     * A metric the platform reports over a rolling window has no comparison at
     * all: `previous` and `change_pct` are both null — see `differenceable()`.
     *
     * @param  Collection<int, Post>  $posts
     * @param  Collection<int, Post>  $previousPosts
     * @return list<array{key: string, label: string, unit: string, value: int|null, previous: int|null, change_pct: float|null, change_unit: string, status: string, reason: string|null, remedy: string|null}>
     */
    public function totals(
        Account $account,
        MetricSet $set,
        Collection $posts,
        Collection $previousPosts,
        CollectionState $state,
    ): array {
        $totals = [];

        foreach ($set->headlineMetrics() as $metric) {
            $health = $this->collection->forMetric($account, $metric->key, $state);
            $usable = $health['status']->servesValue();
            $comparable = $usable && $this->differenceable($set, [$metric->key]);

            $value = $usable ? $this->sum($posts, $set, $metric->key) : null;
            $previous = $comparable ? $this->sum($previousPosts, $set, $metric->key) : null;

            $totals[] = [
                'key' => $metric->key,
                'label' => $metric->label,
                'unit' => $metric->unit->value,
                'value' => $value,
                'previous' => $previous,
                'change_pct' => $this->percentChange($value, $previous),
                'change_unit' => 'percent',
                'status' => $health['status']->value,
                'reason' => $health['reason'],
                'remedy' => $health['remedy'],
            ];
        }

        return $totals;
    }

    /**
     * The account's interaction total, which is a headline figure on every
     * platform but is derived rather than stored on most of them.
     *
     * `native` is the platform's own property — whether it publishes a total
     * under a key of its own — and is therefore the same for this account in
     * every range. Anything deciding whether the figure may be *shown* as the
     * network's own gates on that, because a tile that came and went as the
     * range changed was the page reading a range-derived field as if it
     * described the platform.
     *
     * `source` and `components` describe THIS RANGE. A payload quoting a total
     * of 18 beside "components: total_interactions" — a key none of the posts it
     * summed carried — contradicts both its own per-post rows and itself, so
     * they name what the range's blobs were really scored from and fall back to
     * what the score could be built from only when the range scored nothing.
     * `source` is `mixed` where the range holds both kinds of post, and there
     * the components are a union rather than an addition: they are every key
     * that contributed to some post, so summing them does not reproduce the
     * total.
     *
     * @param  Collection<int, Post>  $posts
     * @param  Collection<int, Post>  $previousPosts
     * @return array{key: string, label: string, definition: string, native: bool, source: string, components: list<string>, value: int|null, previous: int|null, change_pct: float|null, change_unit: string, status: string, reason: string|null, remedy: string|null}
     */
    public function interactions(
        Account $account,
        MetricSet $set,
        Collection $posts,
        Collection $previousPosts,
        CollectionState $state,
    ): array {
        $health = $this->worstComponentHealth($account, $set->interactionsHealthKeys(), $state);
        $usable = $health['status']->servesValue();
        $comparable = $usable && $this->differenceable($set, $set->interactionsHealthKeys());

        $value = $usable ? $posts->sum(fn (Post $post): int => $set->interactionsFor($post->analytics)) : null;
        $previous = $comparable ? $previousPosts->sum(fn (Post $post): int => $set->interactionsFor($post->analytics)) : null;

        $scored = $this->scoredKeys($set, $posts);

        return [
            'key' => RateDefinition::INTERACTIONS,
            'label' => $set->interactions->label,
            'definition' => $set->interactions->definition,
            'native' => $set->interactions->isNative(),
            'source' => $this->sourceFor($set, $posts),
            'components' => $scored === [] ? $set->interactionsHealthKeys() : $scored,
            'value' => $value,
            'previous' => $previous,
            'change_pct' => $this->percentChange($value, $previous),
            'change_unit' => 'percent',
            'status' => $health['status']->value,
            'reason' => $health['reason'],
            'remedy' => $health['remedy'],
        ];
    }

    /**
     * Declared rates, pooled across the period and also averaged per post.
     *
     * Pooled is the headline: one division of summed interactions by summed
     * audience, so a single high-reach post cannot be outvoted by a handful of
     * tiny ones. The per-post mean is served alongside because it is the
     * figure most published benchmarks quote, and shipping only one of the two
     * without saying which invites the numbers to be compared to the wrong
     * thing.
     *
     * A rate whose numerator or denominator cannot be trusted is null, never a
     * number computed from a coalesced zero.
     *
     * Unlike a count, a rate keeps its comparison on a rolling-window platform:
     * both sides of the division come out of the same window, so the window
     * moving shrinks them together and the ratio still describes how the
     * period's posts did against the audience they actually reached.
     *
     * @param  Collection<int, Post>  $posts
     * @param  Collection<int, Post>  $previousPosts
     * @return list<array{key: string, label: string, definition: string, numerator_key: string, denominator_key: string, denominator_label: string|null, denominator_unit: string|null, basis: string, value: float|null, per_post_mean: float|null, previous: float|null, change_pp: float|null, change_unit: string, status: string, reason: string|null, remedy: string|null}>
     */
    public function rates(
        Account $account,
        MetricSet $set,
        Collection $posts,
        Collection $previousPosts,
        CollectionState $state,
    ): array {
        $rates = [];

        foreach ($set->rates as $rate) {
            $denominator = $set->rateDenominator($rate);

            $keys = $rate->numeratorIsInteractions()
                ? [...$set->interactionsHealthKeys(), $rate->denominatorKey]
                : [$rate->numeratorKey, $rate->denominatorKey];

            $health = $this->worstComponentHealth($account, $keys, $state);
            $usable = $health['status']->servesValue();

            $value = $usable ? $this->pooledRate($posts, $set, $rate) : null;
            $previous = $usable ? $this->pooledRate($previousPosts, $set, $rate) : null;

            $rates[] = [
                'key' => $rate->key,
                'label' => $rate->label,
                'definition' => $rate->definition,
                'numerator_key' => $rate->numeratorKey,
                'denominator_key' => $rate->denominatorKey,
                'denominator_label' => $denominator?->label,
                'denominator_unit' => $denominator?->unit->value ?? MetricUnit::Events->value,
                'basis' => 'pooled',
                'value' => $value,
                'per_post_mean' => $usable ? $this->meanRate($posts, $set, $rate) : null,
                'previous' => $previous,
                'change_pp' => $value === null || $previous === null ? null : round($value - $previous, 2),
                'change_unit' => 'percentage_points',
                'status' => $health['status']->value,
                'reason' => $health['reason'],
                'remedy' => $health['remedy'],
            ];
        }

        return $rates;
    }

    /**
     * @param  Collection<int, Post>  $posts
     */
    private function sum(Collection $posts, MetricSet $set, string $key): int
    {
        return (int) $posts->sum(fn (Post $post): int => $set->value($key, $post->analytics));
    }

    /**
     * The keys the range's posts were really scored from, in the order the
     * catalogue declares them, so the KPI's list and the post list's per-row
     * lists cannot name different keys for the same total. Empty when the range
     * published nothing.
     *
     * This is a union, not an addition. Where the range mixes posts that carried
     * the platform's total with posts scored from the parts it holds both, which
     * is exactly why `source` has to say `mixed`: added up, these keys would
     * count the mixed posts' engagement twice.
     *
     * @param  Collection<int, Post>  $posts
     * @return list<string>
     */
    private function scoredKeys(MetricSet $set, Collection $posts): array
    {
        $scored = [];

        foreach ($posts as $post) {
            foreach (array_keys($set->interactionComponents($post->analytics)) as $key) {
                $scored[$key] = true;
            }
        }

        return array_values(array_filter(
            $set->interactionsHealthKeys(),
            fn (string $key): bool => isset($scored[$key]),
        ));
    }

    /**
     * Whether the range's score is the platform's own figure, one added up here,
     * or both.
     *
     * A native platform only earns `native` when every post in the range carried
     * its total, because the tile that says "Reported by the platform as a single
     * figure" would otherwise be describing a number the platform never
     * reported. It only earns `summed` when none of them did. A range holding
     * both — Instagram omits total_interactions for some media types, so one
     * Reel is enough — is neither, and calling it `summed` beside a components
     * list that includes the native total described a sum nobody performed. That
     * range says `mixed`: the total is honest, the components are the union
     * behind it, and the two cannot be reconciled by arithmetic.
     *
     * @param  Collection<int, Post>  $posts
     */
    private function sourceFor(MetricSet $set, Collection $posts): string
    {
        $sources = $posts
            ->map(fn (Post $post): string => $set->scoredSource($post->analytics))
            ->unique()
            ->values()
            ->all();

        if ($sources === []) {
            return $set->interactions->source();
        }

        return count($sources) === 1 ? $sources[0] : 'mixed';
    }

    /**
     * Whether two windows of a figure may be subtracted from one another.
     *
     * Only a lifetime counter may. Pinterest reports every pin's impressions,
     * saves and clicks over the trailing 90 days, so the previous window's posts
     * are already decaying while the two ranges overlap: their difference
     * measures the window moving, not the audience changing. There is no wording
     * that rescues such a figure, so the comparison and the movement are both
     * withheld rather than printed with a caveat — the same rule that nulls a
     * metric the platform refused instead of coalescing it to zero.
     *
     * @param  list<string>  $keys
     */
    private function differenceable(MetricSet $set, array $keys): bool
    {
        foreach ($keys as $key) {
            if ($set->find($key, MetricScope::Post)?->accumulation === MetricAccumulation::Windowed) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  Collection<int, Post>  $posts
     */
    private function numeratorFor(Collection $posts, MetricSet $set, RateDefinition $rate): int
    {
        return $rate->numeratorIsInteractions()
            ? (int) $posts->sum(fn (Post $post): int => $set->interactionsFor($post->analytics))
            : $this->sum($posts, $set, $rate->numeratorKey);
    }

    /**
     * @param  Collection<int, Post>  $posts
     */
    private function pooledRate(Collection $posts, MetricSet $set, RateDefinition $rate): ?float
    {
        $denominator = $this->sum($posts, $set, $rate->denominatorKey);

        if ($denominator <= 0) {
            return null;
        }

        return round(($this->numeratorFor($posts, $set, $rate) / $denominator) * 100, 2);
    }

    /**
     * The mean of each post's own rate, skipping posts with no audience so an
     * uncollected post cannot pull the average to zero.
     *
     * @param  Collection<int, Post>  $posts
     */
    private function meanRate(Collection $posts, MetricSet $set, RateDefinition $rate): ?float
    {
        $rates = $posts
            ->map(function (Post $post) use ($set, $rate): ?float {
                $denominator = $set->value($rate->denominatorKey, $post->analytics);

                if ($denominator <= 0) {
                    return null;
                }

                $numerator = $rate->numeratorIsInteractions()
                    ? $set->interactionsFor($post->analytics)
                    : $set->value($rate->numeratorKey, $post->analytics);

                return ($numerator / $denominator) * 100;
            })
            ->filter(fn (?float $rate): bool => $rate !== null);

        return $rates->isEmpty() ? null : round($rates->avg(), 2);
    }

    private function percentChange(?int $current, ?int $previous): ?float
    {
        if ($current === null || $previous === null || $previous <= 0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    /**
     * A derived figure is only as trustworthy as its least trustworthy input.
     *
     * @param  list<string>  $keys
     * @return array{status: MetricStatus, reason: string|null, remedy: string|null}
     */
    private function worstComponentHealth(Account $account, array $keys, CollectionState $state): array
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
