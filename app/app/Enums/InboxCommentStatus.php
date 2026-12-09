<?php

namespace App\Enums;

enum InboxCommentStatus: int
{
    /** A new inbound comment awaiting attention. */
    case Open = 0;

    /** We have published a reply to this comment. */
    case Replied = 1;

    /** Archived by the user, or tombstoned because it was removed remotely. */
    case Archived = 2;
}
