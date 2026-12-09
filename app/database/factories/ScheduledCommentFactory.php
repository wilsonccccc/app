<?php

namespace Database\Factories;

use App\Enums\ScheduledCommentStatus;
use App\Models\Account;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ScheduledComment>
 */
class ScheduledCommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content' => fake()->sentence().' '.fake()->url(),
            'status' => ScheduledCommentStatus::Pending,
            'delay_minutes' => 45,
            'order' => 0,
            'scheduled_at' => null,
            'published_at' => null,
            'reply_to_platform_id' => null,
            'metadata' => null,
            'post_id' => Post::factory(),
            'account_id' => Account::factory(),
            'user_id' => User::factory(),
        ];
    }

    public function scheduled(): static
    {
        return $this->state(fn () => [
            'status' => ScheduledCommentStatus::Scheduled,
            'scheduled_at' => now()->subMinute(),
            'reply_to_platform_id' => 'parent-remote-id',
        ]);
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => ScheduledCommentStatus::Published,
            'published_at' => now(),
        ]);
    }

    public function error(): static
    {
        return $this->state(fn () => [
            'status' => ScheduledCommentStatus::Error,
        ]);
    }

    public function skipped(): static
    {
        return $this->state(fn () => [
            'status' => ScheduledCommentStatus::Skipped,
        ]);
    }
}
