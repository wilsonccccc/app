<?php

namespace App\Http\Controllers\Web;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\UpdateOrganizationRequest;
use App\Http\Resources\OrganizationInvitationResource;
use App\Http\Resources\OrganizationMemberResource;
use App\Models\Organization;
use App\Services\LogoUploader;
use App\Services\TeamMemberQuota;
use App\Support\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The organization, at /settings/organization.
 *
 * Account-level rather than space-level, alongside billing and email
 * preferences: what it holds applies to every client space the user owns, and
 * putting that inside one client's settings page invites the mis-click where an
 * agency re-brands twenty clients while meaning to re-brand one.
 *
 * This is also the first surface that ever writes to an organization row. The
 * table has existed since June 2026 with a name hardcoded to 'Acme' at all
 * three creation sites, because nothing read it.
 *
 * The team lives here too, as the second tab. It used to be a page of its own
 * at /settings/team, which read as an account-level preference of the viewer's
 * — but a team belongs to an organization, the same one this page's brand
 * belongs to, so the two are one screen with one heading.
 */
class OrganizationSettingsController extends Controller
{
    /** The brand tab. */
    public function show(Request $request): Response|RedirectResponse
    {
        $organization = $this->organizationFor($request);

        /**
         * Someone who does not own this organization has nothing to change
         * about it — but they may well be on its team, so send them to the tab
         * they can use rather than refusing them the page.
         */
        if (! Gate::allows('update', $organization)) {
            return Gate::allows('manageTeam', $organization)
                ? redirect()->route('settings.organization.team')
                : redirect()->route('posts');
        }

        /**
         * No `organization` key in this payload.
         *
         * The sidebar's switcher reads a shared prop of that name — the
         * organization's name as a plain string — and a page prop shadows a
         * shared one, so returning an {id, name} object under it fed an object
         * into a `<span>` and took the whole page down with it.
         */
        return Inertia::render('settings/organization', [
            'branding' => $this->payload($organization),
            'timezone' => $organization->timezone,
            'can_manage_organization' => true,
            'can_view_members' => Gate::allows('viewMembers', $organization),
        ]);
    }

    /**
     * The team tab: organization owners and managers.
     *
     * Read off the current space rather than off the viewer, so a member sees
     * the team they are actually on rather than the empty one they would own
     * themselves — {@see OrganizationSettingsController::organizationFor}.
     */
    public function team(Request $request, TeamMemberQuota $teamQuota): Response
    {
        $organization = $this->organizationFor($request);

        Gate::authorize('viewMembers', $organization);

        $canManageTeam = Gate::allows('manageTeam', $organization);

        return Inertia::render('settings/team', [
            'spaces' => $organization->spaces()->orderBy('name')->get(['id', 'name']),
            'is_owner' => $organization->isOwnedBy($request->user()),
            'can_manage_team' => $canManageTeam,
            'can_invite_members' => $canManageTeam && $teamQuota->canInviteMembers($organization),
            'can_manage_organization' => Gate::allows('update', $organization),
            'can_view_members' => true,
            'roles' => OrganizationRole::options(),
            'default_role' => OrganizationRole::default()->value,
            'owner' => $organization->user->only('id', 'name', 'email'),
            'members' => OrganizationMemberResource::collection(
                $organization->allMembers()->orderBy('users.name')->get()
            ),
            'invitations' => OrganizationInvitationResource::collection(
                $canManageTeam
                    ? $organization->invitations()->whereNull('accepted_at')->latest()->get()
                    : collect()
            ),
        ]);
    }

    /**
     * The organization holding the space being worked in — the same one the
     * sidebar names — not whichever one the viewer happens to own. An agency
     * member manages the agency's team and brand, not their own empty
     * organization's.
     *
     * Falls back to the viewer's own for someone with no current space, which
     * is the only case where there is no organization to read off one.
     */
    private function organizationFor(Request $request): Organization
    {
        return $request->attributes->get('space')?->organization
            ?? $request->user()->currentOrganization();
    }

    /**
     * The organization and its brand, saved together.
     *
     * They land in two places — the name is a real column that predates this
     * feature and is what the sidebar and every unbranded report fall back to,
     * the rest is a jsonb blob — but that split is a storage detail, so it does
     * not surface as two endpoints or two Save buttons.
     */
    public function update(UpdateOrganizationRequest $request): RedirectResponse
    {
        $organization = $this->organizationFor($request);

        Gate::authorize('update', $organization);

        $organization->name = $request->validated('name');
        if ($request->has('timezone')) {
            $organization->timezone = $request->validated('timezone');
        }
        $organization->branding = array_merge($organization->branding ?? [], $request->branding());
        $organization->save();

        return redirect()->back()->with('success', 'Organization updated.');
    }

    public function uploadLogo(Request $request, LogoUploader $uploader): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:5120'],
        ]);

        $organization = $this->organizationFor($request);

        Gate::authorize('update', $organization);

        $previous = $organization->branding['logo'] ?? null;

        $organization->branding = array_merge($organization->branding ?? [], [
            'logo' => $uploader->store($request->file('file')),
        ]);
        $organization->save();

        $uploader->delete(is_string($previous) ? $previous : null);

        return redirect()->back()->with('success', 'Logo updated.');
    }

    public function destroyLogo(Request $request, LogoUploader $uploader): RedirectResponse
    {
        $organization = $this->organizationFor($request);

        Gate::authorize('update', $organization);

        $previous = $organization->branding['logo'] ?? null;

        $branding = $organization->branding ?? [];
        unset($branding['logo']);

        $organization->branding = $branding;
        $organization->save();

        $uploader->delete(is_string($previous) ? $previous : null);

        return redirect()->back()->with('success', 'Logo removed.');
    }

    /**
     * The organization's own stored brand, not a resolved one.
     *
     * {@see Branding::for()} resolves a space's *effective* brand by falling
     * back through defaults, which is right for rendering a report and wrong
     * for an edit form: a field showing the fallback looks set, so saving would
     * write the default in as an explicit value.
     *
     * @return array{name: string, logo_url: string|null, accent: string|null, footer: string|null, hide_zilfu: bool}
     */
    private function payload(Organization $organization): array
    {
        $branding = $organization->branding ?? [];

        return [
            'name' => $organization->name,
            'logo_url' => Branding::urlFor($branding['logo'] ?? null),
            'accent' => $branding['accent'] ?? null,
            'footer' => $branding['footer'] ?? null,
            'hide_zilfu' => (bool) ($branding['hide_zilfu'] ?? false),
        ];
    }
}
