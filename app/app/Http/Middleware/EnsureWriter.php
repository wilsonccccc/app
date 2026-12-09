<?php

namespace App\Http\Middleware;

use App\Models\Space;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks read-only members from management pages and endpoints.
 *
 * Resolves the space from the route binding ({space}) or, on web pages, from
 * the ResolveCurrentSpace middleware, and denies the request when the user is a
 * member with no permissions. Members holding any permission pass this coarse
 * gate; the specific capability is then enforced by per-resource policies. Must
 * run after the `space` middleware.
 */
class EnsureWriter
{
    public function handle(Request $request, Closure $next): Response
    {
        $space = $request->route('space') ?? $request->attributes->get('space');
        $user = $request->user();

        if ($space instanceof Space && $user !== null && $space->isReadOnlyBy($user)) {
            if ($request->expectsJson()) {
                abort(403, 'You have read-only access to this workspace.');
            }

            return redirect()->route('posts')
                ->with('error', 'You have read-only access to this workspace.');
        }

        return $next($request);
    }
}
