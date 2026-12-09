<?php

namespace App\Enums;

/**
 * What we know about one OAuth scope on one account.
 *
 * Three states, not two. `Unknown` is the honest answer for a platform that
 * never reports its grants (Threads) and for every account connected before we
 * started recording — and it must not be treated as `Denied`, or the UI tells
 * people to reconnect accounts that are working perfectly well.
 */
enum ScopeGrant: string
{
    case Granted = 'granted';
    case Denied = 'denied';
    case Unknown = 'unknown';

    /**
     * Whether this state is firm enough to gate a feature on.
     *
     * Only `Denied` is: it means a live call came back refused, or the platform
     * itself listed what was granted and this was not in it.
     */
    public function blocksUse(): bool
    {
        return $this === self::Denied;
    }
}
