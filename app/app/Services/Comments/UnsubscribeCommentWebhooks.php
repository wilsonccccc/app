<?php

namespace App\Services\Comments;

use App\Models\Account;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UnsubscribeCommentWebhooks
{
    /** Remove the subscription after deletion, while the token is still in memory. */
    public function handle(Account $account): void
    {
        if (! in_array($account->social, ['facebook', 'instagram'], true)) {
            return;
        }

        // Cleanup is best effort. A competing subscription takes precedence;
        // orphan notification handling covers subscriptions left behind.
        app(CommentWebhookLock::class)->run($account, fn () => $this->unsubscribe($account));
    }

    private function unsubscribe(Account $account): void
    {
        // Subscriptions belong to the platform identity, not a Zilfu workspace.
        if (Account::query()->where('social', $account->social)->where('sid', $account->sid)->exists()) {
            return;
        }

        $token = json_decode($account->session ?? '', true)['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            return;
        }

        $url = $account->social === 'facebook'
            ? "https://graph.facebook.com/v22.0/{$account->sid}/subscribed_apps"
            : 'https://graph.instagram.com/v22.0/me/subscribed_apps';

        try {
            $response = Http::asForm()->connectTimeout(3)->timeout(5)->delete($url, ['access_token' => $token]);

            if ($response->successful() && $response->json('success') === true) {
                return;
            }

            $status = $response->status();
        } catch (ConnectionException) {
            $status = null;
        }

        // Revoked tokens and outages must not prevent disconnecting. Do not log
        // the response or exception: they can contain credentials.
        Log::info('Comment webhook unsubscribe failed', [
            'social' => $account->social,
            'account_id' => $account->id,
            'status' => $status,
        ]);
    }
}
