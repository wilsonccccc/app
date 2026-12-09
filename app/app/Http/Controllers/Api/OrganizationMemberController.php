<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\UpdateOrganizationMemberRequest;
use App\Http\Resources\OrganizationMemberResource;
use App\Models\Organization;
use App\Models\User;
use App\Traits\RespondsToInertia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The team, which is organization-wide: a member reaches every space the
 * organization holds, on one standard role backed by permissions.
 */
class OrganizationMemberController extends Controller
{
    use RespondsToInertia;

    /**
     * List members of an organization.
     */
    public function index(Organization $organization): AnonymousResourceCollection
    {
        Gate::authorize('manageTeam', $organization);

        return OrganizationMemberResource::collection(
            $organization->allMembers()->orderBy('users.name')->get()
        );
    }

    /**
     * Update a member's role across the organization.
     */
    public function update(UpdateOrganizationMemberRequest $request, Organization $organization, User $user): Response|RedirectResponse|JsonResponse
    {
        if ($organization->isOwnedBy($user)) {
            return $this->inertiaOr(
                $request,
                fn () => redirect()->back()->with('error', "You cannot change the owner's role."),
                fn () => response()->json(['message' => "You cannot change the owner's role."], 422),
            );
        }

        abort_unless($organization->allMembers()->where('users.id', $user->id)->exists(), 404);

        $organization->allMembers()->updateExistingPivot($user->id, [
            'permissions' => $request->role()->permissionValues(),
        ]);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('success', 'Member role updated.'),
            fn () => response()->noContent(),
        );
    }

    /**
     * Remove a member, and with them their access to every space.
     */
    public function destroy(Request $request, Organization $organization, User $user): Response|RedirectResponse|JsonResponse
    {
        Gate::authorize('manageTeam', $organization);

        if ($organization->isOwnedBy($user)) {
            return $this->inertiaOr(
                $request,
                fn () => redirect()->back()->with('error', 'You cannot remove the owner.'),
                fn () => response()->json(['message' => 'You cannot remove the owner.'], 422),
            );
        }

        $organization->allMembers()->detach($user->id);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('success', 'Member removed.'),
            fn () => response()->noContent(),
        );
    }

    /**
     * The authenticated user leaves the organization.
     */
    public function leave(Request $request, Organization $organization): RedirectResponse|Response
    {
        Gate::authorize('leave', $organization);

        $organization->members()->detach($request->user()->id);

        return $this->inertiaOr(
            $request,
            fn () => redirect()->route('posts')->with('success', 'You left '.$organization->name.'.'),
            fn () => response()->noContent(),
        );
    }
}
