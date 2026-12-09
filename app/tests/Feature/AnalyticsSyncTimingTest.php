<?php

use App\Contracts\AnalyticsDriver;
use App\Enums\Analytics\CollectionState;
use App\Jobs\FetchPostAnalytics;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Reporting\CollectionStatus;
use App\Services\OAuth\OAuthManager;

/**
 * Collection timing is a property of one account, not of the space.
 *
 * The page used to show a single "last synced" clock read from a global cache
 * key, which claimed every account was up to date the moment any one of them
 * was polled — a Facebook Page with a dead token looked as fresh as a healthy
 * Threads profile. The clock now travels inside the report, sourced from
 * `accounts.analytics_fetched_at`, alongside the cadence it is measured against.
 */
it('reports no collection time before this account has ever been collected', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create(['analytics_fetched_at' => null]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->where('account_id', $account->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.collection.state', CollectionState::NeverCollected->value)
                ->where('report.collection.last_collected_at', null)
                ->where('report.collection.cadence_hours', CollectionStatus::CADENCE_HOURS)
            )
        );
});

it('reports when this account was last collected and how often collection runs', function () {
    $space = Space::factory()->create();
    $collectedAt = now()->subHours(2);
    $account = Account::factory()->threads()->for($space)->create(['analytics_fetched_at' => $collectedAt]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.collection.state', CollectionState::Ok->value)
                ->where('report.collection.last_collected_at', $collectedAt->toIso8601String())
                ->where('report.collection.cadence_hours', CollectionStatus::CADENCE_HOURS)
                ->where('report.collection.polling_window_days', CollectionStatus::POLLING_WINDOW_DAYS)
            )
        );
});

it('times collection per account rather than for the whole space', function () {
    $space = Space::factory()->create();
    $collectedAt = now();
    $stale = now()->subDays(3);

    $fresh = Account::factory()->threads()->for($space)->create([
        'display_name' => 'Fresh',
        'analytics_fetched_at' => $collectedAt,
    ]);

    $lagging = Account::factory()->threads()->for($space)->create([
        'display_name' => 'Lagging',
        'analytics_fetched_at' => $stale,
    ]);

    $collectedAtFor = fn (Account $account, string $expected) => $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?account_id='.$account->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account_id', $account->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.account.id', $account->id)
                ->where('report.collection.last_collected_at', $expected)
            )
        );

    $collectedAtFor($fresh, $collectedAt->toIso8601String());
    $collectedAtFor($lagging, $stale->toIso8601String());
});

it('stamps the account when a collection run completes', function () {
    $account = Account::factory()->threads()->create(['analytics_fetched_at' => null]);

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    $driver = Mockery::mock(AnalyticsDriver::class);
    $driver->shouldReceive('fetch')->once()->andReturn([$post->id => ['views' => 5]]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($driver);

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    expect($account->fresh()->analytics_fetched_at)->not->toBeNull();
});
