<?php

namespace App\Exceptions;

use RuntimeException;

class TikTokRateLimitedException extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('TikTok is temporarily limiting publishing requests. The post will be retried automatically.');
    }
}
