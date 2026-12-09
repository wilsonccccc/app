<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The onboarding survey is gone, and with it the only writer of onboarded_at
 * besides signup. Accounts that left mid-survey would otherwise never get the
 * welcome guide or the suspended-membership redirect, both of which read it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereNull('onboarded_at')
            ->update(['onboarded_at' => DB::raw('created_at')]);
    }

    /**
     * Backfilled rows cannot be told apart from real completions.
     */
    public function down(): void {}
};
