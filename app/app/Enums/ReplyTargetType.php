<?php

namespace App\Enums;

enum ReplyTargetType: string
{
    /** The remote id points at the published post/media object itself. */
    case Media = 'media';

    /** The remote id points at an existing comment under one of our posts. */
    case Comment = 'comment';
}
