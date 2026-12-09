<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reply-enabled Socials
    |--------------------------------------------------------------------------
    |
    | Which platforms have the reply/first-comment capability rolled out to
    | everyone. A driver may declare a ReplyKind (and be fully tested) while
    | disabled here. LinkedIn stays off until Community Management API access
    | is granted — app-owner accounts bypass this list
    | (PublishManager::supportsReplyFor) so the capability can be verified live
    | before each rollout.
    |
    */

    'reply_enabled' => [
        'threads',
        'instagram',
        'facebook',
    ],

];
