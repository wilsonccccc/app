<?php

namespace App\Contracts;

use App\Models\Account;
use Illuminate\Support\Collection;

interface AnalyticsDriver
{
    /**
     * @return array<int, array<string, int>>
     */
    public function fetch(Account $account, Collection $posts): array;
}
