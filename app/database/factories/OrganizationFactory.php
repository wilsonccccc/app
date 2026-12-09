<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Space;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Organization>
 */
class OrganizationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'user_id' => User::factory(),
        ];
    }

    /**
     * Holding one space, owned by the organization's owner — the only kind
     * production makes, since an organization is created alongside its owner's
     * first space. An organization holding none cannot invite anyone: there
     * would be nothing for the invitee to land on.
     */
    public function withSpace(): self
    {
        return $this->afterCreating(fn (Organization $organization) => Space::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $organization->user_id,
        ]));
    }
}
