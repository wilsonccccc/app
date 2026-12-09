<?php

namespace App\Services\Analytics;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The generation token every cached analytics report is keyed by.
 *
 * One token invalidates the page, the REST endpoint and the MCP tools
 * together, which is what stops the three surfaces disagreeing after a sync.
 *
 * The token is opaque rather than a timestamp on purpose: it used to be
 * `now()->timestamp`, so two invalidations inside the same second produced the
 * identical key and the second one silently did nothing. That is reachable in
 * practice — reconnecting an account clears its metric health and busts the
 * cache, and a fetch finishing in the same second would leave the stale report,
 * still showing the permission warning the user had just fixed.
 */
class ReportCache
{
    public const KEY = 'analytics:generation';

    /** How long a report may be served before it is recomputed anyway. */
    public const TTL_HOURS = 6;

    public static function generation(): string
    {
        return (string) Cache::get(self::KEY, 'v0');
    }

    /**
     * Invalidate every cached report.
     */
    public static function bust(): void
    {
        Cache::forever(self::KEY, (string) Str::uuid());
    }
}
