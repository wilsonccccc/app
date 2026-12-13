<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The stamp belonged to users:prune-inactive, which no longer exists. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['inactivity_warned_at']);
            $table->dropColumn('inactivity_warned_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('inactivity_warned_at')->nullable()->index()->after('last_activity_at');
        });
    }
};
