<?php

namespace App\Exceptions;

use Exception;
use Throwable;

/**
 * A platform refused a post for a reason no retry can change — a dead token,
 * a permission that is gone, an app the network will not let post right now.
 *
 * The message is written for the person who scheduled the post, because it is
 * what they read on the failed post; the status and body are kept for Sentry.
 */
class PublishRefusedException extends Exception
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?string $responseBody = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
