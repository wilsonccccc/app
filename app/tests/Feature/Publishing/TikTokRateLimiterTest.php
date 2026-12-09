<?php

use App\Exceptions\TikTokRateLimitedException;
use App\Models\Account;
use App\Services\Publishing\TikTokRateLimiter;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->freezeTime();
    $this->account = Account::factory()->tiktok()->create();
    $this->limiter = new TikTokRateLimiter;
});

it('shares each endpoint budget between workers and connections for the same TikTok identity', function (string $endpoint, int $limit) {
    $connection = Account::factory()->tiktok()->create(['sid' => $this->account->sid]);

    for ($i = 0; $i < $limit; $i++) {
        (new TikTokRateLimiter)->acquire($i % 2 ? $connection : $this->account, $endpoint);
    }

    expect(fn () => $this->limiter->acquire($connection, $endpoint))
        ->toThrow(TikTokRateLimitedException::class);

    $this->limiter->acquire(Account::factory()->tiktok()->create(), $endpoint);
    $this->limiter->acquire($this->account, $endpoint === 'status/fetch' ? 'content/init' : 'status/fetch');
})->with([
    'photos' => ['content/init', 6],
    'videos' => ['video/init', 6],
    'status' => ['status/fetch', 30],
]);

it('does not reset the budget at a wall clock minute boundary', function () {
    $this->travelTo(now()->startOfMinute()->addSeconds(59));

    for ($i = 0; $i < 6; $i++) {
        $this->limiter->acquire($this->account, 'content/init');
    }

    $this->travel(2)->seconds();
    expect(fn () => $this->limiter->acquire($this->account, 'content/init'))
        ->toThrow(TikTokRateLimitedException::class);

    $this->travel(59)->seconds();
    $this->limiter->acquire($this->account, 'content/init');
});

it('expires individual requests instead of resetting the entire rolling budget', function () {
    $this->limiter->acquire($this->account, 'content/init');
    $this->travel(30)->seconds();

    for ($i = 0; $i < 5; $i++) {
        $this->limiter->acquire($this->account, 'content/init');
    }

    $this->travel(31)->seconds();
    $this->limiter->acquire($this->account, 'content/init');
    expect(fn () => $this->limiter->acquire($this->account, 'content/init'))
        ->toThrow(TikTokRateLimitedException::class);
});

it('honors numeric and HTTP date retry headers with a safe fallback', function (string $header, int $minimum) {
    $value = $header === 'date' ? now()->addSeconds(120)->toRfc7231String() : $header;
    $delay = $this->limiter->cooldown($this->account, 'content/init', $value);

    expect($delay)->toBeBetween($minimum + 1, $minimum + 3);
    expect(fn () => (new TikTokRateLimiter)->acquire($this->account, 'content/init'))
        ->toThrow(TikTokRateLimitedException::class);

    $this->travel($delay)->seconds();
    $this->limiter->acquire($this->account, 'content/init');
})->with([
    'seconds' => ['120', 120],
    'leading zeroes' => ['000120', 120],
    'HTTP date' => ['date', 120],
    'missing' => ['', 61],
    'malformed' => ['invalid', 61],
    'overflow' => ['999999999999999999999999999999', 61],
    'past date' => ['Sun, 06 Nov 1994 08:49:37 GMT', 61],
]);

it('never shortens an existing cooldown when another worker receives a shorter retry header', function () {
    $this->limiter->cooldown($this->account, 'content/init', '300');
    $this->travel(10)->seconds();
    expect((new TikTokRateLimiter)->cooldown($this->account, 'content/init', '10'))->toBeBetween(291, 293);

    $this->limiter->acquire($this->account, 'video/init');
    $this->limiter->acquire($this->account, 'status/fetch');
});

it('coordinates reservations through the database cache used by separate workers', function () {
    config(['cache.default' => 'database']);

    for ($i = 0; $i < 6; $i++) {
        Cache::purge('database');
        (new TikTokRateLimiter)->acquire($this->account, 'content/init');
    }

    Cache::purge('database');
    expect(fn () => (new TikTokRateLimiter)->acquire($this->account, 'content/init'))
        ->toThrow(TikTokRateLimitedException::class);
});
