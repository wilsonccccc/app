<?php

use App\Enums\PostKind;

return [

    /*
    |--------------------------------------------------------------------------
    | Import Window
    |--------------------------------------------------------------------------
    |
    | How many days back the daily rolling import (posts:import-recent) fetches
    | for each connected account. Because the window is re-imported every day
    | and posts are upserted by their platform id, each run also refreshes the
    | stored (signed, expiring) media URLs.
    |
    */

    'window_days' => (int) env('IMPORT_WINDOW_DAYS', 15),

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Imported posts older than this many days are removed by posts:prune-imported.
    | Set to null to disable pruning entirely.
    |
    */

    'retention_days' => env('IMPORT_RETENTION_DAYS') !== null
        ? (int) env('IMPORT_RETENTION_DAYS')
        : null,

    /*
    |--------------------------------------------------------------------------
    | Per-driver Skip Policy
    |--------------------------------------------------------------------------
    |
    | The post kinds each platform driver excludes from import. Values map to
    | App\Enums\PostKind (original, reply, repost, quote).
    |
    */

    'threads' => [
        'skip' => [
            PostKind::Reply->value,
            PostKind::Repost->value,
        ],
    ],

    'instagram' => [
        'skip' => [],
    ],

    'facebook' => [
        'skip' => [
            PostKind::Repost->value,
        ],
    ],

];
