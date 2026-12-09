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
    | Enabled Drivers
    |--------------------------------------------------------------------------
    |
    | Which platform import drivers are active for rollout. A driver may be
    | registered in ImportManager (and fully tested) while disabled here, so
    | both posts:import and the daily posts:import-recent ignore accounts whose
    | social is not listed. App-owner accounts bypass this list
    | (ImportManager::enabledFor), mirroring the OAuth scope grant: the owner
    | holds unapproved permissions as a tester during App Review.
    |
    | Threads was enabled 2026-07-28, once threads_read_replies cleared App
    | Review: the driver classifies a reply by the presence of `replied_to`,
    | a field that scope makes visible. Connections made before the scope
    | joined the base list do not carry it, so their imports are expected to
    | fail until they reconnect — ImportRecentPosts logs and moves on rather
    | than retrying a call that cannot succeed.
    |
    */

    'enabled' => [
        'threads',
        'instagram',
        'facebook',
    ],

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
