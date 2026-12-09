<?php

namespace App\Services\Analytics\Metrics;

/**
 * A derived percentage, stated as its two operands rather than a bare number.
 *
 * The denominator is named on purpose: an engagement rate over impressions and
 * one over unique reach are different quantities that were previously both
 * shipped as "Engagement Rate", which is why they read far below published
 * benchmarks without any explanation on the page.
 */
class RateDefinition
{
    /**
     * Numerator sentinel for the set's interaction total, which is a derived
     * figure rather than a stored key — most platforms publish no total of
     * their own, so it is summed from the components named on the set's
     * InteractionsDefinition.
     */
    public const INTERACTIONS = 'interactions';

    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $definition,
        public readonly string $numeratorKey,
        public readonly string $denominatorKey,
    ) {}

    public function numeratorIsInteractions(): bool
    {
        return $this->numeratorKey === self::INTERACTIONS;
    }
}
