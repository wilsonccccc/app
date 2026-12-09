<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\Post;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MetricSnapshot>
 */
class MetricSnapshotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_type' => Post::class,
            'subject_id' => Post::factory(),
            'date' => now()->toDateString(),
            'metrics' => ['views' => fake()->numberBetween(0, 1000), 'likes' => fake()->numberBetween(0, 100)],
        ];
    }

    public function forAccount(): static
    {
        return $this->state(fn () => [
            'subject_type' => Account::class,
            'subject_id' => Account::factory(),
            'metrics' => ['followers' => fake()->numberBetween(0, 10000)],
        ]);
    }
}
