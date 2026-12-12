<?php

namespace App\Console\Commands;

use App\Jobs\ImportRecentPosts;
use App\Models\Account;
use App\Services\Import\ImportManager;
use App\Services\OAuth\OAuthManager;
use Illuminate\Console\Command;

class ImportRecentPostsCommand extends Command
{
    protected $signature = 'posts:import-recent';

    protected $description = 'Dispatch jobs to import recent posts for all connected accounts';

    public function handle(ImportManager $manager, OAuthManager $oauth): int
    {
        $accounts = Account::query()
            ->whereNull('disconnected_at')
            ->whereIn('social', array_intersect($manager->registered(), $oauth->enabled()))
            ->with('space.user')
            ->get()
            ->filter(fn (Account $account): bool => $manager->enabledFor($account));

        foreach ($accounts as $account) {
            ImportRecentPosts::dispatch($account);
        }

        $this->info("Dispatched {$accounts->count()} import job(s).");

        return self::SUCCESS;
    }
}
