<?php

namespace App\Enums;

enum PostKind: string
{
    case Original = 'original';
    case Reply = 'reply';
    case Repost = 'repost';
    case Quote = 'quote';
}
