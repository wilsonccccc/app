<?php

namespace App\Http\Middleware;

use App\Services\Billing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the routes that talk to Stripe closed on an install with no Stripe
 * key (see Billing). Checked per request rather than when routes are
 * registered, so a cached route file follows the setting.
 */
class EnsureBillingEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Billing::enabled(), 404);

        return $next($request);
    }
}
