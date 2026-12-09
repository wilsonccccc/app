<?php

use App\Contracts\AccountAnalyticsDriver;
use App\Contracts\AnalyticsDriver;
use App\Jobs\FetchPostAnalytics;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Services\Analytics\AnalyticsInsights;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\AnalyticsRange;
use App\Services\OAuth\OAuthManager;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->account = Account::factory()->threads()->create();
});

it('updates posts with analytics from driver', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([
        $post->id => ['views' => 500, 'likes' => 42],
    ]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    $post->refresh();

    expect($post->analytics)->toBe(['views' => 500, 'likes' => 42]);
});

it('stamps the analytics generation token after updating', function () {
    Cache::forget('analytics:generation');

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([
        $post->id => ['views' => 5],
    ]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    expect(Cache::get('analytics:generation'))->not->toBeNull();
});

it('merges new metrics with existing analytics', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
        'analytics' => ['views' => 100, 'likes' => 42],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([
        $post->id => ['views' => 500],
    ]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    expect($post->refresh()->analytics)->toBe(['views' => 500, 'likes' => 42]);
});

it('passes posts to the driver newest first', function () {
    $older = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-old'],
        'published_at' => now()->subDays(5),
    ]);

    $newer = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-new'],
        'published_at' => now()->subDay(),
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')
        ->once()
        ->with(Mockery::any(), Mockery::on(
            fn ($posts) => $posts->pluck('id')->all() === [$newer->id, $older->id]
        ))
        ->andReturn([]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));
});

it('skips posts without platform id', function () {
    Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => null,
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldNotReceive('fetch');

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    expect(Post::whereNotNull('analytics')->count())->toBe(0);
});

it('skips accounts that have never published, without resolving a driver or touching tokens', function () {
    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldNotReceive('driver');

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    expect($this->account->snapshots()->count())->toBe(0);
});

it('skips posts flagged as unavailable on the platform', function () {
    Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'gone-post'],
        'platform_unavailable_at' => now()->subDay(),
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldNotReceive('fetch');

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));
});

it('only fetches posts from last 90 days', function () {
    Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'old-post'],
        'published_at' => now()->subDays(91),
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldNotReceive('fetch');

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));
});

it('defaults post ids when unserializing a job queued before chunking was deployed', function () {
    $legacyJob = new FetchPostAnalytics($this->account);

    unset($legacyJob->postIds);

    $restoredJob = unserialize(serialize($legacyJob));

    expect($restoredJob->postIds)->toBeNull();
});

it('chains bounded chunks for linkedin member analytics', function () {
    Bus::fake();

    $account = Account::factory()->linkedin()->create();
    $posts = collect(range(1, 11))->map(
        fn (int $number) => Post::factory()->published()->create([
            'account_id' => $account->id,
            'user_id' => $account->space->user_id,
            'metadata' => ['platform_id' => "urn:li:share:{$number}"],
            'published_at' => now()->subMinutes($number),
        ]),
    );

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldNotReceive('fetch');

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('linkedin')->andReturn($mockDriver);

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    Bus::assertChained([
        new FetchPostAnalytics($account, $posts->take(5)->pluck('id')->all()),
        new FetchPostAnalytics($account, $posts->slice(5, 5)->pluck('id')->all()),
        new FetchPostAnalytics($account, $posts->slice(10)->pluck('id')->all()),
    ]);
});

it('collects only the requested linkedin member chunk', function () {
    $account = Account::factory()->linkedin()->create();
    $posts = collect(range(1, 6))->map(
        fn (int $number) => Post::factory()->published()->create([
            'account_id' => $account->id,
            'user_id' => $account->space->user_id,
            'metadata' => ['platform_id' => "urn:li:share:{$number}"],
            'published_at' => now()->subMinutes($number),
        ]),
    );
    $chunk = $posts->take(5);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')
        ->once()
        ->with(Mockery::any(), Mockery::on(
            fn ($fetched) => $fetched->pluck('id')->all() === $chunk->pluck('id')->all()
        ))
        ->andReturn($chunk->mapWithKeys(
            fn (Post $post): array => [$post->id => ['impressions' => 100 + $post->id]],
        )->all());

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('linkedin')->andReturn($mockDriver);

    (new FetchPostAnalytics($account, $chunk->pluck('id')->all()))
        ->handle($manager, app(OAuthManager::class));

    expect($chunk->every(fn (Post $post): bool => $post->fresh()->analytics !== null))->toBeTrue()
        ->and($posts->last()->fresh()->analytics)->toBeNull()
        ->and($account->fresh()->analytics_fetched_at)->not->toBeNull();
});

