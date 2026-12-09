<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Space>
 */
class SpaceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->word(),
            'user_id' => User::factory(),
            /**
             * The owner's one organization, not a fresh one per space: team
             * membership now hangs off it, so two spaces of the same owner have
             * to land in the same organization the way they do in production.
             */
            'organization_id' => fn (array $attributes) => Organization::query()->firstOrCreate(
                ['user_id' => $attributes['user_id']],
                ['name' => fake()->company()],
            )->id,
        ];
    }
}
