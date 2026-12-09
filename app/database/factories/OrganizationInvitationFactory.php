<?php

namespace Database\Factories;

use App\Enums\OrganizationRole;
use App\Enums\SpacePermission;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\OrganizationInvitation>
 */
class OrganizationInvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'invited_by_user_id' => User::factory(),
            'email' => fake()->safeEmail(),
            'permissions' => OrganizationRole::default()->permissions(),
            'token' => OrganizationInvitation::hashToken(OrganizationInvitation::generateRawToken()),
            'expires_at' => OrganizationInvitation::defaultExpiry(),
            'accepted_at' => null,
        ];
    }

    /**
     * Force a specific raw token (and matching hash). Tests building
     * invitation URLs should use this to know the raw value upfront.
     */
    public function withRawToken(string $raw): self
    {
        return $this->state(fn () => ['token' => OrganizationInvitation::hashToken($raw)])
            ->afterMaking(fn (OrganizationInvitation $invitation) => $invitation->raw_token = $raw)
            ->afterCreating(fn (OrganizationInvitation $invitation) => $invitation->raw_token = $raw);
    }

    public function expired(): self
    {
        return $this->state(fn () => ['expires_at' => now()->subDay()]);
    }

    public function accepted(): self
    {
        return $this->state(fn () => ['accepted_at' => now()]);
    }

    public function readOnly(): self
    {
        return $this->state(fn () => ['permissions' => []]);
    }

    /**
     * @param  array<int, SpacePermission>  $permissions
     */
    public function permissions(array $permissions): self
    {
        return $this->state(fn () => ['permissions' => $permissions]);
    }
}
