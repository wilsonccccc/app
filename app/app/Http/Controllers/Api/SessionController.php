<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SessionResource;

class SessionController extends Controller
{
    /**
     * Get the authenticated session's user.
     */
    public function __invoke(): SessionResource
    {
        return new SessionResource(auth()->user());
    }
}
