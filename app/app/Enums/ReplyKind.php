<?php

namespace App\Enums;

enum ReplyKind: string
{
    /**
     * A new top-level post chained as a reply in the same conversation.
     * Threads (`reply_to_id`), X (`in_reply_to_tweet_id`).
     */
    case Thread = 'thread';

    /**
     * A comment on the published post/media object.
     * Instagram (`/{media-id}/comments`), Facebook (`/{post-id}/comments`),
     * LinkedIn (`socialActions/{urn}/comments`).
     */
    case Comment = 'comment';
}
