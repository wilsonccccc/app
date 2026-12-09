<?php

namespace App\Traits;

use Closure;
use Illuminate\Http\Request;

trait RespondsToInertia
{
    protected function inertiaOr(Request $request, Closure $inertiaResponse, Closure $apiResponse): mixed
    {
        if ($request->wantsJson()) {
            return $apiResponse();
        }

        return $inertiaResponse();
    }
}
