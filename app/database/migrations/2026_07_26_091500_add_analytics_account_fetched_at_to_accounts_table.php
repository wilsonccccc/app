<?php

use App\Models\Account;
use App\Models\MetricSnapshot;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One stamp cannot answer for two scopes.
     *
     * `FetchPostAnalytics` records a collection twice per run — once for the
     * account snapshot it takes first, once for the post insights it fetches
     * afterwards — and both wrote the single `analytics_fetched_at`. So a run
     * whose follower count came back while every per-post insights call failed
     * still stamped the account as freshly collected: drivers swallow those
     * failures and answer with an empty array, the post-scope stamp was
     * correctly skipped, and the report read "Synced just now" over views,
     * likes and replies all served as measured zeros.
     *
     * `analytics_fetched_at` keeps its name and now means the post scope alone,
     * which is what all but a handful of declared metrics are; this column is
     * the same fact for the account scope. `CollectionStatus` asks whichever
     * one matches the metric it is answering for, and treats the account as
     * having collected when either is set — an account whose posts have all
     * aged out of the 90-day window still snapshots its follower count every
     * four hours, and that is a collection.
     *
     * The schema change and nothing else. Laravel wraps up() in a transaction
     * wherever the grammar supports one, and Postgres holds the ACCESS
     * EXCLUSIVE lock this ALTER TABLE takes on `accounts` until that
     * transaction commits. The backfill below used to run inside it, one
     * account at a time, so every reader of the table — space resolution on
     * each authenticated request, the publish queue, `FetchPostAnalytics` —
     * queued behind the whole loop for the length of a deploy. It now runs
     * from the migration that follows this one, once the lock is gone.
     */
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->timestamp('analytics_account_fetched_at')->nullable()->after('analytics_fetched_at');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('analytics_account_fetched_at');
        });
    }

    /**
     * Give every account that has already snapshotted itself an account-scope
     * stamp, from the same kind of evidence the post-scope backfill used.
     *
     * Splitting the stamp without a backfill would put every account that
     * collects follower counts today into "never collected" at the account
     * scope until its next successful run, which blanks the audience metrics
     * in the catalogue behind a warning about a permission nothing is missing.
     *
     * The evidence is narrower than the post-scope backfill's on purpose: a
     * metric snapshot filed against the account itself exists only because a
     * run brought account metrics back, so it is the one fact that speaks for
     * this scope. Accounts with none stay null, because they genuinely never
     * collected at this scope — a post analytics blob says nothing about it.
     *
     * Public so the migration that follows this one can run it once the ALTER
     * TABLE above has committed, and so it can be exercised without re-running
     * the schema change, as the post-scope stamp's own backfill already is.
     *
     * The evidence is gathered a chunk at a time rather than an account at a
     * time. The loop this replaces asked one question per account and wrote one
     * row per account — 601 statements for 300 accounts — which is what made
     * running it inside the schema change so expensive. Nothing here depends on
     * having run before: an interrupted backfill is simply started again, and
     * accounts already stamped are never looked at.
     */
    public function backfillAccountFetchedAt(): void
    {
        Account::query()
            ->whereNull('analytics_account_fetched_at')
            ->select(['id'])
            ->chunkById(500, function (Collection $accounts): void {
                foreach ($this->stampsByAccount($accounts->modelKeys()) as $collectedAt => $ids) {
                    /**
                     * A backfill is not something the user did to the account:
                     * writing through the underlying query keeps `updated_at`
                     * and the disconnect-notification hook out of it, which is
                     * what the quiet save this replaces was for, and it writes
                     * a whole cohort in one statement rather than one row at a
                     * time.
                     */
                    Account::query()
                        ->whereKey($ids)
                        ->toBase()
                        ->update(['analytics_account_fetched_at' => $collectedAt]);
                }
            });
    }

    /**
     * One chunk's accounts, grouped by the stamp they earn, so a cohort
     * snapshotted by the same run is written in a single statement.
     *
     * Accounts with no snapshot of their own are left out entirely, because
     * they genuinely never collected at this scope.
     *
     * @param  list<int>  $ids
     * @return array<string, list<int>>
     */
    private function stampsByAccount(array $ids): array
    {
        $batches = [];

        foreach ($this->lastSnapshotDates($ids) as $id => $date) {
            $batches[Carbon::parse($date)->startOfDay()->toDateTimeString()][] = $id;
        }

        return $batches;
    }

    /**
     * The last day each account filed a snapshot against itself, in one grouped
     * query for the whole chunk.
     *
     * Only the account's own snapshots count: one exists per day only because a
     * run brought account metrics back, so it is the single fact that speaks
     * for this scope. The date is taken as midnight of that day rather than
     * rounded up, so the stamp is never newer than what actually happened.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function lastSnapshotDates(array $ids): array
    {
        return MetricSnapshot::query()
            ->where('subject_type', (new Account)->getMorphClass())
            ->whereIn('subject_id', $ids)
            ->selectRaw('subject_id as account_id, MAX(metric_snapshots.date) as collected_on')
            ->groupBy('subject_id')
            ->pluck('collected_on', 'account_id')
            ->all();
    }
};
