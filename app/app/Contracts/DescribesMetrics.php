<?php

namespace App\Contracts;

use App\Models\Account;
use App\Services\Analytics\Metrics\MetricSet;

interface DescribesMetrics
{
    /**
     * Everything this driver reports for the given account, in display order.
     *
     * Declared on the driver rather than in a central registry because the
     * driver is where the raw platform field names are already named, and
     * because account-dependent sets — LinkedIn organizations versus member
     * profiles — resolve on a branch the driver already has.
     */
    public function metricSet(Account $account): MetricSet;
}
