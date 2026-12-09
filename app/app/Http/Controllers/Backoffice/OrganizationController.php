<?php

namespace App\Http\Controllers\Backoffice;

use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Backoffice\IndexPostRequest;
use App\Models\Media;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\BackofficePostReport;
use App\Services\BackofficeProfile;
use App\Services\PostQuota;
use App\Support\Branding;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Response;

/**
 * Organizations, and the plan quota each one runs on.
 *
 * The quota is the reason this page exists, and it belongs to a *user*, not to
 * the organization row. Both pools are enforced against the owner of the space
 * the work lands in — `PostQuota` attributes a post through account → space →
 * user, `AccountQuota` walks user → spaces → accounts, and the plan behind both
 * is that same user's Cashier subscription (or their gift flag).
 *
 * Reading it off the organization is nonetheless exact: an organization is
 * one-per-owner (`User::currentOrganization()` first-or-creates it, and nothing
 * creates a second), and every space made through the app is filed under its
 * own owner's organization. So an organization's spaces are precisely the
 * spaces of its owner, and its quota is precisely its owner's pool.
 *
 * That equality is an invariant of the write paths, not something the schema
 * enforces, so the spaces list flags any space owned by somebody other than the
 * organization owner: such a space draws on a different pool than the one shown
 * here, and the totals would not add up.
 */
class OrganizationController extends Controller
{
    public function __construct(
        private PostQuota $postQuota,
        private BackofficeProfile $profile,
    ) {}

