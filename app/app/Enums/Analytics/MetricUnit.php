<?php

namespace App\Enums\Analytics;

/**
 * What one unit of a metric counts. This is the compact statement of why
 * metrics that look interchangeable are not: Facebook `reach` counts People
 * and Pinterest `impressions` counts Events, so adding them produces a number
 * that means nothing.
 */
enum MetricUnit: string
{
    /** De-duplicated humans. Never additive across platforms or across posts. */
    case People = 'people';

    /** Deliveries or plays. Additive within one platform, never de-duplicated. */
    case Events = 'events';

    /** Deliberate audience actions: likes, comments, shares, saves. */
    case Actions = 'actions';

    /** A plain tally with no audience semantics, e.g. published post count. */
    case Count = 'count';

    /** A derived ratio, already expressed as a percentage. */
    case Ratio = 'ratio';
}
