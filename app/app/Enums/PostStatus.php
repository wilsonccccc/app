<?php

namespace App\Enums;

enum PostStatus: int
{
    /** Scheduled: waiting for its publish time. */
    case Scheduled = 0;

    /** Published: live on the network. */
    case Published = 1;

    /** Error: the network refused it. The reason is in `metadata.error`. */
    case Error = 2;

    /** Draft: saved, with no publish time. */
    case Draft = 3;

    /** Processing: being sent to the network now. */
    case Processing = 4;

    /** Pending approval: waiting for a reviewer. */
    case PendingApproval = 5;
}
