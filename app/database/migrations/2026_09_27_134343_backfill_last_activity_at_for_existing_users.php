<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereNull('last_activity_at')
            ->update(['last_activity_at' => now()]);
    }

    /**
     * Observed activity cannot be distinguished from the rollout baseline, so
     * clearing these timestamps on rollback would discard real usage.
     */
    public function down(): void {}
};
