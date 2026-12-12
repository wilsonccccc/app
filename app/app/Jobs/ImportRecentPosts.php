<?php

namespace App\Jobs;

use App\Actions\ImportPost;
use App\Exceptions\OAuthRefreshException;
use App\Jobs\Middleware\IdentifyUser;
use App\Models\Account;
use App\Services\Concerns\DetectsMetaTokenRevocation;
use App\Services\Import\ImportManager;
use App\Services\OAuth\OAuthManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;

class ImportRecentPosts implements ShouldQueue
{
    use DetectsMetaTokenRevocation;
    use Queueable;

    public int $tries = 3;

    /** @var int[] */
    public array $backoff = [60, 300, 900];

    public function __construct(public Account $account)
    {
        $this->onQueue('sync');
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [
            new IdentifyUser($this->account->space?->user_id),
            (new WithoutOverlapping("account:{$this->account->id}"))
                ->dontRelease()
                ->expireAfter(3600),
        ];
    }

    /**
     * A token revoked out-of-band sails past ensureFreshToken — it is not
     * near expiry, so no refresh runs — and the import call is the first to
     * fail. Flag the account for reconnection instead of retrying a dead
     * token every scheduled run until the analytics cycle happens to flag it.
     */
    public function handle(ImportManager $imports, OAuthManager $oauth, ImportPost $action): void
    {
        // A social switched off by leaving its OAuth keys unset is skipped,
        // including jobs queued before the keys were removed.
        if (! $oauth->isEnabled($this->account->social)) {
            return;
        }

        try {
            $oauth->ensureFreshToken($this->account);
        } catch (OAuthRefreshException $e) {
            if (! $e->requiresReconnect) {
                report($e);
            }

            return;
        }

        try {
            $posts = $imports->driver($this->account->social)->recent(
                $this->account,
                config('import.window_days', 15),
            );
        } catch (\Throwable $e) {
            if ($this->isTokenRevoked($e)) {
                $this->account->update(['disconnected_at' => now()]);

                Log::warning('Post import: access token revoked, account flagged for reconnection', [
                    'account_id' => $this->account->id,
                    'social' => $this->account->social,
                ]);

                return;
            }

            // Anything else is logged and dropped rather than retried. The
            // window is re-imported every day and every row is an idempotent
            // upsert, so a run lost to a transient fault costs nothing the next
            // run doesn't recover — while a permanent fault (a token predating
            // a scope it now needs) would otherwise burn every retry and fill
            // failed_jobs on a schedule.
            Log::warning('Post import failed', [
                'account_id' => $this->account->id,
                'social' => $this->account->social,
                'reason' => $e->getMessage(),
            ]);

            return;
        }

        $action->importMany($this->account, $posts);
    }
}
