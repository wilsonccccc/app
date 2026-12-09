<?php

namespace Database\Factories;

use App\Enums\InboundWebhookEventKind;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\InboundWebhookEvent>
 */
class InboundWebhookEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'platform' => fake()->randomElement(['threads', 'instagram', 'facebook']),
            'kind' => InboundWebhookEventKind::Received,
            'events_count' => 1,
            'payload' => ['values' => []],
        ];
    }
}
