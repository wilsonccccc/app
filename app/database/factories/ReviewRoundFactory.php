<?php

namespace Database\Factories;

use App\Models\PostReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ReviewRound>
 */
class ReviewRoundFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_review_id' => PostReview::factory(),
            'requested_by_user_id' => User::factory(),
            'requested_at' => now()->subDay(),
            'decided_by_user_id' => User::factory(),
            'decision' => PostReview::DECISION_CHANGES_REQUESTED,
            'decided_at' => now()->subDay()->addHour(),
            'publish_now' => false,
            'scheduled_at' => now()->addDay(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'decision' => PostReview::DECISION_APPROVED,
        ]);
    }
}
