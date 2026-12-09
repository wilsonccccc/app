<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What we know about the OAuth scopes behind this account's token.
     *
     * Deliberately nullable and deliberately tri-state. `granted` holds the
     * affirmative list a platform reported; `denied` holds scopes a live call
     * was refused for. A null column — or a null `granted` with nothing in
     * `denied` — means **unknown**, which is not the same as missing and must
     * never be rendered as one.
     *
     * Existing rows are left null on purpose. Every account connected before
     * this migration has an unknown scope set, and inventing one would be a
     * guess: `accounts:sync-scopes` fills in Instagram and Facebook by asking
     * the platform, and Threads stays unknown forever because its token
     * exchange returns only access_token + user_id and it exposes no
     * /me/permissions equivalent.
     */
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->json('scope_state')->nullable()->after('analytics_metric_health');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('scope_state');
        });
    }
};