it('writes a daily post metric snapshot with the merged metrics', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
        'analytics' => ['views' => 100, 'likes' => 42],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([
        $post->id => ['views' => 500],
    ]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    $snapshot = $post->snapshots()->first();

    expect($snapshot)->not->toBeNull()
        ->and($snapshot->date->toDateString())->toBe(now()->toDateString())
        ->and($snapshot->metrics)->toBe(['views' => 500, 'likes' => 42]);
});

it('writes snapshots for every post returned by the driver', function () {
    $first = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-1'],
    ]);

    $second = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-2'],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([
        $first->id => ['views' => 10],
        $second->id => ['views' => 20],
    ]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    expect($first->snapshots()->first()->metrics)->toBe(['views' => 10])
        ->and($second->snapshots()->first()->metrics)->toBe(['views' => 20]);
});

it('saves every post\'s analytics in one write', function () {
    $posts = collect(range(1, 6))->map(fn (int $number): Post => Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => "thread-{$number}"],
        'analytics' => ['saves' => $number],
    ]));

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')->once()->andReturn(
        $posts->mapWithKeys(fn (Post $post): array => [$post->id => ['views' => $post->id * 10]])->all(),
    );

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    DB::flushQueryLog();
    DB::enableQueryLog();

    (new FetchPostAnalytics($this->account))->handle($manager, app(OAuthManager::class));

    $postWrites = collect(DB::getQueryLog())->pluck('query')
        ->filter(fn (string $query): bool => preg_match('/^update "?posts"? /', $query) === 1);

    DB::disableQueryLog();

    expect($postWrites)->toHaveCount(1);

    $posts->each(fn (Post $post) => expect($post->fresh()->analytics)
        ->toBe(['saves' => $post->analytics['saves'], 'views' => $post->id * 10]));
});

it('leaves posts whose analytics did not change untouched', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-1'],
        'analytics' => ['views' => 10],
    ]);
    $before = $post->updated_at;

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([$post->id => ['views' => 10]]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $this->travel(1)->hour();

    (new FetchPostAnalytics($this->account))->handle($manager, app(OAuthManager::class));

    expect($post->fresh()->updated_at->equalTo($before))->toBeTrue()
        ->and($post->snapshots()->first()->metrics)->toBe(['views' => 10]);
});

it('overwrites the same-day post snapshot instead of adding rows', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')->twice()->andReturn(
        [$post->id => ['views' => 500]],
        [$post->id => ['views' => 900]],
    );

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));
    $job->handle($manager, app(OAuthManager::class));

    expect($post->snapshots()->count())->toBe(1)
        ->and($post->snapshots()->first()->metrics)->toBe(['views' => 900]);
});

it('writes a daily account snapshot even when all posts left the 90-day window', function () {
    Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-old'],
        'published_at' => now()->subDays(120),
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class, AccountAnalyticsDriver::class);
    $mockDriver->shouldReceive('fetchAccountMetrics')->once()->andReturn(['followers' => 1200]);
    $mockDriver->shouldNotReceive('fetch');

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    $snapshot = $this->account->snapshots()->first();

    expect($snapshot)->not->toBeNull()
        ->and($snapshot->date->toDateString())->toBe(now()->toDateString())
        ->and($snapshot->metrics)->toBe(['followers' => 1200]);
});

/**
 * A run whose UTC day and space-local day disagree. 20:00 UTC on 2026-07-20 is
 * 08:00 on 2026-07-21 in Auckland, which is the last four-hourly run of the UTC
 * day and the morning of the local one.
 */
function aucklandMorningRun(): Account
{
    test()->travelTo(Carbon\Carbon::parse('2026-07-20 20:00:00', 'UTC'));

    $space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Pacific/Auckland']))->create();

    return Account::factory()->threads()->for($space)->create();
}

