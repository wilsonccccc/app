<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks an account switched off by enforcement rather than by its owner.
 *
 * Parking a lapsed plan's excess accounts writes `is_active = false`, which the
 * composer and the bio page already honour — but the roster lets the owner
 * write that same flag by hand, and the two cases must not be confused. Only a
 * system park carries this stamp, so a resubscribe can restore exactly what the
 * lapse took away and leave every account the owner switched off alone.
 *
 * No backfill: nothing writes `is_active = false` today, so nothing is parked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->timestamp('quota_parked_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('quota_parked_at');
        });
    }
};
