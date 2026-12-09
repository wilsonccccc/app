<?php

namespace App\Enums\Analytics;

/**
 * What a metric tells the user, used to group the display. Prominence is a
 * separate concern carried by MetricDefinition's `headline` and `chartable`
 * flags, so a role never implies a position on the page.
 */
enum MetricRole: string
{
    /** How many saw it: views, impressions, reach. */
    case Audience = 'audience';

    /** Deliberate engagement with the post itself: likes, comments, saves. */
    case Interaction = 'interaction';

    /** Engagement that redistributes the post: shares, reposts, quotes. */
    case Amplification = 'amplification';

    /** Traffic sent onward: link clicks, outbound clicks. */
    case Click = 'click';

    /** The size of the account's audience: followers, following. */
    case AudienceSize = 'audience_size';
}
