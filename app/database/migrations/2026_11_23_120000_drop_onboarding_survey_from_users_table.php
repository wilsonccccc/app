<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The onboarding survey is gone from the product and from the backoffice, so
 * its answers have no reader left. Rolling back restores an empty column, not
 * the answers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('onboarding_survey');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->jsonb('onboarding_survey')->nullable();
        });
    }
};
