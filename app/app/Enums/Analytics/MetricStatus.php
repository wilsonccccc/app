<?php

namespace App\Enums\Analytics;

/**
 * Whether a metric's number can be trusted. Anything other than Ok must be
 * served with a null value rather than a zero — a coalesced zero is
 * indistinguishable from a real one and is how a Facebook Page with a stale
 * token came to report a confident engagement rate built from reactions alone.
 */
enum MetricStatus: string
{
    case Ok = 'ok';

    /** Declared by the platform but not collected for this account right now. */
    case Unavailable = 'unavailable';

    /** Collection is switched off for the whole social; stored values are frozen. */
    case Paused = 'paused';

    /**
     * Whether the stored number is real enough to show.
     *
     * Paused is the one non-ok status that still serves a value: collection is
     * switched off, but everything already collected genuinely happened and is
     * merely frozen. Blanking it would hide real history behind a config flag
     * and leave the page with nothing to caveat.
     *
     * Unavailable serves null, because there the number was never collected
     * and a zero is indistinguishable from a measured one.
     */
    public function servesValue(): bool
    {
        return $this !== self::Unavailable;
    }
}
