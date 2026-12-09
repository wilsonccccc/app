<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cashier's stock table has no foreign key, so deleting a subscription
     * left its items behind. Clear the existing orphans, then let the
     * database delete items with their subscription.
     */
    public function up(): void
    {
        DB::table('subscription_items')
            ->whereNotExists(fn ($query) => $query
                ->from('subscriptions')
                ->whereColumn('subscriptions.id', 'subscription_items.subscription_id'))
            ->delete();

        Schema::table('subscription_items', function (Blueprint $table) {
            $table->foreign('subscription_id')->references('id')->on('subscriptions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_items', function (Blueprint $table) {
            $table->dropForeign(['subscription_id']);
        });
    }
};
