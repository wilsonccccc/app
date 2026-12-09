<?php

namespace App\Http\Controllers;

use App\Http\Requests\Organizations\AcceptInvitationSignupRequest;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Services\TeamMemberQuota;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function __construct(private TeamMemberQuota $teamQuota) {}

    /**
     * Show the invitation landing page.
     */
    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $invitation = OrganizationInvitation::query()
            ->with(['organization', 'inviter'])
            ->where('token', OrganizationInvitation::hashToken($token))
            ->first();

        $status = $this->resolveStatus($invitation, $request->user());

        $canSeeEmail = $invitation !== null
            && ($status === 'valid' || $request->user()?->email === $invitation->email);

        return Inertia::render('invitations/show', [
            'status' => $status,
            'invitation' => $invitation ? [
                'email' => $canSeeEmail ? $invitation->email : null,
                'organization_name' => $invitation->organization->name,
                'space_count' => $invitation->organization->spaces()->count(),
                'inviter_name' => $invitation->inviter->name ?: $invitation->inviter->email,
                'expires_at' => $invitation->expires_at,
            ] : null,
            'token' => $token,
            'has_existing_account' => $invitation
                ? User::query()->where('email', $invitation->email)->exists()
                : false,
        ]);
    }

    /**
     * Accept an invitation while authenticated as the invited email.
     */
    public function accept(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();

        $invitation = DB::transaction(function () use ($token, $user) {
            $invitation = OrganizationInvitation::query()
                ->where('token', OrganizationInvitation::hashToken($token))
                ->lockForUpdate()
                ->first();

            if ($invitation === null || $invitation->isExpired() || $invitation->isAccepted()) {
                return null;
            }

            if ($user->email !== $invitation->email) {
                return 'wrong_user';
            }

            if (! $this->holdsSpaces($invitation)) {
                return 'no_spaces';
            }

            if (! $this->teamQuota->canAcceptInvitationForUpdate($invitation->organization)) {
                return 'plan_required';
            }

            return $this->join($invitation, $user);
        });

        if ($invitation === 'wrong_user') {
            return redirect()->route('invitations.show', $token)
                ->with('error', 'This invitation is for a different account.');
        }

        if ($invitation === null || $invitation === 'no_spaces' || $invitation === 'plan_required') {
            return redirect()->route('invitations.show', $token);
        }

        return $this->landOnSpace($invitation, 'You joined '.$invitation['organization_name'].'.');
    }

    /**
     * Sign up a new user and join the organization.
     */
    public function signup(AcceptInvitationSignupRequest $request, string $token): RedirectResponse
    {
        $invitation = OrganizationInvitation::findByRawToken($token);

        /**
         * Checked before the account is created, not after: a signup that joins
         * nothing leaves behind a user who owns no space and belongs to no
         * organization, with no page in the app able to serve them.
         */
        if ($invitation === null
            || $invitation->isExpired()
            || $invitation->isAccepted()
            || ! $this->holdsSpaces($invitation)
            || ! $this->teamQuota->canInviteMembers($invitation->organization)) {
            return redirect()->route('invitations.show', $token);
        }

        if (User::query()->where('email', $invitation->email)->exists()) {
            return redirect()->route('signin')
                ->with('error', 'An account with that email already exists. Please sign in to accept the invitation.');
        }

        $result = DB::transaction(function () use ($request, $token) {
            $invitation = OrganizationInvitation::query()
                ->where('token', OrganizationInvitation::hashToken($token))
                ->lockForUpdate()
                ->first();

            if ($invitation === null
                || $invitation->isExpired()
                || $invitation->isAccepted()
                || ! $this->holdsSpaces($invitation)
                || ! $this->teamQuota->canAcceptInvitationForUpdate($invitation->organization)) {
                return null;
            }

            $user = User::create([
                'name' => $request->validated('name') ?: str($invitation->email)->before('@')->value(),
                'email' => $invitation->email,
                'password' => $request->validated('password'),
                'onboarded_at' => now(),
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();

            return ['user' => $user, 'joined' => $this->join($invitation, $user)];
        });

        if ($result === null) {
            return redirect()->route('invitations.show', $token);
        }

        Auth::login($result['user']);
        $request->session()->regenerate();

        return $this->landOnSpace($result['joined'], 'Welcome to '.$result['joined']['organization_name'].'.');
    }

    /** Whether the organization has a space for the invitee to land on. */
    private function holdsSpaces(OrganizationInvitation $invitation): bool
    {
        return $invitation->organization->spaces()->exists();
    }

    /**
     * Add the user to the organization and burn the invitation.
     *
     * The membership row is organization-wide, so this is one insert however
     * many spaces the organization holds — including any created later.
     *
     * @return array{space_id: int|null, organization_name: string}
     */
    private function join(OrganizationInvitation $invitation, User $user): array
    {
        $organization = $invitation->organization;

        $organization->allMembers()->syncWithoutDetaching([
            $user->id => [
                'permissions' => $invitation->permissions->pluck('value')->all(),
                'joined_at' => now(),
            ],
        ]);

        $landing = ['space_id' => $organization->spaces()->oldest('id')->value('id'), 'organization_name' => $organization->name];

        $invitation->delete();

        return $landing;
    }

    /**
     * @param  array{space_id: int|null, organization_name: string}  $joined
     */
    private function landOnSpace(array $joined, string $message): RedirectResponse
    {
        $redirect = redirect()->route('posts')->with('success', $message);

        return $joined['space_id'] === null
            ? $redirect
            : $redirect->withCookie(cookie('space_id', (string) $joined['space_id'], 525600, '/', null, false, false));
    }

    /**
     * @return 'invalid'|'expired'|'accepted'|'wrong_user'|'no_spaces'|'plan_required'|'valid'
     */
    private function resolveStatus(?OrganizationInvitation $invitation, ?User $user): string
    {
        if ($invitation === null) {
            return 'invalid';
        }

        if ($invitation->isAccepted()) {
            return 'accepted';
        }

        if ($invitation->isExpired()) {
            return 'expired';
        }

        if ($user !== null && $user->email !== $invitation->email) {
            return 'wrong_user';
        }

        /**
         * Last, because it is the one state the owner can still fix: the
         * organization held spaces when the invitation went out and holds none
         * now. Accepting would join a team whose access is nothing, and — for
         * someone who signs up through the invitation and so owns no space of
         * their own — leave them with no space to land on at all.
         */
        if (! $this->holdsSpaces($invitation)) {
            return 'no_spaces';
        }

        if (! $this->teamQuota->canInviteMembers($invitation->organization)) {
            return 'plan_required';
        }

        return 'valid';
    }
}
