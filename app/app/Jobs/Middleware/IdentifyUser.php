<?php

namespace App\Jobs\Middleware;

use App\Support\SentryUser;
use Closure;

/**
 * Names the account a queued job is working for, so a failure inside it reports
 * against that account instead of nobody.
 *
 * This has to run inside the job rather than from a JobProcessing listener,
 * which would have to unserialize the payload a second time to see the models
 * the job carries. Nothing clears the id afterwards on purpose: the worker
 * reports the exception after the job returns, and Sentry pops the scope it
 * pushed for the job only when the next one starts, so a job that sets no id
 * still cannot inherit this one's.
 */
class IdentifyUser
{
    public function __construct(private readonly ?int $userId) {}

    public function handle(object $job, Closure $next): mixed
    {
        SentryUser::identify($this->userId);

        return $next($job);
    }
}
