<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A single bag for the small per-user flags the product picks up over time —
 * "has seen the welcome guide" being the first — rather than a nullable column
 * per one-shot dialog. Nothing here is ever queried in a hot path or reported
 * on; anything that grows into either earns a column of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->jsonb('metadata')->nullable()->after('onboarding_survey');
        });

        /**
         * Everyone already through onboarding is stamped as having seen the
         * guide. The dialog is the closing beat of signing up, not an
         * announcement: without this it would open in front of every existing
         * account on their next page load, mid-work.
         *
         * Flip this by clearing the key if the video is ever worth showing to
         * the whole base.
         */
        DB::table('users')
            ->whereNotNull('onboarded_at')
            ->update(['metadata' => json_encode(['guide_seen_at' => now()->toISOString()])]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('metadata');
        });
    }
};
