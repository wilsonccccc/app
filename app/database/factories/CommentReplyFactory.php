<?php

namespace Database\Factories;

use App\Enums\CommentReplyStatus;
use App\Models\Account;
use App\Models\InboxComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\CommentReply>
 */
class CommentReplyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => CommentReplyStatus::Draft,
            'inbox_comment_id' => InboxComment::factory(),
            'account_id' => Account::factory()->threads(),
            'user_id' => User::factory(),
            'content' => fake()->sentence(),
            'reply_to_remote_id' => (string) fake()->numberBetween(1_000_000, 9_999_999_999),
            'published_at' => null,
            'metadata' => null,
        ];
    }
}