    public function show(IndexPostRequest $request, Organization $organization, BackofficePostReport $report): Response
    {
        $organization->load(['user.subscriptions', 'allMembers:id,name,email,last_activity_at']);

        $spaces = $organization->spaces()
            ->with('user:id,name,email')
            ->withCount(['accounts', 'slots'])
            // Spaces made in the same request share a timestamp, so the id
            // breaks the tie and the list keeps a stable order.
            ->latest()
            ->latest('id')
            ->get();

        $spaceIds = $spaces->pluck('id')->all();
        $postsBySpace = $this->postQuota->postsUsedThisMonthBySpace($spaceIds);
        $lastPublishedBySpace = $this->lastPublishedBySpace($spaceIds);
        $owner = $organization->user;
        $posts = Post::query()->whereHas('account.space', fn ($query) => $query->where('organization_id', $organization->id));
        $members = $this->members($organization);

        return inertia('backoffice/organization', [
            /**
             * `viewed_organization`, not `organization`: that name is reserved
             * app-wide for the shared prop naming the organization the viewer's
             * own current space belongs to. A page prop shadows it, and the
             * sidebar's switcher — which renders on this page too — read this
             * admin payload instead and crashed on the shape it does not carry.
             */
            'viewed_organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'timezone' => $organization->timezone,
                'logo_url' => Branding::urlFor($organization->branding['logo'] ?? null),
                'created_at' => $organization->created_at->toISOString(),
                'owner' => [
                    'id' => $owner->id,
                    'name' => $owner->name,
                    'email' => $owner->email,
                    'last_activity_at' => $owner->last_activity_at?->toISOString(),
                ],
            ],
            'billing' => $this->profile->billing($owner),
            'stats' => [
                ...$this->profile->postStats($posts),
                'spaces' => $spaces->count(),
                'members' => count($members),
            ],
            'spaces' => $spaces->map(fn (Space $space) => [
                'id' => $space->id,
                'name' => $space->name,
                'created_at' => $space->created_at->toISOString(),
                'accounts_count' => $space->accounts_count,
                'slots_count' => $space->slots_count,
                'posts_this_month' => $postsBySpace[$space->id] ?? 0,
                'last_published_at' => $lastPublishedBySpace[$space->id] ?? null,
                'owner' => $space->user ? [
                    'id' => $space->user->id,
                    'name' => $space->user->name,
                    'email' => $space->user->email,
                ] : null,
                /**
                 * False means this space's usage is charged to a different pool
                 * than the one on this page — see the class docblock.
                 */
                'owned_by_organization_owner' => $space->user_id === $organization->user_id,
            ])->values(),
            'accounts' => $this->profile->accounts($spaceIds),
            'members' => $members,
            'invitations' => $organization->invitations()
                ->whereNull('accepted_at')
                ->with('inviter:id,name')
                ->latest()
                ->get()
                ->map(fn (OrganizationInvitation $invitation) => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'invited_by' => $invitation->inviter?->name,
                    'created_at' => $invitation->created_at->toISOString(),
                    'expires_at' => $invitation->expires_at?->toISOString(),
                    'expired' => $invitation->expires_at?->isPast() ?? false,
                ])
                ->all(),
            'failed_posts' => $this->profile->recentPosts($posts, 10, PostStatus::Error),
            'api_access' => $this->profile->apiAccess(array_column($members, 'id')),
            'integrations' => $this->profile->spaceIntegrations($spaceIds),
            ...$report->data($request, $organization),
            'media_storage' => $this->mediaStorage($organization),
        ]);
    }

    /**
     * Stored originals only, including downloaded imports and retained media
     * in soft-deleted spaces. Library and post rows can share one S3 object.
     *
     * @return array{files_count: int, bytes: int, unknown_size_count: int}
     */
    private function mediaStorage(Organization $organization): array
    {
        $objects = Media::query()
            ->where('disk', 's3')
            ->whereNotNull('path')
            ->where('path', '!=', '')
            ->where(fn ($query) => $query
                ->whereHas('post.account.space', fn ($space) => $space->withTrashed()->where('organization_id', $organization->id))
                ->orWhere(fn ($library) => $library->whereNull('post_id')
                    ->whereHas('space', fn ($space) => $space->withTrashed()->where('organization_id', $organization->id))))
            ->groupBy('path')
            ->selectRaw('path, max(size) as size');

        $totals = Media::query()->toBase()
            ->fromSub($objects, 'objects')
            ->selectRaw('count(*) as files_count, coalesce(sum(size), 0) as bytes, count(*) - count(size) as unknown_size_count')
            ->first();

        return [
            'files_count' => (int) $totals->files_count,
            'bytes' => (int) $totals->bytes,
            'unknown_size_count' => (int) $totals->unknown_size_count,
        ];
    }

    /**
     * The owner first, then every member — suspended ones too, flagged, since
     * a plan downgrade suspends rather than removes them.
     *
     * @return array<int, array<string, mixed>>
     */
    private function members(Organization $organization): array
    {
        $authored = $this->createdPostsCountByUser($organization);
        $owner = $organization->user;

        $row = fn (User $user, string $role, ?string $joinedAt, ?string $suspendedAt) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $role,
            'created_posts_count' => $authored[$user->id] ?? 0,
            'joined_at' => $joinedAt,
            'last_activity_at' => $user->last_activity_at?->toISOString(),
            'suspended_at' => $suspendedAt,
        ];

        return [
            $row($owner, 'Owner', $organization->created_at->toISOString(), null),
            ...$organization->allMembers->map(fn (User $member) => $row(
                $member,
                $member->pivot->role()?->label() ?? 'Custom',
                $member->pivot->joined_at?->toISOString(),
                $member->pivot->quota_suspended_at?->toISOString(),
            ))->all(),
        ];
    }

    /**
     * Root posts authored across this organization, keyed by the user who created them.
     * Imported posts are excluded — they belong to the organization owner by
     * construction and say nothing about who has been posting.
     *
     * @return Collection<int, int>
     */
    private function createdPostsCountByUser(Organization $organization): Collection
    {
        return Post::query()
            ->whereHas('account.space', fn ($query) => $query->where('organization_id', $organization->id))
            ->whereNull('parent_id')
            ->whereNull('metadata->imported_at')
            ->groupBy('user_id')
            ->selectRaw('user_id, count(*) as total')
            ->pluck('total', 'user_id')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * @param  array<int, int>  $spaceIds
     * @return array<int, string>
     */
    private function lastPublishedBySpace(array $spaceIds): array
    {
        return Post::query()
            ->join('accounts', 'accounts.id', '=', 'posts.account_id')
            ->whereIn('accounts.space_id', $spaceIds)
            ->where('posts.status', PostStatus::Published)
            ->groupBy('accounts.space_id')
            ->selectRaw('accounts.space_id, max(posts.published_at) as last_published_at')
            ->pluck('last_published_at', 'space_id')
            ->map(fn ($date) => $date ? Carbon::parse($date)->toISOString() : null)
            ->all();
    }
}
