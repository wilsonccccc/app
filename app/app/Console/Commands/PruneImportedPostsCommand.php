<?php

namespace App\Console\Commands;

use App\Models\Post;
use Illuminate\Console\Command;

class PruneImportedPostsCommand extends Command
{
    protected $signature = 'posts:prune-imported';

    protected $description = 'Delete imported posts older than the configured retention window';

    public function handle(): int
    {
        $retentionDays = config('import.retention_days');

        if ($retentionDays === null) {
            $this->info('Pruning is disabled (import.retention_days is null).');

            return self::SUCCESS;
        }

        $deleted = Post::query()
            ->whereNotNull('metadata->imported_at')
            ->where('published_at', '<', now()->subDays($retentionDays))
            ->delete();

        $this->info("Pruned {$deleted} imported post(s).");

        return self::SUCCESS;
    }
}
