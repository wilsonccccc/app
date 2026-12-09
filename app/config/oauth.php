<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Platform Names
    |--------------------------------------------------------------------------
    |
    | Display names used in connect error messages, keyed by the driver name
    | stored on Account.social.
    |
    */

    'platform_names' => [
        'threads' => 'Threads',
        'tiktok' => 'TikTok',
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'pinterest' => 'Pinterest',
        'linkedin' => 'LinkedIn',
        'x' => 'X',
        'youtube' => 'YouTube',
    ],

    /*
    |--------------------------------------------------------------------------
    | Connect-enabled Socials
    |--------------------------------------------------------------------------
    |
    | Which platforms any user may connect. A driver may be fully built and
    | tested while absent here; app-owner accounts bypass the list
    | (OAuthManager::connectableBy) so a platform can be verified live before
    | rollout — the same shape as config('publishing.reply_enabled') and
    | config('import.enabled').
    | X is reconnect-only: existing accounts can renew authorization, but
    | nobody, including the app owner, can add a new X account.
    |
    | YouTube stays off until the YouTube API Services compliance audit clears.
    | That audit is separate from the OAuth verification we already hold, and
    | until it passes YouTube locks every video uploaded through the API to
    | private — with no error, no response field and no appeal. Publishing to a
    | customer channel under those terms would report a success nobody can
    | watch.
    |
    | Turning YouTube on for everyone is this one line. The frontend reads the
    | same list off the `connect_socials` page prop, so there is nothing to
    | keep in step over there.
    |
    */

    'connect_enabled' => [
        'threads',
        'tiktok',
        'facebook',
        'instagram',
        'pinterest',
        'linkedin',
    ],

    /*
    |--------------------------------------------------------------------------
    | Scope Labels
    |--------------------------------------------------------------------------
    |
    | Human wording for the permissions we request, so a declined scope can be
    | named in the connect error instead of leaking the raw platform string.
    | Unknown scopes fall back to the scope name itself.
    |
    */

    'scope_labels' => [
        // Threads
        'threads_basic' => 'Basic profile access',
        'threads_content_publish' => 'Publish posts',
        'threads_manage_insights' => 'Read insights',
        'threads_manage_replies' => 'Manage replies',
        'threads_read_replies' => 'Read replies',

        // TikTok
        'user.info.basic' => 'Basic profile access',
        'user.info.profile' => 'Read your username',
        'video.publish' => 'Publish videos',
        'video.upload' => 'Upload videos',
        'video.list' => 'Read your videos',

        // Facebook
        'pages_show_list' => 'See your Pages',
        'pages_manage_posts' => 'Publish posts to your Pages',
        'pages_read_engagement' => 'Read Page engagement',
        'pages_read_user_content' => 'Read comments and shares',
        'pages_manage_engagement' => 'Reply to comments',
        'pages_manage_metadata' => 'Receive Page updates',
        'business_management' => 'Access Pages owned by your business portfolio',
        'read_insights' => 'Read post insights',

        // Instagram
        'instagram_business_basic' => 'Basic profile access',
        'instagram_business_content_publish' => 'Publish content',
        'instagram_business_manage_insights' => 'Read insights',
        'instagram_business_manage_comments' => 'Manage comments',

        // Pinterest
        'pins:read' => 'Read your Pins',
        'pins:read_secret' => 'Read your secret Pins',
        'pins:write' => 'Create Pins',
        'pins:write_secret' => 'Create secret Pins',
        'boards:read' => 'Read your boards',
        'boards:read_secret' => 'Read your secret boards',
        'boards:write' => 'Manage your boards',
        'boards:write_secret' => 'Manage your secret boards',
        'user_accounts:read' => 'Basic profile access',

        // X
        'tweet.read' => 'Read your posts',
        'tweet.write' => 'Publish posts',
        'users.read' => 'Basic profile access',
        'offline.access' => 'Stay connected without re-authorizing',
        'media.write' => 'Upload media',

        // LinkedIn
        'r_basicprofile' => 'Basic profile access',
        'w_member_social' => 'Publish posts as you',
        'w_organization_social' => 'Publish posts as your organization',
        'rw_organization_admin' => 'Manage your organization Pages',
        'r_organization_social' => 'Read organization posts',
        'r_member_postAnalytics' => 'Read post analytics',

        // YouTube — keyed on the full scope URL, because Google grants and
        // reports scopes as URLs and an unlabelled one would print
        // "https://www.googleapis.com/auth/youtube.upload" at the user.
        'https://www.googleapis.com/auth/youtube.readonly' => 'Read your channel and videos',
        'https://www.googleapis.com/auth/youtube.upload' => 'Upload videos',
    ],

    /*
    |--------------------------------------------------------------------------
    | Capability Scopes
    |--------------------------------------------------------------------------
    |
    | Which OAuth scopes each user-facing capability needs, per platform. Read
    | by App\Services\OAuth\AccountScopes to answer "can this account still do
    | this?" without the rest of the app knowing platform scope strings.
    |
    | A platform absent from a capability simply never offers it, which is not
    | the same as being unable to: LinkedIn follow-up comments are gated on
    | Community Management API *app* access, not on a per-account
    | scope, so no entry here would help.
    |
    | Only scopes that can genuinely be withheld belong here. Listing a scope
    | the product cannot run without would turn a dead connection into a
    | "capability unavailable" badge instead of the reconnect it needs.
    |
    */

    'capability_scopes' => [
        'threads' => [
            // Threads reports no grants at all, so these resolve to Unknown
            // until a live call is refused. Listed anyway so a recorded denial
            // has something to map onto.
            'first_comment' => ['threads_manage_replies'],
            'inbox' => ['threads_read_replies'],
            'post_import' => ['threads_read_replies'],
        ],

        'instagram' => [
            'first_comment' => ['instagram_business_manage_comments'],
            'inbox' => ['instagram_business_manage_comments'],
        ],

        'facebook' => [
            'first_comment' => ['pages_manage_engagement'],
            'inbox' => ['pages_manage_engagement'],
            'post_import' => ['pages_read_user_content'],
            // read_insights is app-owner-only until App Review approves it, so
            // every customer account resolves Denied here. That is what the
            // analytics driver reads to tell "the token was never given this"
            // from "Meta reports nothing for these posts"; it is deliberately
            // not nameable, so it never reaches a reconnect prompt.
            'post_insights' => ['read_insights'],
        ],
    ],

];
