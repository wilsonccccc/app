<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Space;
use App\Services\Posts\FreeSlots;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class QueueController extends Controller
{
    /**
     * List available queue slots.
     *
     * Returns up to 9 upcoming free slots from the space's schedule.
     */
    public function __invoke(Space $space, FreeSlots $slots): JsonResponse
    {
        Gate::authorize('view', $space);

        return response()->json(['data' => $slots->upcoming($space)]);
    }
}
