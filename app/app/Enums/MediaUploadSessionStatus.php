<?php

namespace App\Enums;

enum MediaUploadSessionStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
}