it('files both snapshot writes under the space local day, not the UTC day', function () {
    $account = aucklandMorningRun();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class, AccountAnalyticsDriver::class);
    $mockDriver->shouldReceive('fetchAccountMetrics')->once()->andReturn(['followers' => 1200]);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([$post->id => ['views' => 500]]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    // The premise: the app timezone still calls this the 20th, and every other
    // day-bucketed figure on the page calls it the 21st.
    expect(now()->toDateString())->toBe('2026-07-20')
        ->and($account->snapshots()->first()->date->toDateString())->toBe('2026-07-21')
        ->and($post->snapshots()->first()->date->toDateString())->toBe('2026-07-21');
});

it('keeps one row per space-local day when the job runs again the same local day', function () {
    $account = aucklandMorningRun();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class, AccountAnalyticsDriver::class);
    $mockDriver->shouldReceive('fetchAccountMetrics')->twice()->andReturn(['followers' => 1200], ['followers' => 1300]);
    $mockDriver->shouldReceive('fetch')->twice()->andReturn(
        [$post->id => ['views' => 500]],
        [$post->id => ['views' => 900]],
    );

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($account);
    $job->handle($manager, app(OAuthManager::class));

    // Four hours later: still 2026-07-21 in Auckland, so the same row is the
    // one to overwrite — the local date has to match what the first run wrote.
    $this->travelTo(Carbon\Carbon::parse('2026-07-21 00:00:00', 'UTC'));

    $job->handle($manager, app(OAuthManager::class));

    expect($account->snapshots()->count())->toBe(1)
        ->and($account->snapshots()->first()->metrics)->toBe(['followers' => 1300])
        ->and($post->snapshots()->count())->toBe(1)
        ->and($post->snapshots()->first()->metrics)->toBe(['views' => 900]);
});

it('serves the snapshot inside a range expressed in the space timezone', function () {
    $account = aucklandMorningRun();

    $mockDriver = Mockery::mock(AnalyticsDriver::class, AccountAnalyticsDriver::class);
    $mockDriver->shouldReceive('fetchAccountMetrics')->once()->andReturn(['followers' => 1200]);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    [$from, $to] = AnalyticsRange::parse('2026-07-21', '2026-07-21', 'Pacific/Auckland');

    $series = app(AnalyticsInsights::class)->audienceSeries(
        $account,
        app(AnalyticsManager::class)->metricSet($account),
        $from,
        $to,
    );

    // The reader asked for the local day the follower count was measured on, so
    // it has to be in the answer — a UTC stamp fell a day outside this window.
    expect($series['points'])->toBe([
        ['date' => '2026-07-21', 'values' => ['followers' => 1200]],
    ]);
});

it('uses UTC for a new organization', function () {
    test()->travelTo(Carbon\Carbon::parse('2026-07-20 20:00:00', 'UTC'));

    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create();

    Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class, AccountAnalyticsDriver::class);
    $mockDriver->shouldReceive('fetchAccountMetrics')->once()->andReturn(['followers' => 1200]);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    expect($account->snapshots()->first()->date->toDateString())->toBe('2026-07-20');
});

it('stamps the generation token when only the account snapshot was refreshed', function () {
    Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-old'],
        'published_at' => now()->subDays(120),
    ]);

    Cache::forever('analytics:generation', 'stale');

    $mockDriver = Mockery::mock(AnalyticsDriver::class, AccountAnalyticsDriver::class);
    $mockDriver->shouldReceive('fetchAccountMetrics')->once()->andReturn(['followers' => 1200]);
    $mockDriver->shouldNotReceive('fetch');

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    expect(Cache::get('analytics:generation'))->not->toBe('stale');
});

it('skips the account snapshot when the driver returns no metrics', function () {
    Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-old'],
        'published_at' => now()->subDays(120),
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class, AccountAnalyticsDriver::class);
    $mockDriver->shouldReceive('fetchAccountMetrics')->once()->andReturn([]);
    $mockDriver->shouldNotReceive('fetch');

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    expect($this->account->snapshots()->count())->toBe(0);
});

it('stamps the account as collected after a successful fetch', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([
        $post->id => ['views' => 500],
    ]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    $account = $this->account->fresh();

    // A driver with no account metrics collects at one scope, and stamps at
    // that one alone — the two columns are two different facts.
    expect($account->analytics_fetched_at)->not->toBeNull()
        ->and($account->analytics_account_fetched_at)->toBeNull();
});

