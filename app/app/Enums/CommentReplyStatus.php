<?php

namespace App\Enums;

enum CommentReplyStatus: int
{
    /** Created, queued for publishing. */
    case Draft = 0;

    case Processing = 1;
    case Published = 2;
    case Error = 3;
}
