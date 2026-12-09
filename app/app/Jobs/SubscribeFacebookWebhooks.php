<?php

namespace App\Jobs;

use App\Jobs\Middleware\IdentifyUser;
use App\Models\Account;
use App\Services\Comments\CommentWebhookLock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SubscribeFacebookWebhooks implements ShouldQueue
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
     * Facebook only delivers feed webhooks for pages that opted in via
     * subscribed_apps (unlike Threads, where the app-level dashboard
     * subscription is enough). This needs pages_manage_metadata (approved
     * 2026-08-12; pages imported before the scope joined the base list lack it
     * until they are re-imported), so failure is still expected for older
     * tokens — the hourly reconciliation covers ingestion either way, so we
     * log and move on instead of retrying.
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

        if ($account === null || $account->social !== 'facebook' || $account->disconnected_at !== null) {
            return;
        }

        $session = json_decode($account->session, true);
        $token = $session['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            return;
        }

        $response = Http::connectTimeout(3)->timeout(5)->post("https://graph.facebook.com/v22.0/{$account->sid}/subscribed_apps", [
            'subscribed_fields' => 'feed',
            'access_token' => $token,
        ]);

        if ($response->failed()) {
            Log::info('Facebook webhook subscription failed', [
                'account_id' => $account->id,
                'status' => $response->status(),
                'body' => $response->json(),
            ]);
        }
    }
}
