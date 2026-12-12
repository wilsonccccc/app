<?php

namespace App\Mcp\Tools\Concerns;

use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Request;

trait ChargesPublishBudget
{
    /**
     * Counts this call against the `publish` limit, and returns the seconds to
     * wait when it is spent.
     *
     * REST creates, updates and retries posts behind `throttle:publish`. Every
     * MCP tool shares one route, so that middleware cannot single these out. The call is counted
     * here instead, under the key the middleware builds, so a person has one
     * allowance across both surfaces rather than one for each.
     */
    private function chargePublishBudget(Request $request): ?int
    {
        // The limiter keys on the HTTP request's user, and that request has
        // none when a tool runs outside the HTTP kernel, as the tests do.
        $http = request()->duplicate();
        $http->setUserResolver(fn () => $request->user());

        $limit = RateLimiter::limiter('publish')($http);
        $key = md5('publish'.$limit->key);

        if (RateLimiter::tooManyAttempts($key, $limit->maxAttempts)) {
            return RateLimiter::availableIn($key);
        }

        RateLimiter::hit($key, $limit->decaySeconds);

        return null;
    }
}
