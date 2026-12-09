<?php

namespace Database\Factories;

use App\Enums\ReportRangeMode;
use App\Models\Space;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SharedReport>
 */
class SharedReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'space_id' => Space::factory(),
            'title' => fake()->words(3, true),
            'account_ids' => null,
            'range_mode' => ReportRangeMode::Rolling,
            'rolling_days' => 30,
        ];
    }

    public function fixed(string $from, string $to): static
    {
        return $this->state(fn (): array => [
            'range_mode' => ReportRangeMode::Fixed,
            'rolling_days' => null,
            'starts_on' => $from,
            'ends_on' => $to,
        ]);
    }
}
