<?php

namespace App\Features\Concerns;

use App\Models\User;
use Laravel\Pennant\Feature;

/**
 * A flag that is given to people one at a time, with one switch that gives it
 * to everybody.
 *
 * The switch is the flag's own value for "nobody in particular", which Pennant
 * stores like any other.
 */
trait OpensToEveryone
{
    /**
     * Pennant stores the first answer it gets for a person and never asks
     * again, so by the time the switch is flipped most people have a stored
     * "off". This runs on every check and ahead of what is stored, which is
     * what lets the switch reach them. With the switch off it steps aside and
     * each person's own value decides.
     */
    public function before(?User $user): ?bool
    {
        // The switch itself is read with no user, and must not ask itself.
        if ($user === null) {
            return null;
        }

        return Feature::for(null)->active(static::class) ? true : null;
    }

    public function resolve(?User $user): bool
    {
        return false;
    }
}
