<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Exceptions\MissingScopeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires the MCP permission from OAuth tokens without changing the legacy
 * Sanctum path that shares the endpoint.
 *
 * Runs after the multi-guard `auth` middleware, so the current access token is
 * already attached to the user. Passport and Sanctum expose that token through
 * the same method; its concrete type tells us whether OAuth scope semantics
 * apply to this request.
 */
class EnsureMcpScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof AccessToken && $token->cant('mcp:use')) {
            throw new MissingScopeException('mcp:use');
        }

        return $next($request);
    }
}
