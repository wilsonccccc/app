<?php

namespace Database\Factories;

use App\Enums\MediaType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Media>
 */
class MediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => MediaType::Image,
            'path' => 'images/'.fake()->uuid().'.jpg',
            'mime' => 'image/jpeg',
            'width' => 1920,
            'height' => 1080,
            'size' => fake()->numberBetween(100000, 5000000),
            'alt' => null,
            'disk' => 's3',
            'user_id' => User::factory(),
        ];
    }

    public function video(): static
    {
        return $this->state(fn () => [
            'type' => MediaType::Video,
            'path' => 'videos/'.fake()->uuid().'.mp4',
            'mime' => 'video/mp4',
        ]);
    }

    public function remote(): static
    {
        return $this->state(fn () => [
            'path' => null,
            'width' => null,
            'height' => null,
            'size' => null,
            'metadata' => [
                'source_id' => fake()->uuid(),
                'source_url' => fake()->url(),
            ],
        ]);
    }
}
