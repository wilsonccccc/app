<?php

namespace App\Http\Controllers\Backoffice;

use App\Actions\DeleteUser;
use App\Features\Flags;
use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\DestroyUsersRequest;
use App\Http\Requests\Backoffice\IndexUserRequest;
use App\Http\Resources\BackofficeUserResource;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Post;
use App\Models\User;
use App\Services\BackofficeProfile;
use App\Services\PostQuota;
use App\Services\TeamMembershipManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class UserController extends Controller
{
    public function index(IndexUserRequest $request, BackofficeProfile $profile, PostQuota $postQuota): Response
    {
        $search = trim((string) $request->validated('search', ''));
        $activity = $request->validated('activity') ?? '';
        $plan = $request->validated('plan') ?? '';
        $accounts = $request->validated('accounts') ?? '';
        $role = $request->validated('role') ?? '';
        $sort = $request->validated('sort') ?? 'joined';
        $direction = $request->validated('direction') ?? 'desc';
        $column = IndexUserRequest::SORTS[$sort];

        // Every filter but the role tab, so each tab's count reads against the
        // same narrowing as the rows.
        $filtered = fn (): Builder => User::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($group) => $group
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")
                ->orWhereHas('organizations', fn ($organization) => $organization->whereLike('name', "%{$search}%"))))
            ->when($activity === 'inactive', fn (Builder $query) => $query->inactive())
            ->when($plan !== '', fn (Builder $query) => $query->onPlan($plan))
            ->when($accounts === 'with', fn ($query) => $query->has('accounts'))
            ->when($accounts === 'without', fn ($query) => $query->doesntHave('accounts'));

        $users = $filtered()
            ->with('subscriptions')
            ->withCount([
                'accounts',
                'posts as created_posts_count' => fn ($query) => $query
                    ->whereNull('parent_id')
                    ->whereNull('metadata->imported_at'),
            ])
            ->when($role !== '', fn (Builder $query) => $query->withOrganizationRole($role))
            // Unrecorded activity sorts last either way: it is missing, not oldest.
            ->when($column === 'last_activity_at', fn ($query) => $query->orderByRaw('last_activity_at is null'))
            ->orderBy($column, $direction)
            // Equal values (counts, shared timestamps) need a tiebreak or rows
            // shuffle between pages.
            ->orderBy('id', $direction)
            ->paginate(20)
            ->withQueryString();

        // The plan pools, counted for the whole page in one grouped query; the
        // limits beside them are plan lookups on the eager-loaded subscriptions.
        $postsUsed = $postQuota->postsUsedThisMonthFor($users->getCollection()->modelKeys());
        $users->getCollection()->each(fn (User $user) => $user->setAttribute('quota', $profile->quota(
            $user,
            accountsUsed: $user->accounts_count,
            postsUsed: $postsUsed[$user->id] ?? 0,
        )));

        return inertia('backoffice/users', [
            'users' => BackofficeUserResource::collection($users),
            'counts' => [
                'all' => $filtered()->count(),
                ...collect(IndexUserRequest::ROLES)
                    ->mapWithKeys(fn (string $tab) => [$tab => $filtered()->withOrganizationRole($tab)->count()])
                    ->all(),
            ],
            'filters' => [
                'search' => $search,
                'activity' => $activity,
                'plan' => $plan,
                'accounts' => $accounts,
                'role' => $role,
            ],
            'sort' => ['key' => $sort, 'direction' => $direction],
            'plans' => User::planFilterOptions(),
        ]);
    }

    public function show(User $user, BackofficeProfile $profile): Response
    {
        $posts = Post::query()->where('posts.user_id', $user->id);
        $spaceIds = $user->spaces()->pluck('id')->all();

        $owned = $user->organizations()
            ->withCount(['allMembers as members_count', 'spaces'])
            ->orderBy('name')
            ->get();

        $memberships = OrganizationMember::query()
            ->where('user_id', $user->id)
            ->with('organization.user:id,name,email')
            ->get();

        return inertia('backoffice/user', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'auth_method' => $user->google_id ? 'google' : 'email',
                'is_admin' => $user->isAdmin(),
                'email_verified_at' => $user->email_verified_at?->toISOString(),
                'onboarded_at' => $user->onboarded_at?->toISOString(),
                'last_activity_at' => $user->last_activity_at?->toISOString(),
                'created_at' => $user->created_at->toISOString(),
            ],
            'billing' => $profile->billing($user),
            'flags' => Flags::forUser($user),
            'stats' => [
                ...$profile->postStats($posts),
                'spaces' => count($spaceIds),
                'accounts' => $user->accounts()->count(),
            ],
            'owned_organizations' => $owned->map(fn (Organization $organization) => [
                'id' => $organization->id,
                'name' => $organization->name,
                'members_count' => $organization->members_count,
                'spaces_count' => $organization->spaces_count,
                'created_at' => $organization->created_at->toISOString(),
            ])->all(),
            'memberships' => $memberships
                ->filter(fn (OrganizationMember $membership) => $membership->organization !== null)
                ->map(fn (OrganizationMember $membership) => [
                    'organization' => ['id' => $membership->organization->id, 'name' => $membership->organization->name],
                    'owner' => $membership->organization->user ? [
                        'id' => $membership->organization->user->id,
                        'name' => $membership->organization->user->name,
                        'email' => $membership->organization->user->email,
                    ] : null,
                    'role' => $membership->role()?->label() ?? 'Custom',
                    'joined_at' => $membership->joined_at?->toISOString(),
                    'suspended_at' => $membership->quota_suspended_at?->toISOString(),
                ])->values()->all(),
            'accounts' => $profile->accounts($spaceIds),
            'recent_posts' => $profile->recentPosts($posts),
            'api_access' => $profile->apiAccess([$user->id]),
            'deletion_impact' => $this->deletionImpact($user, $owned->pluck('id')->all()),
        ]);
    }

    /**
     * What deleting this user takes with it, through the database cascades:
     * every post they wrote — in other people's organizations too — and every
     * organization they own, whose members lose access.
     *
     * @param  array<int, int>  $ownedOrganizationIds
     * @return array{posts: int, posts_in_other_organizations: int, organizations: int, members_losing_access: int, spaces: int, accounts: int}
     */
    private function deletionImpact(User $user, array $ownedOrganizationIds): array
    {
        return [
            'posts' => Post::query()->where('user_id', $user->id)->whereNull('parent_id')->count(),
            'posts_in_other_organizations' => Post::query()
                ->where('user_id', $user->id)
                ->whereNull('parent_id')
                ->whereHas('account.space', fn ($space) => $space->whereNotIn('organization_id', $ownedOrganizationIds))
                ->count(),
            'organizations' => count($ownedOrganizationIds),
            'members_losing_access' => OrganizationMember::query()
                ->whereIn('organization_id', $ownedOrganizationIds)
                ->where('user_id', '!=', $user->id)
                ->count(),
            'spaces' => $user->spaces()->count(),
            'accounts' => $user->accounts()->count(),
        ];
    }

    /**
     * Entering impersonation must be a full-page visit (Inertia::location) so the
     * Blade shell re-renders with the PostHog kill switch set — an XHR navigation
     * would leave the admin's already-initialized tracker recording as the user.
     */
    public function impersonate(Request $request, User $user): SymfonyResponse
    {
        $request->session()->put('impersonate_admin_id', $request->user()->id);
        $request->session()->put('impersonate_user_id', $user->id);

        Auth::login($user);

        return Inertia::location('/posts');
    }

    public function gift(User $user, TeamMembershipManager $teamMemberships): RedirectResponse
    {
        $user->forceFill(['is_gifted' => ! $user->hasGiftedPlan()])->save();

        $user->hasGiftedPlan()
            ? $teamMemberships->activate($user)
            : $teamMemberships->suspend($user);

        return back()->with('success', $user->hasGiftedPlan()
            ? "Gifted unlimited access to {$user->name}."
            : "Revoked the gifted plan for {$user->name}.");
    }

    public function destroy(Request $request, User $user, DeleteUser $deleteUser): RedirectResponse
    {
        if ($user->is($request->user())) {
            abort(403, 'You cannot delete your own account.');
        }

        $deleteUser->handle($user);

        return redirect()->route('backoffice.users');
    }

    /**
     * Bulk delete from the users listing. Yourself and anyone on a paid plan
     * are skipped rather than refused: deleting a payer here would leave their
     * Stripe subscription billing an account that no longer exists.
     */
    public function destroyMany(DestroyUsersRequest $request, DeleteUser $deleteUser): RedirectResponse
    {
        $users = User::query()
            ->with('subscriptions')
            ->whereKey($request->validated('ids'))
            ->get();

        [$deletable, $skipped] = $users->partition(
            fn (User $user) => ! $user->is($request->user()) && ! $user->onPaidPlan(),
        );

        $deleteUser->handleMany($deletable);

        $message = $deletable->isEmpty()
            ? 'No users deleted.'
            : 'Deleted '.$deletable->count().' '.Str::plural('user', $deletable->count()).'.';

        if ($skipped->isNotEmpty()) {
            $message .= ' Skipped '.$skipped->count().' (yourself or on a paid plan).';
        }

        return back()->with('success', $message);
    }

    /**
     * Full-page visit for the same reason as impersonate(): the Blade shell must
     * re-render without the PostHog kill switch so tracking resumes for the admin.
     */
    public function stopImpersonate(Request $request): SymfonyResponse
    {
        $adminId = $request->session()->pull('impersonate_admin_id');
        $userId = $request->session()->pull('impersonate_user_id');

        if ($adminId) {
            Auth::login(User::findOrFail($adminId));
        }

        if ($userId) {
            return Inertia::location(route('backoffice.users.show', $userId));
        }

        return Inertia::location(route('backoffice.users'));
    }
}
