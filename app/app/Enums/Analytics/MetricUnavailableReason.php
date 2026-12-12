<?php

namespace App\Enums\Analytics;

/**
 * Why a metric has no trustworthy value. Every case is recorded by the driver
 * at the point it discovers the problem, never inferred later from a missing
 * key — an absent key and an uncollectable one look identical on disk.
 */
enum MetricUnavailableReason: string
{
    /** The token predates the scope this metric needs; a reconnect fixes it. */
    case PermissionMissing = 'permission_missing';

    /** The platform removed the metric; nothing the user can do. */
    case MetricDeprecated = 'metric_deprecated';

    /** The whole social is switched off: its OAuth keys are not set (OAuthManager::isEnabled). */
    case SocialDisabled = 'social_disabled';

    /**
     * This account does not report it, and no permission would change that:
     * LinkedIn member follower counts, an X plan that omits the field, or a
     * Facebook Page whose posts Meta describes without the metric at all.
     */
    case NotSupported = 'not_supported';

    /** Declared and permitted, but nothing has been collected yet. */
    case NotCollectedYet = 'not_collected_yet';

    /**
     * The user-facing next step, or null when there is nothing to do.
     */
    public function remedy(): ?string
    {
        return match ($this) {
            self::PermissionMissing => 'reconnect',
            self::NotCollectedYet => 'wait',
            self::MetricDeprecated, self::SocialDisabled, self::NotSupported => null,
        };
    }
}
