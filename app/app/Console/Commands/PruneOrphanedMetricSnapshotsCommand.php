<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Models\MetricSnapshot;
use App\Models\Post;
use Illuminate\Console\Command;

class PruneOrphanedMetricSnapshotsCommand extends Command
{
    protected $signature = 'analytics:prune-snapshots';

    protected $description = 'Delete metric snapshots whose subject post or account no longer exists';

    /**
     * Database triggers delete snapshots with their subject; this backstop
     * catches a job (FetchPostAnalytics) writing one for a subject deleted
     * while it waited on the platform.
     */
    public function handle(): int
    {
        $posts = MetricSnapshot::query()
            ->where('subject_type', Post::class)
            ->whereNotExists(fn ($query) => $query
                ->from('posts')
                ->whereColumn('posts.id', 'metric_snapshots.subject_id'))
            ->delete();

        $accounts = MetricSnapshot::query()
            ->where('subject_type', Account::class)
            ->whereNotExists(fn ($query) => $query
                ->from('accounts')
                ->whereColumn('accounts.id', 'metric_snapshots.subject_id'))
            ->delete();

        $this->info("Pruned {$posts} post and {$accounts} account orphaned snapshot(s).");

        return self::SUCCESS;
    }
}
