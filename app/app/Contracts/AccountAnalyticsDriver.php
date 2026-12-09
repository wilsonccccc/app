<?php

namespace App\Contracts;

use App\Models\Account;

interface AccountAnalyticsDriver
{
    /**
     * Fetch account-level metrics (followers, etc.) as a flat metric map.
     * Implementations must handle their own API failures and return an
     * empty array when metrics are unavailable.
     *
     * @return array<string, int>
     */
    public function fetchAccountMetrics(Account $account): array;
}
