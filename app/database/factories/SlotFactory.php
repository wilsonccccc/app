<?php

namespace Database\Factories;

use App\Models\Space;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Slot>
 */
class SlotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $minutes = fake()->randomElement([0, 15, 30, 45]);
        $hour = fake()->numberBetween(0, 23);

        return [
            'day_of_week' => fake()->numberBetween(1, 7),
            'time' => sprintf('%02d:%02d', $hour, $minutes),
            'space_id' => Space::factory(),
        ];
    }
}
