<?php

namespace Database\Factories;

use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Post>
 */
class PostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content' => fake()->paragraph(),
            'status' => PostStatus::Scheduled,
            'order' => 0,
            'scheduled_at' => now()->addHour(),
            'metadata' => null,
            'cluster_id' => Str::ulid(),
            'user_id' => User::factory(),
            'account_id' => Account::factory(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => PostStatus::Draft,
            'scheduled_at' => null,
        ]);
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => PostStatus::Published,
            'published_at' => now(),
        ]);
    }

    public function error(): static
    {
        return $this->state(fn () => [
            'status' => PostStatus::Error,
        ]);
    }

    public function processing(): static
    {
        return $this->state(fn () => [
            'status' => PostStatus::Processing,
        ]);
    }

    public function pendingApproval(): static
    {
        return $this->state(fn () => [
            'status' => PostStatus::PendingApproval,
            'scheduled_at' => null,
        ]);
    }
}
