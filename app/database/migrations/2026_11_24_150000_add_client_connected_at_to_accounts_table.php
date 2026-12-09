<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            // Set when a client connected the account through a ConnectLink, so
            // they — not the agency — hold its login. Cleared when a member
            // reconnects it themselves.
            $table->timestamp('client_connected_at')->nullable()->after('disconnected_at');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('client_connected_at');
        });
    }
};
