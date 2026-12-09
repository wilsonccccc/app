<?php

namespace App\Exceptions;

use RuntimeException;

class UnsupportedReplyException extends RuntimeException
{
    public function __construct(string $driver)
    {
        parent::__construct("Publish driver [{$driver}] does not support replies or comments.");
    }
}
