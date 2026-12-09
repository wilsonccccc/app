<?php

namespace Database\Factories;

use App\Models\PostReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ReviewComment>
 */
class ReviewCommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_review_id' => PostReview::factory(),
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
