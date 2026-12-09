<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Enums\SpacePermission;
use DateTimeZone;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    /** @use HasFactory<\Database\Factories\OrganizationFactory> */
    use HasFactory;

    /**
     * The placeholder for an organization created without a name at hand, until
     * the owner names it in settings. Signup names it after the new user.
     */
    public const DEFAULT_NAME = 'Acme';

    protected $fillable = [
        'name',
        'timezone',
        'branding',
    ];

    protected $attributes = [
        'timezone' => 'UTC',
    ];

    /** @var array<int, bool> */
    private array $membershipCache = [];

    /** @var array<int, array<int, SpacePermission>> */
    private array $permissionsCache = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'branding' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function spaces(): HasMany
    {
        return $this->hasMany(Space::class);
    }

    /**
     * The team. Membership is held here rather than per space: everyone in it
     * reaches every space the organization holds, including ones created after
     * they joined.
     */
    public function members(): BelongsToMany
    {
        return $this->allMembers()->wherePivotNull('quota_suspended_at');
    }

    /** Active and plan-suspended members, for roster and lifecycle management. */
    public function allMembers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_members')
            ->using(OrganizationMember::class)
            ->withPivot('permissions', 'joined_at', 'free_plan_grandfathered_at', 'quota_suspended_at')
            ->withTimestamps();
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    /**
     * Take the timezone the browser detected, for every space in the
     * organization. UTC counts as unset, matching the default for a new
     * organization, so a choice the owner made is never overwritten.
     *
     * Lenient on purpose: it is fed from the browser when the trial starts or
     * a checkout opens, where a zone PHP does not list (an old alias, say)
     * must not get in the way, so anything unrecognised is simply ignored.
     *
     * Posting times are deliberately not seeded alongside it. A schedule the
     * user never chose is one they have to discover and undo, and it puts
     * invented slots on the calendar of somebody who has not asked for any.
     */
    public function adoptDetectedTimezone(?string $timezone): void
    {
        if (! $timezone || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            return;
        }

        if ($this->timezone && $this->timezone !== 'UTC') {
            return;
        }

        $this->timezone = $timezone;
        $this->save();
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    /** Whether this non-owner's otherwise-valid membership is parked by plan enforcement. */
    public function hasSuspendedMembership(User $user): bool
    {
        return ! $this->isOwnedBy($user)
            && $this->allMembers()
                ->where('users.id', $user->id)
                ->wherePivotNotNull('quota_suspended_at')
                ->exists();
    }

    public function isMemberedBy(User $user): bool
    {
        if ($this->relationLoaded('members')) {
            return $this->members->contains('id', $user->id);
        }

        return $this->membershipCache[$user->id] ??= $this->members()->where('users.id', $user->id)->exists();
    }

    public function isAccessibleBy(User $user): bool
    {
        return $this->isOwnedBy($user) || $this->isMemberedBy($user);
    }

    /**
     * The user's effective permissions across this organization: every
     * permission if they own it, otherwise their stored membership permissions,
     * or an empty array if they have no access.
     *
     * @return array<int, SpacePermission>
     */
    public function permissionsFor(User $user): array
    {
        if ($this->isOwnedBy($user)) {
            return SpacePermission::all();
        }

        if ($this->relationLoaded('members')) {
            $permissions = $this->members->firstWhere('id', $user->id)?->pivot->permissions;

            return $permissions !== null ? $permissions->all() : [];
        }

        if (! array_key_exists($user->id, $this->permissionsCache)) {
            $raw = $this->members()->where('users.id', $user->id)->value('organization_members.permissions');
            $values = $raw !== null ? (json_decode($raw, true) ?: []) : [];
            $this->permissionsCache[$user->id] = array_values(array_filter(array_map(
                fn ($value) => SpacePermission::tryFrom($value),
                $values
            )));
        }

        return $this->permissionsCache[$user->id];
    }

    public function hasPermission(User $user, SpacePermission $permission): bool
    {
        return $this->isOwnedBy($user)
            || in_array($permission, $this->permissionsFor($user), true);
    }

    /** The user's exact standard role here, or null for a legacy permission set. */
    public function roleFor(User $user): ?OrganizationRole
    {
        if ($this->isOwnedBy($user)) {
            return OrganizationRole::Owner;
        }

        return OrganizationRole::fromPermissions($this->permissionsFor($user));
    }
}
