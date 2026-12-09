<?php

namespace App\Enums;

enum ScheduledCommentStatus: int
{
    /** Created, waiting for the parent post to publish before it can be armed. */
    case Pending = 0;

    /** Armed with the parent's remote id and an absolute fire time. */
    case Scheduled = 1;

    /** Being sent to the network now. */
    case Processing = 2;

    /** Live on the network. */
    case Published = 3;

    /** The network refused it. */
    case Error = 4;

    /** Parent post failed, so the comment never armed. */
    case Skipped = 5;

    /** Cancelled by the user before publishing. */
    case Cancelled = 6;
}
