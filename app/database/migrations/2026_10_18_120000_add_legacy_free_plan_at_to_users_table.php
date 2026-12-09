<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Cashier\Cashier;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('legacy_free_plan_at')->nullable()->after('trial_started_at');
        });

        /**
         * The one-time snapshot of who keeps the retired Free plan: every user
         * without a valid subscription today. A valid subscription includes
         * active trials, past-due subscriptions while Stripe retries, and a
         * cancelled subscription whose paid grace period has not ended yet, so
         * none of those customers are stamped and their plan ends without a
         * Free fallback.
         *
         * Gifted users are stamped when they hold no subscription, so removing
         * a gift later returns them to Free exactly as it did before.
         */
        $subscriptionModel = Cashier::$subscriptionModel;
        $validSubscription = $subscriptionModel::query()
            ->selectRaw('1')
            ->whereColumn('subscriptions.user_id', 'users.id')
            ->where('subscriptions.type', 'default')
            ->where('subscriptions.id', $subscriptionModel::query()
                ->select('id')
                ->whereColumn('subscriptions.user_id', 'users.id')
                ->where('subscriptions.type', 'default')
                ->latest()
                ->limit(1))
            ->where(function (Builder $query) {
                /** Exactly the predicate behind User::onPaidPlan() / Cashier::valid(). */
                $query->active()
                    ->orWhere(fn (Builder $query) => $query->onTrial())
                    ->orWhere(fn (Builder $query) => $query->onGracePeriod());
            });

        DB::table('users')
            ->whereNotExists($validSubscription)
            ->update(['legacy_free_plan_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('legacy_free_plan_at');
        });
    }
};
