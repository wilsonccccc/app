<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Spaces\StoreSpaceRequest;
use App\Http\Requests\Spaces\UpdateSpaceRequest;
use App\Http\Resources\SpaceResource;
use App\Models\Space;
use App\Traits\RespondsToInertia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SpaceController extends Controller
{
    use RespondsToInertia;

    /**
     * List spaces accessible to the authenticated user (owned and member-of).
     */
    public function index(): AnonymousResourceCollection
    {
        $spaces = auth()->user()->accessibleSpaces()->with('organization')->latest()->get();

        return SpaceResource::collection($spaces);
    }

    /**
     * Get a space.
     */
    public function show(Space $space): SpaceResource
    {
        Gate::authorize('view', $space);

        return new SpaceResource($space);
    }

    /**
     * Create a space.
     */
    public function store(StoreSpaceRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        $space = $user->spaces()->create($request->validated() + [
            'organization_id' => $user->currentOrganization()->id,
        ]);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('new_space_id', $space->id),
            fn () => (new SpaceResource($space))->response()->setStatusCode(201),
        );
    }

    /**
     * Update a space.
     */
    public function update(UpdateSpaceRequest $request, Space $space): SpaceResource|RedirectResponse
    {
        Gate::authorize('update', $space);

        $space->update($request->validated());

        return $this->inertiaOr($request, fn () => redirect()->back()->with('success', 'Settings updated.'), fn () => new SpaceResource($space));
    }

    /**
     * Delete a space.
     *
     * Cascades to all accounts, posts, slots, and other associated data.
     */
    public function destroy(Request $request, Space $space): Response|RedirectResponse
    {
        Gate::authorize('delete', $space);

        $space->delete();

        return $this->inertiaOr(
            $request,
            fn () => redirect()->route('posts'),
            fn () => response()->noContent(),
        );
    }
}