it('clears the health flag on metrics that came back and keeps the rest', function () {
    $this->account->update([
        'analytics_metric_health' => [
            'post:views' => ['reason' => 'permission_missing', 'since' => now()->subDay()->toIso8601String()],
            'post:likes' => ['reason' => 'permission_missing', 'since' => now()->subDay()->toIso8601String()],
        ],
    ]);

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class);
    $mockDriver->shouldReceive('fetch')->once()->andReturn([
        $post->id => ['views' => 500],
    ]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    // Health is filed per scope, so the post fetch clears "post:views" and
    // leaves the post-likes flag alone — a bare key would have let a same-named
    // account metric clear it.
    expect(array_keys($this->account->fresh()->analytics_metric_health))->toBe(['post:likes']);
});

it('stamps collection and clears account-metric health when all posts left the window', function () {
    $this->account->update([
        'analytics_metric_health' => [
            'account:followers' => ['reason' => 'permission_missing', 'since' => now()->subDay()->toIso8601String()],
        ],
    ]);

    Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-old'],
        'published_at' => now()->subDays(120),
    ]);

    $mockDriver = Mockery::mock(AnalyticsDriver::class, AccountAnalyticsDriver::class);
    $mockDriver->shouldReceive('fetchAccountMetrics')->once()->andReturn(['followers' => 1200]);
    $mockDriver->shouldNotReceive('fetch');

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($mockDriver);

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    $account = $this->account->fresh();

    // The stamp is per scope, and this run only collected the account snapshot:
    // it is a real collection, so it stamps — but it says nothing about post
    // metrics and must not stamp for them.
    expect($account->analytics_account_fetched_at)->not->toBeNull()
        ->and($account->analytics_fetched_at)->toBeNull()
        ->and($account->analytics_metric_health)->toBeNull();
});

it('leaves the account unstamped when it has never published', function () {
    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldNotReceive('driver');

    $job = new FetchPostAnalytics($this->account);
    $job->handle($manager, app(OAuthManager::class));

    expect($this->account->fresh()->analytics_fetched_at)->toBeNull();
});

it('refreshes a near-expiry token before fetching analytics', function () {
    Http::preventStrayRequests();
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response([
            'access_token' => 'refreshed-x-token',
            'expires_in' => 7200,
        ]),
        'api.x.com/2/users/me*' => Http::response([
            'data' => ['id' => '1', 'public_metrics' => ['followers_count' => 42]],
        ]),
        'api.x.com/2/tweets*' => Http::response([
            'data' => [
                ['id' => 'x-123', 'public_metrics' => ['like_count' => 10, 'impression_count' => 100]],
            ],
        ]),
    ]);

    $account = Account::factory()->x()->create([
        'session' => json_encode([
            'access_token' => 'expiring-x-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
            'refresh_token' => 'fake-x-refresh',
        ]),
    ]);

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'x-123'],
    ]);

    (new FetchPostAnalytics($account))->handle(app(AnalyticsManager::class), app(OAuthManager::class));

    expect(json_decode($account->fresh()->session, true)['access_token'])->toBe('refreshed-x-token')
        ->and($post->fresh()->analytics)->toBe(['likes' => 10, 'impressions' => 100]);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'api.x.com/2/tweets')
        && $request->hasHeader('Authorization', 'Bearer refreshed-x-token')
    );
});

it('skips the fetch and disconnects the account when refresh requires reconnect', function () {
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response(['error' => 'invalid_request'], 400),
    ]);

    $account = Account::factory()->x()->create([
        'session' => json_encode([
            'access_token' => 'expiring-x-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
            'refresh_token' => 'dead-x-refresh',
        ]),
    ]);

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'x-123'],
    ]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldNotReceive('driver');

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    expect($account->fresh()->disconnected_at)->not->toBeNull()
        ->and($post->fresh()->analytics)->toBeNull();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.x.com/2/tweets'));
});

it('skips the fetch without disconnecting on a transient refresh failure', function () {
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response('upstream error', 500),
    ]);

    $account = Account::factory()->x()->create([
        'session' => json_encode([
            'access_token' => 'expiring-x-token',
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
            'refresh_token' => 'fake-x-refresh',
        ]),
    ]);

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'x-123'],
    ]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldNotReceive('driver');

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    expect($account->fresh()->disconnected_at)->toBeNull()
        ->and($post->fresh()->analytics)->toBeNull();
});
