<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Enums\SpacePermission;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Someone's membership of an organization, and with it every space the
 * organization holds. Permissions are the same enum spaces have always used —
 * they are simply held once rather than once per space.
 */
class OrganizationMember extends Pivot
{
    /** @use HasFactory<\Database\Factories\OrganizationMemberFactory> */
    use HasFactory;

    protected $table = 'organization_members';

    public $incrementing = true;

    protected $fillable = [
        'organization_id',
        'user_id',
        'permissions',
        'joined_at',
        'free_plan_grandfathered_at',
        'quota_suspended_at',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'permissions' => AsEnumCollection::of(SpacePermission::class),
            'joined_at' => 'datetime',
            'free_plan_grandfathered_at' => 'datetime',
            'quota_suspended_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): ?OrganizationRole
    {
        return OrganizationRole::fromPermissions($this->permissions ?? []);
    }
}
