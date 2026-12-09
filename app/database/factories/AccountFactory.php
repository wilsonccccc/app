<?php

namespace Database\Factories;

use App\Models\Space;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Account>
 */
class AccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sid' => fake()->uuid(),
            // Generic fixtures must not randomly opt into platforms that require media or metadata.
            'social' => 'threads',
            'display_name' => fake()->name(),
            'handler' => fake()->userName(),
            'avatar' => fake()->imageUrl(100, 100),
            'is_active' => true,
            'space_id' => Space::factory(),
        ];
    }

    public function threads(): static
    {
        return $this->state(fn () => [
            'social' => 'threads',
            'session' => json_encode([
                'access_token' => 'fake-token',
                'expires_at' => now()->addDays(30)->toIso8601String(),
            ]),
        ]);
    }

    public function tiktok(): static
    {
        return $this->state(fn () => [
            'social' => 'tiktok',
            'session' => json_encode([
                'access_token' => 'fake-tiktok-token',
                'expires_at' => now()->addDays(30)->toIso8601String(),
                'refresh_token' => 'fake-refresh-token',
            ]),
        ]);
    }

    public function instagram(): static
    {
        return $this->state(fn () => [
            'social' => 'instagram',
            'session' => json_encode([
                'access_token' => 'fake-instagram-token',
                'expires_at' => now()->addDays(30)->toIso8601String(),
            ]),
        ]);
    }

    public function facebook(): static
    {
        return $this->state(fn () => [
            'social' => 'facebook',
            'session' => json_encode([
                'access_token' => 'fake-page-token',
            ]),
        ]);
    }

    public function pinterest(): static
    {
        return $this->state(fn () => [
            'social' => 'pinterest',
            'session' => json_encode([
                'access_token' => 'fake-pinterest-token',
                'expires_at' => now()->addDays(30)->toIso8601String(),
                'refresh_token' => 'fake-pinterest-refresh',
            ]),
        ]);
    }

    public function linkedin(): static
    {
        return $this->state(fn () => [
            'social' => 'linkedin',
            'sid' => 'urn:li:person:'.fake()->bothify('?????????'),
            'session' => json_encode([
                'access_token' => 'fake-linkedin-token',
                'expires_at' => now()->addDays(60)->toIso8601String(),
                'refresh_token' => 'fake-linkedin-refresh',
            ]),
        ]);
    }

    public function linkedinOrganization(): static
    {
        return $this->state(fn () => [
            'social' => 'linkedin',
            'sid' => 'urn:li:organization:'.fake()->numberBetween(1_000_000, 9_999_999),
            'session' => json_encode([
                'access_token' => 'fake-linkedin-token',
                'expires_at' => now()->addDays(60)->toIso8601String(),
                'refresh_token' => 'fake-linkedin-refresh',
            ]),
        ]);
    }

    /**
     * A Google access token lives 3599 seconds, so the state expires within the
     * hour — a healthy connection, not one due for renewal.
     *
     * Deliberately outside YouTubeDriver's 900-second refresh window: this is
     * the state every other test wants, and a factory that renewed on touch
     * would fire an HTTP call from any test that merely owns a channel. A test
     * about the refresh path builds its own session inside the window
     * (tests/Feature/OAuth/RefreshWindowTest.php).
     */
    public function youtube(): static
    {
        return $this->state(fn () => [
            'social' => 'youtube',
            'sid' => 'UC'.fake()->regexify('[A-Za-z0-9_-]{22}'),
            'handler' => fake()->userName(),
            'session' => json_encode([
                'access_token' => 'fake-youtube-token',
                'expires_at' => now()->addHour()->toIso8601String(),
                'refresh_token' => 'fake-youtube-refresh',
            ]),
        ]);
    }

    public function x(): static
    {
        return $this->state(fn () => [
            'social' => 'x',
            'sid' => (string) fake()->numberBetween(1_000_000, 9_999_999_999),
            'session' => json_encode([
                'access_token' => 'fake-x-token',
                'expires_at' => now()->addHours(2)->toIso8601String(),
                'refresh_token' => 'fake-x-refresh',
            ]),
        ]);
    }
}
