<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('inbound_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('platform');
            $table->string('kind');
            $table->unsignedSmallInteger('events_count')->default(0);
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['platform', 'created_at']);
            $table->index(['kind', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inbound_webhook_events');
    }
};
