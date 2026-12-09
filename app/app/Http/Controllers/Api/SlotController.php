<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Slots\StoreSlotRequest;
use App\Http\Resources\SlotResource;
use App\Models\Slot;
use App\Models\Space;
use App\Traits\RespondsToInertia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SlotController extends Controller
{
    use RespondsToInertia;

    /**
     * List slots.
     */
    public function index(Space $space): AnonymousResourceCollection
    {
        Gate::authorize('manageSettings', $space);

        return SlotResource::collection(
            $space->slots()->orderBy('day_of_week')->orderBy('time')->get()
        );
    }

    /**
     * Create slots.
     *
     * Creates a slot at the given time for each day of the week.
     */
    public function store(StoreSlotRequest $request, Space $space): JsonResponse|RedirectResponse
    {
        Gate::authorize('manageSettings', $space);

        $validated = $request->validated();
        $slots = collect();

        foreach ($validated['days_of_week'] as $day) {
            $slots->push($space->slots()->firstOrCreate(
                ['day_of_week' => $day, 'time' => $validated['time']],
            ));
        }

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => SlotResource::collection($slots)->response()->setStatusCode(201),
        );
    }

    /**
     * Delete a slot.
     */
    public function destroy(Request $request, Space $space, Slot $slot): Response|RedirectResponse
    {
        Gate::authorize('manageSettings', $space);
        abort_unless($slot->space_id === $space->id, 404);

        $slot->delete();

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back(),
            fn () => response()->noContent(),
        );
    }
}
