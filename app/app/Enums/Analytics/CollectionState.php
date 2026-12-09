<?php

namespace App\Enums\Analytics;

/**
 * Why an account's analytics look the way they do, so an empty page can always
 * say which kind of empty it is.
 *
 * Deliberately excludes "no posts in this range": that is a fact about the
 * range the user picked, not about collection, and conflating the two is how a
 * healthy account with a quiet week ends up looking broken.
 */
enum CollectionState: string
{
    /** Collecting normally. */
    case Ok = 'ok';

    /** At least one declared metric is currently uncollectable for this account. */
    case Partial = 'partial';

    /** No analytics driver exists for this social. */
    case Unsupported = 'unsupported';

    /** Collection is switched off for the whole social; stored values are frozen. */
    case Paused = 'paused';

    /** The account needs reconnecting before anything can be collected. */
    case Disconnected = 'disconnected';

    /** Supported and connected, but nothing has come back yet. */
    case NeverCollected = 'never_collected';

    /**
     * The next step this state alone justifies, or null when it justifies none.
     *
     * Partial is deliberately null: its remedy depends on why the metrics are
     * missing, not on the state — a metric the platform removed cannot be
     * reconnected back into existence — so CollectionStatus reads it off the
     * recorded flags and is the single source of truth for it.
     *
     * NeverCollected answers "wait" only as a floor. An account can have
     * collected nothing precisely because something is flagged on every metric
     * it declares, and a flag that names a fixable cause outranks this: waiting
     * for a sync that has already failed the same way is not a next step.
     */
    public function remedy(): ?string
    {
        return match ($this) {
            self::Disconnected => 'reconnect',
            self::NeverCollected => 'wait',
            self::Ok, self::Partial, self::Paused, self::Unsupported => null,
        };
    }
}
