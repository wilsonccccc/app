<?php

namespace Database\Factories;

use App\Enums\MediaUploadSessionStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MediaUploadSession>
 */
class MediaUploadSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => MediaUploadSessionStatus::Pending,
            'items' => [],
            'expires_at' => now()->addHour(),
            'completed_at' => null,
        ];
    }

    public function completed(): self
    {
        return $this->state(fn () => [
            'status' => MediaUploadSessionStatus::Completed,
            'completed_at' => now(),
        ]);
    }

    public function expired(): self
    {
        return $this->state(fn () => [
            'expires_at' => now()->subMinute(),
        ]);
    }
}
