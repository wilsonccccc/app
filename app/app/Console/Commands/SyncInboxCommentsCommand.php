<?php

namespace App\Console\Commands;

use App\Jobs\SyncAccountComments;
use App\Models\Account;
use App\Services\Comments\CommentManager;
use App\Services\OAuth\OAuthManager;
use Illuminate\Console\Command;

class SyncInboxCommentsCommand extends Command
{
    protected $signature = 'inbox:sync';

    protected $description = 'Reconcile inbox comments for comment-capable accounts (webhook backstop)';

    public function handle(CommentManager $manager, OAuthManager $oauth): int
    {
        // Every comment-capable account, now that the inbox is no longer
        // owner-gated. Connections predating the comment scopes will 403 here:
        // SyncAccountComments records that denial once and stops polling the
        // account, which is what raises its "reconnect" prompt, so they are
        // deliberately not filtered out. A social switched off by leaving its
        // OAuth keys unset is, since its tokens cannot be renewed.
        $accounts = Account::query()
            ->whereNull('disconnected_at')
            ->whereIn('social', array_intersect($manager->supported(), $oauth->enabled()))
            ->get();

        foreach ($accounts as $account) {
            SyncAccountComments::dispatch($account);
        }

        $this->info("Dispatched {$accounts->count()} inbox sync job(s).");

        return self::SUCCESS;
    }
}
