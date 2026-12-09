<?php

namespace Database\Factories;

use App\Enums\OrganizationRole;
use App\Enums\SpacePermission;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\OrganizationMember>
 */
class OrganizationMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => User::factory(),
            'permissions' => OrganizationRole::default()->permissions(),
            'joined_at' => now(),
        ];
    }

    /**
     * A member with no permissions (read-only access).
     */
    public function readOnly(): static
    {
        return $this->state(fn () => ['permissions' => []]);
    }

    /**
     * A member with every permission.
     */
    public function fullAccess(): static
    {
        return $this->state(fn () => ['permissions' => OrganizationRole::Manager->permissions()]);
    }

    /**
     * A member who can create and edit drafts but not publish.
     */
    public function draftOnly(): static
    {
        return $this->state(fn () => ['permissions' => OrganizationRole::Creator->permissions()]);
    }

    /**
     * A member with a specific set of permissions.
     *
     * @param  array<int, SpacePermission>  $permissions
     */
    public function permissions(array $permissions): static
    {
        return $this->state(fn () => ['permissions' => $permissions]);
    }
}
