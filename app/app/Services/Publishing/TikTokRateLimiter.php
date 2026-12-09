<?php

namespace App\Services\Publishing;

use App\Exceptions\TikTokRateLimitedException;
use App\Models\Account;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class TikTokRateLimiter
{
    /**
     * Reserve each HTTP call, including retries, across all workers. The extra
     * second avoids rounding a request into TikTok's previous rolling window.
     * Use the remote identity so connections in different spaces share a budget.
     */
    public function acquire(Account $account, string $endpoint): void
    {
        $key = $this->key($account, $endpoint);
        $limit = $endpoint === 'status/fetch' ? 30 : 6;

        $this->locked($key, function () use ($key, $limit) {
            $now = now()->getTimestamp();
            $cooldown = (int) Cache::get($key.':cooldown', 0);

            if ($cooldown > $now) {
                throw new TikTokRateLimitedException($cooldown - $now + random_int(1, 3));
            }

            $requests = array_values(array_filter(
                Cache::get($key, []),
                fn (int $timestamp) => $timestamp > $now - 61,
            ));

            if (count($requests) >= $limit) {
                throw new TikTokRateLimitedException($requests[0] + 61 - $now + random_int(1, 3));
            }

            $requests[] = $now;
            Cache::put($key, $requests, 62);
        });
    }

    public function cooldown(Account $account, string $endpoint, ?string $retryAfter): int
    {
        $key = $this->key($account, $endpoint);
        $header = trim($retryAfter ?? '');
        $seconds = ctype_digit($header)
            ? filter_var(ltrim($header, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX - now()->getTimestamp() - 10]])
            : (($header !== '' ? strtotime($header) : false) ?: 0) - now()->getTimestamp();
        $seconds = $seconds > 0 ? $seconds : 61;

        return $this->locked($key, function () use ($key, $seconds) {
            $now = now()->getTimestamp();
            $until = max((int) Cache::get($key.':cooldown', 0), $now + $seconds);
            Cache::put($key.':cooldown', $until, $until - $now + 1);

            return $until - $now + random_int(1, 3);
        });
    }

    private function key(Account $account, string $endpoint): string
    {
        return 'tiktok:publishing:'.hash('sha256', (string) $account->sid).':'.$endpoint;
    }

    private function locked(string $key, Closure $callback): mixed
    {
        try {
            return Cache::lock($key.':lock', 10)->block(2, $callback);
        } catch (LockTimeoutException) {
            throw new TikTokRateLimitedException(3);
        }
    }
}
