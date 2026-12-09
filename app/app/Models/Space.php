<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Enums\SpacePermission;
use App\Support\Branding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Space extends Model
{
    /** @use HasFactory<\Database\Factories\SpaceFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'organization_id',
    ];

    /** Timezone remains in space payloads, but is always owned by the organization. */
    protected function timezone(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->organization?->timezone ?? 'UTC',
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(Slot::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    public function webhooks(): HasMany
    {
        return $this->hasMany(Webhook::class);
    }

    public function bioPage(): HasOne
    {
        return $this->hasOne(BioPage::class);
    }

    public function sharedReports(): HasMany
    {
        return $this->hasMany(SharedReport::class);
    }

    /** The brand this space's client-facing reports are presented under. */
    public function effectiveBranding(): Branding
    {
        return Branding::for($this);
    }

    /**
     * The people who can reach this space, which is the whole organization's
     * team: membership is granted once, organization-wide.
     *
     * Kept as a relation on Space — rather than making every caller hop to the
     * organization — because "who can see this space" stays a question worth
     * asking, and because it keeps `whereHas('members')` working for the space
     * queries built off it. It reads and writes `organization_members` through
     * the space's `organization_id`, so attaching here adds someone to the
     * organization, not to this space alone.
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'organization_members',
            'organization_id',
            'user_id',
            'organization_id',
            'id'
        )
            ->using(OrganizationMember::class)
            ->withPivot('permissions', 'joined_at', 'free_plan_grandfathered_at', 'quota_suspended_at')
            ->wherePivotNull('quota_suspended_at')
            ->withTimestamps();
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    /**
     * Answered by the organization, never off a loaded `members` relation.
     *
     * Reading the relation when one happened to be loaded gave two answers to
     * the same question: the relation knows only the membership table, so it
     * called someone who owns the organization but not this particular space a
     * stranger, while the delegate handed that same person everything. Which
     * answer a caller got came down to whether something upstream had eager
     * loaded. Nothing enforces that a space's owner is its organization's
     * owner, so the case has to resolve one way — and the organization is
     * where ownership and membership both live now.
     */
    public function isMemberedBy(User $user): bool
    {
        return (bool) $this->organization?->isMemberedBy($user);
    }

    public function isAccessibleBy(User $user): bool
    {
        return ($this->isOwnedBy($user) && ! $this->organization?->hasSuspendedMembership($user))
            || (bool) $this->organization?->isAccessibleBy($user);
    }

    /**
     * The query form of {@see Space::isAccessibleBy} — every space the user can
     * reach, by the same three cases: they own the space without a suspended
     * membership, they own the organization holding it, or they actively belong
     * to that organization.
     *
     * One definition because the two forms have to agree. When the predicate
     * widened to answer through the organization and the lists did not, an
     * organization owner who did not also own a given space passed every policy
     * for it while it never appeared in their switcher and the cookie naming it
     * was thrown away — one user, two answers to "can I use this space",
     * decided by whether the check came from a policy or from a list.
     */
    public function scopeAccessibleBy(Builder $query, User $user): void
    {
        $query->where(function (Builder $query) use ($user) {
            $query->where('spaces.user_id', $user->id)
                ->orWhereHas('organization', fn (Builder $query) => $query->where('organizations.user_id', $user->id))
                ->orWhereHas('members', fn (Builder $query) => $query->where('users.id', $user->id));
        })->where(function (Builder $query) use ($user) {
            /** Organization owners can never be suspended by a stray pivot row. */
            $query->whereHas('organization', fn (Builder $query) => $query->where('organizations.user_id', $user->id))
                ->orWhereDoesntHave('organization.allMembers', fn (Builder $query) => $query
                    ->where('users.id', $user->id)
                    ->whereNotNull('organization_members.quota_suspended_at'));
        });
    }

    /**
     * The user's effective permissions in this space: every permission if they
     * own the space or the organization holding it, otherwise their
     * organization-wide membership permissions, or an empty array if they have
     * no access.
     *
     * @return array<int, SpacePermission>
     */
    public function permissionsFor(User $user): array
    {
        if ($this->isOwnedBy($user)) {
            return $this->organization?->hasSuspendedMembership($user)
                ? []
                : SpacePermission::all();
        }

        return $this->organization?->permissionsFor($user) ?? [];
    }

    public function hasPermission(User $user, SpacePermission $permission): bool
    {
        return in_array($permission, $this->permissionsFor($user), true);
    }

    /** The user's exact standard role in this space, or null for legacy permissions. */
    public function roleFor(User $user): ?OrganizationRole
    {
        if ($this->isOwnedBy($user)) {
            return $this->organization?->hasSuspendedMembership($user)
                ? null
                : OrganizationRole::Owner;
        }

        return $this->organization?->roleFor($user);
    }

    /** Workspace-wide settings belong to owners and standard managers. */
    public function canManageSettingsBy(User $user): bool
    {
        return in_array($this->roleFor($user), [OrganizationRole::Owner, OrganizationRole::Manager], true);
    }

    /**
     * Whether the user may manage any post/content (holds at least one post permission).
     */
    public function canManageContentBy(User $user): bool
    {
        $permissions = $this->permissionsFor($user);

        foreach (SpacePermission::postPermissions() as $postPermission) {
            if (in_array($postPermission, $permissions, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the user is a member with no permissions (read-only access).
     */
    public function isReadOnlyBy(User $user): bool
    {
        return ! $this->isOwnedBy($user)
            && $this->isMemberedBy($user)
            && $this->permissionsFor($user) === [];
    }
}
