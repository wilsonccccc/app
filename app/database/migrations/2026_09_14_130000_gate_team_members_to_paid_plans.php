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
        Schema::table('organization_members', function (Blueprint $table) {
            $table->timestamp('free_plan_grandfathered_at')->nullable()->after('joined_at');
            $table->timestamp('quota_suspended_at')->nullable()->after('free_plan_grandfathered_at');
            $table->index('quota_suspended_at');
        });

        /**
         * This is the one-time rollout snapshot. Existing members of owners
         * who are genuinely on Free keep working while the organization stays
         * continuously Free. A valid subscription includes active trials,
         * past-due subscriptions while Stripe retries, and a cancelled
         * subscription whose paid grace period has not ended yet.
         *
         * The stamp is intentionally absent for paid and gifted owners. When
         * either entitlement later ends, every non-owner membership is treated
         * like an ordinary paid seat and suspended.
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

        DB::table('organization_members')
            ->whereIn('organization_id', function ($query) use ($validSubscription) {
                $query->select('organizations.id')
                    ->from('organizations')
                    ->join('users', 'users.id', '=', 'organizations.user_id')
                    ->where('users.is_gifted', false)
                    ->whereNotExists($validSubscription);
            })
            ->update(['free_plan_grandfathered_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('organization_members', function (Blueprint $table) {
            $table->dropIndex(['quota_suspended_at']);
            $table->dropColumn(['free_plan_grandfathered_at', 'quota_suspended_at']);
        });
    }
};
