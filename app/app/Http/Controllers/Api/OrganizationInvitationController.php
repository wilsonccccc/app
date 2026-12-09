<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreOrganizationInvitationRequest;
use App\Http\Resources\OrganizationInvitationResource;
use App\Mail\Workspace\OrganizationInvitationMail;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Services\TeamMemberQuota;
use App\Traits\RespondsToInertia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

/**
 * Invitations into an organization. One invitation, one email, one click, and
 * the invitee lands in every space the organization holds.
 */
class OrganizationInvitationController extends Controller
{
    use RespondsToInertia;

    public function __construct(private TeamMemberQuota $teamQuota) {}

    /**
     * List pending invitations for an organization.
     */
    public function index(Organization $organization): AnonymousResourceCollection
    {
        Gate::authorize('manageTeam', $organization);

        return OrganizationInvitationResource::collection(
            $organization->invitations()->whereNull('accepted_at')->latest()->get()
        );
    }

    /**
     * Send an invitation.
     */
    public function store(StoreOrganizationInvitationRequest $request, Organization $organization): JsonResponse|RedirectResponse
    {
        $raw = OrganizationInvitation::generateRawToken();

        /**
         * Reused rather than inserted, because one address gets one row per
         * organization and an accepted invitation keeps its row. Someone
         * invited, joined, and since removed would otherwise clear validation
         * — which only looks at pending rows — and then collide with their own
         * accepted row on the way into the table. Clearing `accepted_at` is
         * what turns that spent row back into a live invitation.
         */
        $invitation = DB::transaction(function () use ($request, $organization, $raw): ?OrganizationInvitation {
            if (! $this->teamQuota->canInviteMembersForUpdate($organization)) {
                return null;
            }

            return $organization->invitations()->updateOrCreate(
                ['email' => $request->validated('email')],
                [
                    'invited_by_user_id' => $request->user()->id,
                    'permissions' => $request->role()->permissionValues(),
                    'token' => OrganizationInvitation::hashToken($raw),
                    'expires_at' => OrganizationInvitation::defaultExpiry(),
                    'accepted_at' => null,
                ]
            );
        });

        if ($invitation === null) {
            return $this->inertiaOr(
                $request,
                fn () => redirect()->back()->withErrors(['email' => 'Team invitations require a paid plan.']),
                fn () => response()->json([
                    'message' => 'The given data was invalid.',
                    'errors' => ['email' => ['Team invitations require a paid plan.']],
                ], 422),
            );
        }

        $invitation->raw_token = $raw;

        Mail::to($invitation->email)->send(new OrganizationInvitationMail($invitation));

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('success', 'Invitation sent to '.$invitation->email.'.'),
            fn () => (new OrganizationInvitationResource($invitation))->response()->setStatusCode(201),
        );
    }

    /**
     * Revoke a pending invitation.
     */
    public function destroy(Request $request, Organization $organization, OrganizationInvitation $invitation): Response|RedirectResponse
    {
        Gate::authorize('manageTeam', $organization);
        abort_unless($invitation->organization_id === $organization->id, 404);

        $invitation->delete();

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('success', 'Invitation revoked.'),
            fn () => response()->noContent(),
        );
    }

    /**
     * Regenerate token + expiry and resend the invitation email.
     */
    public function resend(Request $request, Organization $organization, OrganizationInvitation $invitation): JsonResponse|RedirectResponse|OrganizationInvitationResource
    {
        Gate::authorize('manageTeam', $organization);
        abort_unless($invitation->organization_id === $organization->id, 404);

        $raw = OrganizationInvitation::generateRawToken();

        $result = DB::transaction(function () use ($organization, $invitation, $raw): OrganizationInvitation|string {
            $invitation = OrganizationInvitation::query()
                ->whereKey($invitation->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($invitation->organization_id === $organization->id, 404);

            if (! $this->teamQuota->canInviteMembersForUpdate($organization)) {
                return 'plan_required';
            }

            if ($invitation->isAccepted()) {
                return 'accepted';
            }

            $invitation->update([
                'token' => OrganizationInvitation::hashToken($raw),
                'expires_at' => OrganizationInvitation::defaultExpiry(),
            ]);

            return $invitation;
        });

        if ($result === 'plan_required') {
            return $this->inertiaOr(
                $request,
                fn () => redirect()->back()->with('error', 'Team invitations require a paid plan.'),
                fn () => response()->json(['message' => 'Team invitations require a paid plan.'], 422),
            );
        }

        if ($result === 'accepted') {
            return $this->inertiaOr(
                $request,
                fn () => redirect()->back()->with('error', 'This invitation has already been accepted.'),
                fn () => response()->json(['message' => 'Already accepted.'], 422),
            );
        }

        $result->raw_token = $raw;

        Mail::to($result->email)->send(new OrganizationInvitationMail($result));

        return $this->inertiaOr(
            $request,
            fn () => redirect()->back()->with('success', 'Invitation resent.'),
            fn () => new OrganizationInvitationResource($result),
        );
    }
}
