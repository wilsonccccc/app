<?php

namespace App\Enums\Analytics;

/**
 * How a metric's stored value behaves over time. This is the precondition for
 * ever computing a true daily-activity series: only Cumulative metrics may be
 * differenced between two snapshots, Windowed metrics may legitimately fall
 * on their own, and Level metrics are a standing value that is never summed.
 */
enum MetricAccumulation: string
{
    /** Monotonic lifetime counter. Today's value minus yesterday's is that day's activity. */
    case Cumulative = 'cumulative';

    /** Rolling window supplied by the platform; can fall without anything being wrong. */
    case Windowed = 'windowed';

    /** A standing level such as follower count. Last value wins; deltas, never sums. */
    case Level = 'level';
}
