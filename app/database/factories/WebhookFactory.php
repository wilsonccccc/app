<?php

namespace Database\Factories;

use App\Enums\WebhookEvent;
use App\Models\Space;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Webhook>
 */
class WebhookFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'url' => fake()->url(),
            'secret' => Str::random(32),
            'events' => [WebhookEvent::PostPublished->value],
            'is_active' => true,
            'space_id' => Space::factory(),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
        ]);
    }

    public function allEvents(): static
    {
        return $this->state(fn () => [
            'events' => array_column(WebhookEvent::cases(), 'value'),
        ]);
    }
}
