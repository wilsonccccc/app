<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\PostReview;
use App\Models\Space;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\PostReview>
 */
class PostReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'space_id' => Space::factory(),
            'post_id' => Post::factory(),
            'requested_by_user_id' => User::factory(),
            'requested_at' => now(),
            'decision' => null,
            'decided_at' => null,
            'publish_now' => false,
            'scheduled_at' => now()->addHour(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'decision' => PostReview::DECISION_APPROVED,
            'decided_at' => now(),
        ]);
    }

    public function changesRequested(): static
    {
        return $this->state(fn () => [
            'decision' => PostReview::DECISION_CHANGES_REQUESTED,
            'decided_at' => now(),
        ]);
    }

    public function publishNow(): static
    {
        return $this->state(fn () => [
            'publish_now' => true,
            'scheduled_at' => null,
        ]);
    }
}
