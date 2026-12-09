<?php

namespace App\Services\Analytics;

use App\Services\Concerns\DetectsMetaTokenRevocation;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;

trait ReportsAnalyticsFailures
{
    use DetectsMetaTokenRevocation;

    /**
     * Send the failure to the exception handler (and Sentry) without
     * failing the fetch. Rate limits are expected and handled, so they
     * are not reported. Provider-side 5xx (Meta "An unknown error
     * occurred", LinkedIn GATEWAY_INTERNAL_ERROR) retry on the next
     * cycle, so they are logged instead of reported per occurrence.
     */
    protected function reportFailure(\Throwable $e): void
    {
        if ($e instanceof RequestException) {
            $status = $e->response->status();

            if ($status === 429) {
                return;
            }

            if ($status >= 500) {
                Log::warning('Analytics provider request failed server-side', [
                    'driver' => static::class,
                    'status' => $status,
                    'body' => mb_substr($e->response->body(), 0, 500),
                ]);

                return;
            }
        }

        report($e);
    }
}
