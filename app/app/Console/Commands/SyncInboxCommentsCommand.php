<?php

namespace App\Console\Commands;

use App\Jobs\SyncAccountComments;
use App\Models\Account;
use App\Services\Comments\CommentManager;
use Illuminate\Console\Command;

class SyncInboxCommentsCommand extends Command
{
    protected $signature = 'inbox:sync';

    protected $description = 'Reconcile inbox comments for comment-capable accounts (webhook backstop)';

    public function handle(CommentManager $manager): int
    {
        // Every comment-capable account, now that the inbox is no longer
        // owner-gated. Connections predating the comment scopes will 403 here:
        // SyncAccountComments records that denial once and stops polling the
        // account, which is what raises its "reconnect" prompt, so they are
        // deliberately not filtered out.
        $accounts = Account::query()
            ->whereNull('disconnected_at')
            ->whereIn('social', $manager->supported())
            ->get();

        foreach ($accounts as $account) {
            SyncAccountComments::dispatch($account);
        }

        $this->info("Dispatched {$accounts->count()} inbox sync job(s).");

        return self::SUCCESS;
    }
}
