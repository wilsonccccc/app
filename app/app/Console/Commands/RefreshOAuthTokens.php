<?php

namespace App\Console\Commands;

use App\Exceptions\OAuthRefreshException;
use App\Models\Account;
use App\Services\OAuth\OAuthManager;
use Illuminate\Console\Command;

class RefreshOAuthTokens extends Command
{
    protected $signature = 'oauth:refresh {--force}';

    protected $description = 'Refresh OAuth tokens expiring within 3 days';

    public function handle(OAuthManager $manager): int
    {
        $threshold = now()->addDays(3)->toIso8601String();

        /**
         * Only enabled socials: a platform switched off by leaving its keys
         * unset has nothing to refresh with, and a refresh sent with blank
         * credentials could disconnect accounts that are fine (see
         * OAuthManager::ensureFreshToken).
         */
        $accounts = Account::query()
            ->whereIn('social', $manager->enabled())
            ->whereNull('disconnected_at')
            ->get();

        $refreshed = 0;

        foreach ($accounts as $account) {
            $session = json_decode($account->session, true);

            if (! isset($session['access_token'], $session['expires_at'])) {
                continue;
            }

            if (! $this->option('force') && $session['expires_at'] > $threshold) {
                continue;
            }

            try {
                $driver = $manager->driver($account->social);
                $tokens = $driver->refresh($session);
            } catch (OAuthRefreshException $e) {
                if ($e->requiresReconnect) {
                    $account->update(['disconnected_at' => now()]);
                }

                $this->error("Failed to refresh account {$account->id}: {$e->getMessage()}");

                continue;
            } catch (\Throwable $e) {
                $this->error("Failed to refresh account {$account->id}: {$e->getMessage()}");

                continue;
            }

            $account->update([
                'session' => json_encode(array_filter([
                    'access_token' => $tokens['access_token'],
                    'expires_at' => now()->addSeconds($tokens['expires_in'])->toIso8601String(),
                    'refresh_token' => $tokens['refresh_token'] ?? $session['refresh_token'] ?? null,
                ])),
            ]);

            $refreshed++;
        }

        $this->info("Refreshed {$refreshed} token(s).");

        return self::SUCCESS;
    }
}
