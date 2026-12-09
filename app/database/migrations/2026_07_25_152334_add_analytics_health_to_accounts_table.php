<?php

use App\Models\Account;
use App\Models\MetricSnapshot;
use App\Models\Post;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two facts the analytics layer previously had to guess at.
     *
     * `analytics_metric_health` records why a metric could not be collected,
     * written by the driver at the moment it finds out. Inferring it later is
     * impossible: a metric the platform refused and a metric that was
     * genuinely zero are the same absence once stored, which is how a Facebook
     * Page with a token predating pages_read_user_content came to report a
     * confident engagement rate built from reactions alone.
     *
     * `analytics_fetched_at` is the per-account moment collection last
     * succeeded. The existing `analytics:last_fetched_at` cache key is written
     * once per run, application-wide, at dispatch time — before any job has
     * executed — so it is neither per-account nor evidence that anything
     * worked.
     *
     * The schema change and nothing else. Laravel wraps up() in a transaction
     * wherever the grammar supports one, and Postgres keeps the ACCESS
     * EXCLUSIVE lock this ALTER TABLE takes until that transaction commits. The
     * backfill below used to run inside it, one account at a time, so every
     * request that so much as resolved a space queued behind the whole loop for
     * the length of a deploy. It now runs from the migration that follows this
     * one, once the lock is gone.
     */
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->json('analytics_metric_health')->nullable()->after('disconnected_at');
            $table->timestamp('analytics_fetched_at')->nullable()->after('analytics_metric_health');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['analytics_metric_health', 'analytics_fetched_at']);
        });
    }

    /**
     * Give every account that has already collected something a stamp, from
     * the evidence on disk.
     *
     * A null stamp means "never collected", which blanks every KPI, every
     * series point and every top-post total behind a banner. Shipping the
     * column empty would put every existing account into that state until its
     * next successful fetch — up to a full four-hour cadence, and permanently
     * for an account whose job returns early — so years of collected analytics
     * would read as an em-dash.
     *
     * Public so the migration that follows this one can run it once the ALTER
     * TABLE above has committed, and so it can be exercised against
     * pre-migration-shaped data without re-running the schema change.
     *
     * The evidence is gathered a chunk at a time rather than an account at a
     * time. The loop this replaces asked two questions per account and wrote
     * one row per account — 602 statements for 300 accounts — which is what
     * made running it inside the schema change so expensive. Nothing here
     * depends on having run before: an interrupted backfill is simply started
     * again, and accounts already stamped are never looked at.
     */
    public function backfillFetchedAt(): void
    {
        Account::query()
            ->whereNull('analytics_fetched_at')
            ->select(['id'])
            ->chunkById(500, function (Collection $accounts): void {
                foreach ($this->stampsByAccount($accounts->modelKeys()) as $collectedAt => $ids) {
                    /**
                     * A backfill is not something the user did to the account:
                     * writing through the underlying query keeps `updated_at`
                     * and the disconnect-notification hook out of it.
                     */
                    Account::query()
                        ->whereKey($ids)
                        ->toBase()
                        ->update(['analytics_fetched_at' => $collectedAt]);
                }
            });
    }

    /**
     * One chunk's accounts, grouped by the stamp they earn, so a cohort
     * collected by the same run is written in a single statement.
     *
     * Accounts with neither snapshots nor a written analytics blob are left
     * out entirely, because they genuinely never collected.
     *
     * @param  list<int>  $ids
     * @return array<string, list<int>>
     */
    private function stampsByAccount(array $ids): array
    {
        $snapshots = $this->lastSnapshotDates($ids);
        $written = $this->lastAnalyticsWrites(array_values(array_diff($ids, array_keys($snapshots))));

        $batches = [];

        foreach ($ids as $id) {
            $collectedAt = match (true) {
                isset($snapshots[$id]) => Carbon::parse($snapshots[$id])->startOfDay(),
                isset($written[$id]) => Carbon::parse($written[$id]),
                default => null,
            };

            if ($collectedAt === null) {
                continue;
            }

            $batches[$collectedAt->toDateTimeString()][] = $id;
        }

        return $batches;
    }

    /**
     * The most honest evidence that collection ran.
     *
     * A snapshot row exists per subject per day only because a run came back
     * with something, for the account itself and for each of its posts, so
     * both are asked and the later day wins. The date is taken as midnight of
     * that day rather than rounded up, so the stamp is never newer than what
     * actually happened.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function lastSnapshotDates(array $ids): array
    {
        $dates = MetricSnapshot::query()
            ->where('subject_type', (new Account)->getMorphClass())
            ->whereIn('subject_id', $ids)
            ->selectRaw('subject_id as account_id, MAX(metric_snapshots.date) as collected_on')
            ->groupBy('subject_id')
            ->pluck('collected_on', 'account_id')
            ->all();

        $posts = MetricSnapshot::query()
            ->join('posts', 'posts.id', '=', 'metric_snapshots.subject_id')
            ->where('metric_snapshots.subject_type', (new Post)->getMorphClass())
            ->whereIn('posts.account_id', $ids)
            ->selectRaw('posts.account_id as account_id, MAX(metric_snapshots.date) as collected_on')
            ->groupBy('posts.account_id')
            ->pluck('collected_on', 'account_id');

        foreach ($posts as $id => $date) {
            if (! isset($dates[$id]) || $dates[$id] < $date) {
                $dates[$id] = $date;
            }
        }

        return $dates;
    }

    /**
     * The fallback for the accounts the snapshots said nothing about: the last
     * time one of their posts had an analytics blob written.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function lastAnalyticsWrites(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Post::query()
            ->whereIn('account_id', $ids)
            ->whereNotNull('analytics')
            ->selectRaw('account_id, MAX(updated_at) as written_at')
            ->groupBy('account_id')
            ->pluck('written_at', 'account_id')
            ->all();
    }
};
