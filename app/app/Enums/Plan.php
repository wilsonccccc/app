<?php

namespace App\Enums;

enum Plan: string
{
    /**
     * Retired: only accounts that had no subscription when it was withdrawn
     * still hold it. See User::hasLegacyFreePlan().
     */
    case Free = 'free';
    case Pro = 'pro';
    case Business = 'business';
    case Scale = 'scale';

    /** No subscription and no legacy Free plan: nothing can be connected or published. */
    case None = 'none';

    public function accountLimit(): int
    {
        return match ($this) {
            self::None => 0,
            self::Free => 2,
            self::Pro => 10,
            self::Business => 100,
            self::Scale => 300,
        };
    }

    public function monthlyPriceCents(): int
    {
        return match ($this) {
            self::None, self::Free => 0,
            self::Pro => 1900,
            self::Business => 7900,
            self::Scale => 17900,
        };
    }

    public function monthlyPostLimit(): ?int
    {
        return match ($this) {
            self::None => 0,
            self::Free => 15,
            default => null,
        };
    }

    /** The total active organization size, including its owner. */
    public function teamMemberLimit(): ?int
    {
        return match ($this) {
            self::None, self::Free => 1,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::None => 'No plan',
            self::Free => 'Free',
            self::Pro => 'Pro',
            self::Business => 'Business',
            self::Scale => 'Scale',
        };
    }

    public function priceId(): ?string
    {
        if (! $this->isPaid()) {
            return null;
        }

        return config('stripe.prices.'.$this->value);
    }

    public function isPaid(): bool
    {
        return $this !== self::Free && $this !== self::None;
    }

    public function offersTrial(): bool
    {
        return $this === self::Pro;
    }

    public static function fromStripePrice(?string $stripePriceId): self
    {
        if (! $stripePriceId) {
            return self::Free;
        }

        foreach (self::cases() as $plan) {
            if (! $plan->isPaid()) {
                continue;
            }

            if ($plan->priceId() === $stripePriceId) {
                return $plan;
            }
        }

        return self::Free;
    }

    /**
     * Every plan an account can hold. None is left out: it is the absence of
     * a plan, not a tier to compare or pick.
     *
     * @return array<int, array{key: string, label: string, account_limit: int, monthly_price_cents: int, monthly_post_limit: ?int, team_member_limit: ?int, trial_available: bool}>
     */
    public static function catalog(): array
    {
        return array_map(fn (self $plan) => [
            'key' => $plan->value,
            'label' => $plan->label(),
            'account_limit' => $plan->accountLimit(),
            'monthly_price_cents' => $plan->monthlyPriceCents(),
            'monthly_post_limit' => $plan->monthlyPostLimit(),
            'team_member_limit' => $plan->teamMemberLimit(),
            'trial_available' => $plan->offersTrial(),
        ], array_values(array_filter(self::cases(), fn (self $plan) => $plan !== self::None)));
    }
}
