<?php

namespace App\Http\Middleware;

use App\Support\SentryUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Names the account on error reports for a request that authenticated through
 * a guard which announces nothing.
 *
 * AppServiceProvider listens for the two events that do fire — Authenticated
 * from the session guard, TokenAuthenticated from Sanctum — but Passport's
 * TokenGuard fires neither, so an MCP call carrying an OAuth token would report
 * against nobody, which is the one thing those listeners exist to prevent.
 * Asking the request who it is covers every guard without caring which one won.
 *
 * Runs after `auth`, so by here the user is resolved or the request never
 * arrived.
 */
class IdentifyAuthenticatedUser
{
    public function handle(Request $request, Closure $next): Response
    {
        SentryUser::identify($request->user()?->getAuthIdentifier());

        return $next($request);
    }
}
