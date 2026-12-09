<?php

namespace App\Policies;

use App\Models\SharedReport;
use App\Models\Space;
use App\Models\User;

/**
 * Who may hand a space's numbers to someone outside it.
 *
 * Ownership-only, throughout. A shared report is an unauthenticated view of
 * everything the space measures, so the decision to publish one belongs to
 * whoever is accountable for the space rather than to anyone who can draft a
 * post — and a read-only client sitting in the space must not be able to
 * re-publish their own report to a third party. `create` also gates whether the
 * share panel appears on the analytics page at all, which is why there is no
 * separate, laxer read ability: seeing the list of live links is the same
 * disclosure as being able to make one.
 */
class SharedReportPolicy
{
    public function create(User $user, Space $space): bool
    {
        return $space->isAccessibleBy($user) && $space->isOwnedBy($user);
    }

    public function update(User $user, SharedReport $report): bool
    {
        return $report->space->isAccessibleBy($user) && $report->space->isOwnedBy($user);
    }

    public function delete(User $user, SharedReport $report): bool
    {
        return $report->space->isAccessibleBy($user) && $report->space->isOwnedBy($user);
    }
}
