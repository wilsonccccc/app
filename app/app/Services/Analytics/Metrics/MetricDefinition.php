<?php

namespace App\Services\Analytics\Metrics;

use App\Enums\Analytics\MetricAccumulation;
use App\Enums\Analytics\MetricRole;
use App\Enums\Analytics\MetricScope;
use App\Enums\Analytics\MetricUnit;

/**
 * One metric a platform reports, described well enough that every consumer —
 * the analytics page, the REST API and an MCP client — can render or reason
 * about it without a second lookup table.
 *
 * `key` is the key as stored in posts.analytics or a metric snapshot, so a
 * definition and its number can never be matched to the wrong platform.
 */
class MetricDefinition
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $definition,
        public readonly MetricUnit $unit,
        public readonly MetricAccumulation $accumulation,
        public readonly MetricRole $role,
        public readonly MetricScope $scope = MetricScope::Post,
        public readonly bool $headline = false,
        public readonly bool $chartable = true,
        public readonly ?int $windowDays = null,
    ) {}

    /**
     * A post metric: a lifetime counter attached to one published post.
     */
    public static function post(
        string $key,
        string $label,
        string $definition,
        MetricUnit $unit,
        MetricRole $role,
        bool $headline = false,
        bool $chartable = true,
        MetricAccumulation $accumulation = MetricAccumulation::Cumulative,
        ?int $windowDays = null,
    ): self {
        return new self(
            key: $key,
            label: $label,
            definition: $definition,
            unit: $unit,
            accumulation: $accumulation,
            role: $role,
            scope: MetricScope::Post,
            headline: $headline,
            chartable: $chartable,
            windowDays: $windowDays,
        );
    }

    /**
     * An account metric: a standing level snapshotted once a day.
     */
    public static function account(
        string $key,
        string $label,
        string $definition,
        MetricUnit $unit,
        MetricRole $role = MetricRole::AudienceSize,
        bool $headline = false,
        bool $chartable = true,
        MetricAccumulation $accumulation = MetricAccumulation::Level,
        ?int $windowDays = null,
    ): self {
        return new self(
            key: $key,
            label: $label,
            definition: $definition,
            unit: $unit,
            accumulation: $accumulation,
            role: $role,
            scope: MetricScope::Account,
            headline: $headline,
            chartable: $chartable,
            windowDays: $windowDays,
        );
    }
}
