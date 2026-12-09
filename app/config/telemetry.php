<?php

/*
|--------------------------------------------------------------------------
| Browser Telemetry
|--------------------------------------------------------------------------
|
| Public keys of the third-party services the browser talks to. They reach it
| with each page (views/partials/telemetry-config) instead of being built into
| the bundle, so one image serves every server. A service without a key is
| never loaded. Server-side error reporting is in config/sentry.php.
|
*/

return [

    'posthog' => [
        'key' => env('POSTHOG_KEY'),
        'host' => env('POSTHOG_HOST') ?: 'https://eu.i.posthog.com',
    ],

    'sentry_dsn' => env('SENTRY_BROWSER_DSN'),

    'crisp_website_id' => env('CRISP_WEBSITE_ID'),

    // Parent domain that shares the cookie choice with the marketing site.
    // Without it, the choice stays on this host.
    'cookie_domain' => env('TELEMETRY_COOKIE_DOMAIN'),

];
