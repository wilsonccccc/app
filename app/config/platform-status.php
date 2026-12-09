<?php

return [
    'timeout_seconds' => 5,
    'fresh_minutes' => 15,

    'sources' => [
        'meta' => [
            'name' => 'Meta',
            'url' => 'https://metastatus.com/outage-events-feed-graph-api.rss',
            'status_url' => 'https://metastatus.com/graph-api',
            'format' => 'meta_rss',
            'socials' => ['threads', 'instagram', 'facebook'],
        ],
        'pinterest' => [
            'name' => 'Pinterest',
            'url' => 'https://www.pintereststatus.com/api/v2/summary.json',
            'status_url' => 'https://www.pintereststatus.com/',
            'format' => 'pinterest',
            'socials' => ['pinterest'],
            'components' => ['The Pinterest API', 'Content and Core Endpoints'],
        ],
        'linkedin' => [
            'name' => 'LinkedIn',
            'url' => 'https://www.linkedin-apistatus.com/api/v2/summary.json',
            'status_url' => 'https://www.linkedin-apistatus.com/',
            'format' => 'linkedin',
            'socials' => ['linkedin'],
        ],
        'x' => [
            'name' => 'X',
            'url' => 'https://developer.x.com/api/status',
            'status_url' => 'https://developer.x.com/status',
            'format' => 'x',
            'socials' => ['x'],
            'routes' => [
                'createPosts' => 'Post creation',
                'initializeMediaUpload' => 'Media upload initialization',
                'appendMediaUpload' => 'Media upload chunks',
                'finalizeMediaUpload' => 'Media upload finalization',
                'mediaUpload' => 'Media uploads',
            ],
        ],
    ],
];
