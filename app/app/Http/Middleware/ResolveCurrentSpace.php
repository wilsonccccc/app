<?php

namespace App\Http\Middleware;

use App\Models\OrganizationMember;
use App\Models\Space;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveCurrentSpace
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $id = $request->cookie('space_id');

        /** Same predicate as the fallback below and as every policy: {@see Space::scopeAccessibleBy}. */
        $space = $id ? Space::query()
            ->whereKey($id)
            ->accessibleBy($user)
            ->first() : null;

        $usedFallback = false;

        if (! $space) {
            $space = $user->accessibleSpaces()->first();
            $usedFallback = true;
        }

        /**
         * A member suspended by an owner's plan lapse still owns their login;
         * they simply have no organization to resolve. Give that legitimate
         * state a stable destination instead of passing null into every page
         * controller that expects a current space.
         */
        $hasSuspendedMembership = ! $space
            && $user->onboarded_at !== null
            && OrganizationMember::query()
                ->where('user_id', $user->id)
                ->whereNotNull('quota_suspended_at')
                ->exists();

        if ($hasSuspendedMembership) {
            return redirect()->route('access.suspended')->withoutCookie('space_id');
        }

        $request->attributes->set('space', $space);

        $response = $next($request);

        if ($usedFallback && $space) {
            $response->headers->setCookie(cookie('space_id', (string) $space->id, 525600, '/', null, false, false));
        }

        return $response;
    }
}
