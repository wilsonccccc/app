<?php

namespace App\Services\Analytics\Metrics;

use App\Enums\Analytics\MetricRole;
use App\Enums\Analytics\MetricScope;

/**
 * Everything one platform reports for one account, in display order.
 *
 * This is the single declaration the whole analytics stack reads from. It
 * replaced four hand-synced maps — one PHP concept map, its two TypeScript
 * mirrors and a set of hardcoded KPI hint strings — which drifted because
 * nothing but a regex over a TypeScript file held them together.
 *
 * A set is built per account, not per social, because LinkedIn organizations
 * and member profiles genuinely report different metrics.
 */
class MetricSet
{
    /**
     * @param  list<MetricDefinition>  $metrics
     * @param  list<RateDefinition>  $rates
     */
    public function __construct(
        public readonly string $social,
        public readonly array $metrics,
        public readonly InteractionsDefinition $interactions,
        public readonly array $rates = [],
    ) {}

    /**
     * @return list<MetricDefinition>
     */
    public function postMetrics(): array
    {
        return array_values(array_filter(
            $this->metrics,
            fn (MetricDefinition $metric): bool => $metric->scope === MetricScope::Post,
        ));
    }

    /**
     * @return list<MetricDefinition>
     */
    public function accountMetrics(): array
    {
        return array_values(array_filter(
            $this->metrics,
            fn (MetricDefinition $metric): bool => $metric->scope === MetricScope::Account,
        ));
    }

    /**
     * The post metrics that earn a KPI card, in declaration order.
     *
     * @return list<MetricDefinition>
     */
    public function headlineMetrics(): array
    {
        return array_values(array_filter(
            $this->postMetrics(),
            fn (MetricDefinition $metric): bool => $metric->headline,
        ));
    }

    /**
     * @return list<MetricDefinition>
     */
    public function chartableMetrics(): array
    {
        return array_values(array_filter(
            $this->postMetrics(),
            fn (MetricDefinition $metric): bool => $metric->chartable,
        ));
    }

    /**
     * A metric by key, optionally narrowed to one scope.
     *
     * The scope argument is not optional in spirit: Facebook declares `likes`
     * twice on purpose — the Like reaction on a post, and the Page's fan count
     * — so a key-only lookup silently resolves to whichever comes first.
     * Anything describing an account snapshot must pass MetricScope::Account.
     */
    public function find(string $key, ?MetricScope $scope = null): ?MetricDefinition
    {
        foreach ($this->metrics as $metric) {
            if ($metric->key !== $key) {
                continue;
            }

            if ($scope === null || $metric->scope === $scope) {
                return $metric;
            }
        }

        return null;
    }

    public function has(string $key, ?MetricScope $scope = null): bool
    {
        return $this->find($key, $scope) !== null;
    }

    /**
     * The metric a rate divides by.
     *
     * Not the same as audienceMetric() on every platform: Instagram headlines
     * `views` but divides by `reach`, and a LinkedIn organization headlines
     * `impressions` but divides by `unique_impressions`. Reaching for the
     * headline metric when you mean the divisor is how a rate ends up quoted
     * against the wrong denominator.
     */
    public function rateDenominator(RateDefinition $rate): ?MetricDefinition
    {
        return $this->find($rate->denominatorKey, MetricScope::Post);
    }

    /**
     * The metric the audience-facing figures divide by, or null when the
     * platform reports no audience metric at all.
     */
    public function audienceMetric(): ?MetricDefinition
    {
        foreach ($this->postMetrics() as $metric) {
            if ($metric->role === MetricRole::Audience && $metric->headline) {
                return $metric;
            }
        }

        return null;
    }

    /**
     * Whether this account can report a follower history at all. False on
     * TikTok and LinkedIn member profiles, where the page must say so rather
     * than render an empty chart.
     */
    public function supportsAudienceHistory(): bool
    {
        return $this->accountMetrics() !== [];
    }

    /**
     * Every declared key, deduplicated — Facebook declares `likes` at both
     * scopes, so the raw list is not a set.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return array_values(array_unique(
            array_map(fn (MetricDefinition $metric): string => $metric->key, $this->metrics),
        ));
    }

    /**
     * @return list<string>
     */
    public function postKeys(): array
    {
        return array_map(fn (MetricDefinition $metric): string => $metric->key, $this->postMetrics());
    }

