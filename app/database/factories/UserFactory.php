<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'onboarded_at' => now(),
            'legacy_free_plan_at' => now(),
        ];
    }

    /**
     * An account created after Free was retired: no subscription means no plan
     * at all, so the paywall applies. The default above is an account that
     * kept the legacy Free plan, which is how most tests expect an
     * unsubscribed user to behave.
     */
    public function withoutPlan(): static
    {
        return $this->state(fn (array $attributes) => [
            'legacy_free_plan_at' => null,
        ]);
    }

    /**
     * Had the free week and let it run out: the cancelled Stripe trial and the
     * once-ever stamp, as the webhook leaves them. Pair with withoutPlan().
     */
    public function trialEnded(): static
    {
        return $this->state(fn (array $attributes) => [
            'trial_started_at' => now()->subDays(10),
        ])->afterCreating(fn (User $user) => $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_trial_'.Str::random(10),
            'stripe_status' => 'canceled',
            'stripe_price' => config('stripe.prices.pro'),
            'quantity' => 1,
            'ends_at' => now()->subDays(3),
            // Older than anything a test creates next, so a later subscription reads as the latest.
            'created_at' => now()->subDays(10),
        ]));
    }

    /**
     * In the middle of the free week, no card yet: a trialing Pro subscription
     * as FreeTrial::start() leaves it. Pair with withoutPlan().
     */
    public function onFreeTrial(): static
    {
        return $this->state(fn (array $attributes) => [
            'trial_started_at' => now()->subDays(2),
        ])->afterCreating(fn (User $user) => $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_trial_'.Str::random(10),
            'stripe_status' => 'trialing',
            'stripe_price' => config('stripe.prices.pro'),
            'quantity' => 1,
            'trial_ends_at' => now()->addDays(5),
        ]));
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function unonboarded(): static
    {
        return $this->state(fn (array $attributes) => [
            'onboarded_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn () => [
            'is_admin' => true,
        ]);
    }

    public function appOwner(): static
    {
        return $this->admin();
    }

    public function google(): static
    {
        return $this->state(fn (array $attributes) => [
            'google_id' => fake()->unique()->numerify('google-######'),
            'password' => null,
        ]);
    }

    public function gifted(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_gifted' => true,
        ]);
    }
}
