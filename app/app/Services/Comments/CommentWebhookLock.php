<?php

namespace App\Services\Comments;

use App\Models\Account;
use Closure;
use Illuminate\Support\Facades\Cache;

class CommentWebhookLock
{
    /** Serialize remote changes across connections sharing a platform identity. */
    public function run(Account $account, Closure $callback): bool
    {
        // Each remote request has a five-second timeout, below the lock lease.
        return Cache::lock("comment-webhooks:{$account->social}:{$account->sid}", 30)
            ->get(function () use ($callback): bool {
                $callback();

                return true;
            });
    }
}