    /**
     * @return list<string>
     */
    public function accountKeys(): array
    {
        return array_map(fn (MetricDefinition $metric): string => $metric->key, $this->accountMetrics());
    }

    /**
     * The interaction score for one post's stored metrics — the platform's own
     * total where it publishes one, otherwise the declared components summed.
     *
     * Missing keys count as nothing so a post can always be ranked. Whether
     * that total is fit to *display* is a separate question answered by metric
     * health, because a metric the platform never delivered and a metric that
     * was genuinely zero are the same absence on disk.
     *
     * @param  array<string, int|float|string>|null  $analytics
     */
    public function interactionsFor(?array $analytics): int
    {
        if ($analytics === null) {
            return 0;
        }

        $total = 0;

        foreach ($this->scoringKeys($analytics) as $key) {
            $total += (int) ($analytics[$key] ?? 0);
        }

        return $total;
    }

    /**
     * Every key the interaction score is allowed to be built from.
     *
     * This is what the health gates ask about, and it is deliberately wider
     * than the declared components. A native platform declares exactly one
     * component — its own total — while a blob that does not carry that total
     * is scored from the fallback parts instead, so gating on the components
     * alone let an Instagram account missing `saved` sum a metric the platform
     * had refused, coalesce it to zero and serve the result as measured. The
     * native key stays in the list because the score prefers it wherever a blob
     * carries one, and an account-level gate cannot know which posts in a range
     * did: a figure part-built from a total the platform disowned is no more
     * quotable than one part-built from a refused component.
     *
     * @return list<string>
     */
    public function interactionsHealthKeys(): array
    {
        return array_values(array_unique([
            ...$this->interactions->components,
            ...$this->interactions->fallbackKeys,
        ]));
    }

    /**
     * The raw keys behind the interaction score, so a consumer can show its
     * working rather than quoting a total with no provenance.
     *
     * These are the keys this blob was actually scored from, not the declared
     * ones, so a post that fell back to the parts says so.
     *
     * @param  array<string, int|float|string>|null  $analytics
     * @return array<string, int>
     */
    public function interactionComponents(?array $analytics): array
    {
        $components = [];

        foreach ($this->scoringKeys($analytics) as $key) {
            $components[$key] = (int) ($analytics[$key] ?? 0);
        }

        return $components;
    }

    /**
     * How one stored blob's score was really arrived at.
     *
     * `InteractionsDefinition::source()` answers the declaration — how this
     * platform arrives at a total in principle — and its own docblock says that
     * is a different question from how a given blob was scored. This answers the
     * second one: `native` when the score came from the platform's own total,
     * `summed` when the blob did not carry it and the declared parts stood in.
     *
     * Everything that publishes a source derives it from here — the KPI's
     * range-wide verdict and the post list's per-row one — so a row can never
     * claim `native` beside a components map naming likes and comments, and the
     * range can never claim a source none of its posts had.
     *
     * @param  array<string, int|float|string>|null  $analytics
     */
    public function scoredSource(?array $analytics): string
    {
        return $this->scoringKeys($analytics) === [$this->interactions->nativeKey] ? 'native' : 'summed';
    }

    /**
     * Which keys one stored blob is scored from.
     *
     * A platform's own total is authoritative and is preferred wherever the
     * blob carries it, but its absence is not evidence of zero engagement:
     * Instagram omits total_interactions for some media types while returning
     * likes, comments, saves and shares in the same response. Falling back to
     * the declared parts stops such a post from scoring nothing on a screen
     * where its own Likes card reads non-zero. A platform that declares no
     * fallback keeps the old behaviour and answers zero.
     *
     * @param  array<string, int|float|string>|null  $analytics
     * @return list<string>
     */
    private function scoringKeys(?array $analytics): array
    {
        $nativeKey = $this->interactions->nativeKey;

        if ($analytics === null || $nativeKey === null || array_key_exists($nativeKey, $analytics)) {
            return $this->interactions->components;
        }

        return $this->interactions->fallbackKeys !== []
            ? $this->interactions->fallbackKeys
            : $this->interactions->components;
    }

    /**
     * One declared metric's value out of a stored blob.
     *
     * @param  array<string, int|float|string>|null  $analytics
     */
    public function value(string $key, ?array $analytics): int
    {
        return (int) ($analytics[$key] ?? 0);
    }
}
