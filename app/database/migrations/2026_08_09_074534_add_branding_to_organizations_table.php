<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The agency-wide brand a shared report is presented under.
     *
     * It lives on the organization rather than the space because the brand on
     * a client report is the agency's, and an agency has one brand across every
     * client space it runs. A per-space override exists for the agencies that
     * present as the client instead.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->jsonb('branding')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('branding');
        });
    }
};
