<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class OAuthRefreshException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $requiresReconnect = false,
        public readonly ?string $errorCode = null,
        public readonly ?string $responseBody = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
