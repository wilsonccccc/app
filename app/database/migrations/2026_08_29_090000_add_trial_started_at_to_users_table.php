<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The latch behind "one trial ever". Set once, when a checkout actually
 * converts, and never cleared — which is why it is a column of our own rather
 * than a read of the two trial dates that already exist. Both of those are
 * erased by the normal lifecycle: Cashier nulls `users.trial_ends_at` in the
 * very handler that creates the subscription, and cancelling calls
 * `skipTrial()`, which nulls `subscriptions.trial_ends_at`. A history marker
 * that the act of churning wipes is exactly the one a churned customer would
 * come back through.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('trial_started_at')->nullable()->after('trial_ends_at');
        });

        /**
         * Expected to touch zero rows — no trial has ever been offered — but it
         * means eligibility can be answered from the users row alone from the
         * first deploy, instead of the column having a blind spot that a second
         * query over `subscriptions` would forever have to cover.
         *
         * The earliest recorded trial end stands in for the start: it is the
         * only trial date any surviving subscription row carries, and the latch
         * only cares that the timestamp exists.
         */
        DB::table('subscriptions')
            ->whereNotNull('trial_ends_at')
            ->groupBy('user_id')
            ->selectRaw('user_id, min(trial_ends_at) as started_at')
            ->get()
            ->each(fn ($row) => DB::table('users')
                ->where('id', $row->user_id)
                ->update(['trial_started_at' => $row->started_at]));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('trial_started_at');
        });
    }
};
