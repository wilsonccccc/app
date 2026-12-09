<?php

namespace Database\Factories;

use App\Enums\InboxCommentStatus;
use App\Models\Account;
use App\Models\InboxComment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\InboxComment>
 */
class InboxCommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => InboxCommentStatus::Open,
            'account_id' => Account::factory()->threads(),
            'post_id' => null,
            'remote_comment_id' => (string) fake()->unique()->numberBetween(1_000_000, 9_999_999_999),
            'remote_parent_id' => null,
            // Defaults derived in configure() so they track an overridden id.
            'thread_root_remote_id' => null,
            'remote_post_id' => (string) fake()->numberBetween(1_000_000, 9_999_999_999),
            'remote_author_id' => (string) fake()->numberBetween(1_000_000, 9_999_999_999),
            'author_username' => fake()->userName(),
            'author_name' => fake()->name(),
            'author_avatar' => fake()->imageUrl(100, 100),
            'content' => fake()->sentence(),
            'permalink' => fake()->url(),
            'is_owned_by_me' => false,
            'remote_created_at' => now(),
            'latest_activity_at' => null,
            'removed_at' => null,
            'metadata' => null,
        ];
    }

    /**
     * A standalone comment is its own conversation root, and its activity time is
     * just its creation time — unless a state set either explicitly.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (InboxComment $comment) {
            if ($comment->thread_root_remote_id === null) {
                $comment->thread_root_remote_id = $comment->remote_comment_id;
            }

            if ($comment->latest_activity_at === null) {
                $comment->latest_activity_at = $comment->remote_created_at;
            }
        });
    }

    public function ownedByMe(): static
    {
        return $this->state(fn () => ['is_owned_by_me' => true]);
    }

    /**
     * Place this comment inside an existing conversation, replying to $parentRemoteId
     * (defaults to the root) and inheriting the given thread root.
     */
    public function inThread(string $rootRemoteId, ?string $parentRemoteId = null): static
    {
        return $this->state(fn () => [
            'thread_root_remote_id' => $rootRemoteId,
            'remote_parent_id' => $parentRemoteId ?? $rootRemoteId,
        ]);
    }
}
