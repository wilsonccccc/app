<?php

namespace App\Jobs;

use App\Jobs\Middleware\IdentifyUser;
use App\Models\Account;
use App\Services\Comments\CommentWebhookLock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SubscribeInstagramWebhooks implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    public int $backoff = 10;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Account $account) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [new IdentifyUser($this->account->space?->user_id)];
    }

    /**
     * Instagram only delivers comment webhooks for accounts that opted in via
     * subscribed_apps (unlike Threads, where the app-level dashboard
     * subscription is enough). Failure is expected for accounts connected
     * before instagram_business_manage_comments joined the base scope list —
     * their tokens lack it until they reconnect. The hourly reconciliation
     * still covers ingestion, so we log and move on instead of retrying.
     */
    public function handle(): void
    {
        if (! app(CommentWebhookLock::class)->run($this->account, fn () => $this->subscribe())) {
            $this->release(10);
        }
    }

    private function subscribe(): void
    {
        $account = $this->account->fresh();

        if ($account === null || $account->social !== 'instagram' || $account->disconnected_at !== null) {
            return;
        }

        $session = json_decode($account->session, true);
        $token = $session['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            return;
        }

        $response = Http::connectTimeout(3)->timeout(5)->post('https://graph.instagram.com/v22.0/me/subscribed_apps', [
            'subscribed_fields' => 'comments',
            'access_token' => $token,
        ]);

        if ($response->failed()) {
            Log::info('Instagram webhook subscription failed', [
                'account_id' => $account->id,
                'status' => $response->status(),
                'body' => $response->json(),
            ]);
        }
    }
}
