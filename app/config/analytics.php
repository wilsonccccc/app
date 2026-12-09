<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Disabled Socials
    |--------------------------------------------------------------------------
    |
    | Per-platform kill switch for analytics polling. A social listed here keeps
    | its driver (backoffice debug still works) and every metric already stored,
    | but drops out of AnalyticsManager::supported() — so analytics:fetch and the
    | backoffice re-fetch never dispatch for it — and short-circuits
    | FetchPostAnalytics, so jobs already on the queue no-op too.
    |
    | X is off while its analytics are being reworked. Set
    | ANALYTICS_DISABLED_SOCIALS to a comma-separated list of socials, or to an
    | empty value to re-enable everything.
    |
    */

    'disabled_socials' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ANALYTICS_DISABLED_SOCIALS', 'x')),
    ))),

];
