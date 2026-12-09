<?php

use App\Contracts\AccountAnalyticsDriver;
use App\Contracts\AnalyticsDriver;
use App\Enums\Analytics\CollectionState;
use App\Enums\Analytics\MetricScope;
use App\Enums\Analytics\MetricStatus;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Jobs\FetchPostAnalytics;
use App\Models\Account;
use App\Models\MetricSnapshot;
use App\Models\Post;
use App\Models\Space;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\Analytics\ReportCache;
use App\Services\Analytics\Reporting\CollectionStatus;
use App\Services\OAuth\OAuthManager;
use Illuminate\Database\Migrations\Migration;

/**
 * How much of an account's analytics can be trusted, and who is allowed to say
 * so. Every rule here exists because its absence let the page quote a number
 * nobody measured: a zero for a metric the platform refused, a "synced just
 * now" over a run that came back empty, or a Page fan count marked broken
 * because post reactions were.
 */
beforeEach(function () {
    $this->space = Space::factory()->create();
});

function metricHealth(): MetricHealthRecorder
{
    return app(MetricHealthRecorder::class);
}

function collectionFor(Account $account): array
{
    return app(CollectionStatus::class)->for(
        $account,
        app(AnalyticsManager::class)->metricSet($account),
    );
}

function metricStatusFor(Account $account, string $key, MetricScope $scope = MetricScope::Post): array
{
    return app(CollectionStatus::class)->forMetric(
        $account,
        $key,
        collectionFor($account)['state'],
        $scope,
    );
}

function healthMigration(): Migration
{
    return require database_path('migrations/2026_07_25_152334_add_analytics_health_to_accounts_table.php');
}

function accountStampMigration(): Migration
{
    return require database_path('migrations/2026_07_26_091500_add_analytics_account_fetched_at_to_accounts_table.php');
}

function publishedPost(Account $account, array $attributes = []): Post
{
    return Post::factory()
        ->published()
        ->for($account->space->user)
        ->for($account)
        ->create([
            'published_at' => now()->subDay(),
            'metadata' => ['platform_id' => 'platform-1'],
            ...$attributes,
        ]);
}

it('does not let an account-metric collection clear a post-metric flag', function () {
    $account = Account::factory()->facebook()->for($this->space)->create(['analytics_fetched_at' => now()]);

    metricHealth()->unavailable($account, ['likes'], MetricUnavailableReason::PermissionMissing);
    metricHealth()->collected($account, ['likes'], MetricScope::Account);

    expect(metricHealth()->reasonFor($account->fresh(), 'likes'))
        ->toBe(MetricUnavailableReason::PermissionMissing);
});

it('does not mark a page fan count unavailable because post likes are', function () {
    $account = Account::factory()->facebook()->for($this->space)->create([
        'analytics_fetched_at' => now(),
        'analytics_account_fetched_at' => now(),
    ]);

    metricHealth()->unavailable($account, ['likes'], MetricUnavailableReason::PermissionMissing);

    $account->refresh();

    expect(metricHealth()->reasonFor($account, 'likes', MetricScope::Account))->toBeNull()
        ->and(metricStatusFor($account, 'likes', MetricScope::Account)['status'])->toBe(MetricStatus::Ok)
        ->and(metricStatusFor($account, 'likes')['status'])->toBe(MetricStatus::Unavailable);
});

it('does not let a post-metric collection clear an account-metric flag', function () {
    $account = Account::factory()->facebook()->for($this->space)->create(['analytics_fetched_at' => now()]);

    metricHealth()->unavailable($account, ['likes'], MetricUnavailableReason::NotSupported, MetricScope::Account);
    metricHealth()->collected($account, ['likes'], MetricScope::Post);

    $account->refresh();

    expect(metricHealth()->reasonFor($account, 'likes', MetricScope::Account))
        ->toBe(MetricUnavailableReason::NotSupported)
        ->and(metricHealth()->reasonFor($account, 'likes'))->toBeNull()
        ->and(collectionFor($account)['state'])->toBe(CollectionState::Partial);
});

it('serves nothing rather than zero for a disconnected account that never collected', function () {
    $account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => null,
        'disconnected_at' => now(),
    ]);

    $views = metricStatusFor($account, 'views');

    expect(collectionFor($account)['state'])->toBe(CollectionState::Disconnected)
        ->and($views['status'])->toBe(MetricStatus::Unavailable)
        ->and($views['reason'])->toBe(MetricUnavailableReason::NotCollectedYet->value)
        ->and($views['remedy'])->toBe('reconnect');
});

it('serves nothing rather than zero for a paused account that never collected', function () {
    config()->set('analytics.disabled_socials', ['x']);

    $account = Account::factory()->x()->for($this->space)->create(['analytics_fetched_at' => null]);

    $impressions = metricStatusFor($account, 'impressions');

    expect(collectionFor($account)['state'])->toBe(CollectionState::Paused)
        ->and($impressions['status'])->toBe(MetricStatus::Unavailable)
        ->and($impressions['reason'])->toBe(MetricUnavailableReason::NotCollectedYet->value)
        ->and($impressions['remedy'])->toBeNull();
});

it('offers no remedy for a metric the platform removed', function () {
    $account = Account::factory()->facebook()->for($this->space)->create(['analytics_fetched_at' => now()]);

    metricHealth()->unavailable($account, ['clicks'], MetricUnavailableReason::MetricDeprecated);

    $collection = collectionFor($account->fresh());

    expect($collection['state'])->toBe(CollectionState::Partial)
        ->and($collection['reason'])->toBe(MetricUnavailableReason::MetricDeprecated->value)
        ->and($collection['remedy'])->toBeNull();
});

it('still offers a reconnect for a partial collection a reconnect would fix', function () {
    $account = Account::factory()->facebook()->for($this->space)->create(['analytics_fetched_at' => now()]);

    metricHealth()->unavailable($account, ['clicks'], MetricUnavailableReason::PermissionMissing);

    $collection = collectionFor($account->fresh());

    expect($collection['state'])->toBe(CollectionState::Partial)
        ->and($collection['remedy'])->toBe('reconnect');
});

it('serves a flagged metric as unavailable even while the social is paused', function () {
    config()->set('analytics.disabled_socials', ['x']);

    $account = Account::factory()->x()->for($this->space)->create(['analytics_fetched_at' => now()]);

    metricHealth()->unavailable($account, ['likes'], MetricUnavailableReason::MetricDeprecated);

    $likes = metricStatusFor($account->fresh(), 'likes');

    expect($likes['status'])->toBe(MetricStatus::Unavailable)
        ->and($likes['reason'])->toBe(MetricUnavailableReason::MetricDeprecated->value);
});

it('does not stamp a collection when the driver came back with nothing', function () {
    $account = Account::factory()->threads()->for($this->space)->create(['analytics_fetched_at' => null]);

    metricHealth()->unavailable($account, ['views'], MetricUnavailableReason::PermissionMissing);

    publishedPost($account);

    $driver = Mockery::mock(AnalyticsDriver::class);
    $driver->shouldReceive('fetch')->once()->andReturn([]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($driver);

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    $account->refresh();

    $collection = collectionFor($account);
    $views = metricStatusFor($account, 'views');

    expect($account->analytics_fetched_at)->toBeNull()
        ->and(metricHealth()->reasonFor($account, 'views'))->toBe(MetricUnavailableReason::PermissionMissing)
        ->and($collection['state'])->toBe(CollectionState::NeverCollected)
        ->and($collection['reason'])->toBe(MetricUnavailableReason::PermissionMissing->value)
        ->and($collection['remedy'])->toBe('reconnect')
        ->and($views['reason'])->toBe(MetricUnavailableReason::PermissionMissing->value)
        ->and($views['remedy'])->toBe('reconnect');
});

/**
 * The flag is what the reader can act on; "never collected" is what is left to
 * say when there is no flag. An Instagram account whose token lacks
 * instagram_manage_insights fails every insights call from its first run, so it
 * is flagged everywhere and stamped nowhere — and reading the stamp first told
 * it to wait for the next sync forever, offered no reconnect anywhere on the
 * page, and guaranteed every later run would leave it exactly where it was.
 */
it('names the recorded flag rather than the missing stamp when nothing ever collected', function () {
    $account = Account::factory()->instagram()->for($this->space)->create(['analytics_fetched_at' => null]);

    metricHealth()->unavailable(
        $account,
        ['reach', 'likes', 'comments', 'saved', 'shares', 'views', 'total_interactions'],
        MetricUnavailableReason::PermissionMissing,
    );

    $account->refresh();

    $collection = collectionFor($account);
    $likes = metricStatusFor($account, 'likes');

    expect($collection['state'])->toBe(CollectionState::NeverCollected)
        ->and($collection['reason'])->toBe(MetricUnavailableReason::PermissionMissing->value)
        ->and($collection['remedy'])->toBe('reconnect')
        ->and($likes['status'])->toBe(MetricStatus::Unavailable)
        ->and($likes['reason'])->toBe(MetricUnavailableReason::PermissionMissing->value)
        ->and($likes['remedy'])->toBe('reconnect');
});

it('still says nothing has been collected when nothing is flagged either', function () {
    $account = Account::factory()->threads()->for($this->space)->create(['analytics_fetched_at' => null]);

    $collection = collectionFor($account);

    expect($collection['state'])->toBe(CollectionState::NeverCollected)
        ->and($collection['reason'])->toBe(MetricUnavailableReason::NotCollectedYet->value)
        ->and($collection['remedy'])->toBe('wait');
});

/**
 * Meta's two real-world failure modes arrive together on the same Page: metrics
 * it removed in June 2026, and metrics a token predating
 * pages_read_user_content was never allowed to read. The deprecations are
 * written first and are usually the more numerous, so a next step picked by
 * frequency offered nothing at all — while every permission-flagged row
 * underneath said "reconnect", and reconnecting genuinely brings comments and
 * shares back.
 */
it('offers the remedy that works rather than the reason that is most common', function () {
    $account = Account::factory()->facebook()->for($this->space)->create(['analytics_fetched_at' => now()]);

    metricHealth()->unavailable($account, ['clicks', 'reach', 'impressions'], MetricUnavailableReason::MetricDeprecated);
    metricHealth()->unavailable($account->fresh(), ['comments', 'shares'], MetricUnavailableReason::PermissionMissing);

    $collection = collectionFor($account->fresh());

    expect($collection['state'])->toBe(CollectionState::Partial)
        ->and($collection['reason'])->toBe(MetricUnavailableReason::MetricDeprecated->value)
        ->and($collection['remedy'])->toBe('reconnect');
});

/**
 * The account snapshot and the post fetch succeed independently — a follower
 * count that came back while every per-post insights call threw is an ordinary
 * Monday, because the drivers swallow those and answer with an empty array. One
 * shared stamp let the snapshot's freshness speak for the posts too: the page
 * read "Synced just now" over views, likes and replies served as measured
 * zeros, which is the exact fabrication this layer exists to prevent.
 */
it('does not let an account snapshot vouch for post metrics that never came back', function () {
    $account = Account::factory()->threads()->for($this->space)->create(['analytics_fetched_at' => null]);

    publishedPost($account);

    $driver = Mockery::mock(AnalyticsDriver::class, AccountAnalyticsDriver::class);
    $driver->shouldReceive('fetchAccountMetrics')->once()->andReturn(['followers' => 1200]);
    $driver->shouldReceive('fetch')->once()->andReturn([]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($driver);

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    $account->refresh();

    $views = metricStatusFor($account, 'views');
    $followers = metricStatusFor($account, 'followers', MetricScope::Account);

    expect($account->analytics_fetched_at)->toBeNull()
        ->and($views['status'])->toBe(MetricStatus::Unavailable)
        ->and($views['reason'])->toBe(MetricUnavailableReason::NotCollectedYet->value)
        ->and($followers['status'])->toBe(MetricStatus::Ok)
        ->and(collectionFor($account)['state'])->not->toBe(CollectionState::NeverCollected);
});

/**
 * Both flags here were left by an earlier run, which is what
 * forgetScopedInstances() below stands in for — the queue worker drops the
 * scoped recorder before reserving each job, and only a later run than the one
 * that flagged a metric is allowed to clear it.
 */
it('stamps a collection when only the account metrics came back', function () {
    $account = Account::factory()->threads()->for($this->space)->create(['analytics_fetched_at' => null]);

    metricHealth()->unavailable($account, ['followers'], MetricUnavailableReason::PermissionMissing, MetricScope::Account);
    metricHealth()->unavailable($account, ['views'], MetricUnavailableReason::PermissionMissing);

    app()->forgetScopedInstances();

    publishedPost($account);

    $driver = Mockery::mock(AnalyticsDriver::class, AccountAnalyticsDriver::class);
    $driver->shouldReceive('fetchAccountMetrics')->once()->andReturn(['followers' => 1200]);
    $driver->shouldReceive('fetch')->once()->andReturn([]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('threads')->andReturn($driver);

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    $account->refresh();

    expect($account->analytics_account_fetched_at)->not->toBeNull()
        ->and(collectionFor($account)['last_collected_at'])->not->toBeNull()
        ->and(collectionFor($account)['state'])->not->toBe(CollectionState::NeverCollected)
        ->and(array_keys($account->analytics_metric_health))->toBe(['post:views']);
});

/**
 * The generation token is global: one bust evicts every cached report for every
 * space in the install. Facebook flags the same missing pages_read_user_content
 * from inside its per-post loop, so an unguarded re-flag minted ~90 fresh
 * tokens per fetch cycle and nobody's page, REST call or MCP call could hit the
 * six-hour cache. Re-flagging is identical only because the `since` branch
 * keeps the original timestamp, which is what the stored map is compared on.
 */
it('does not bust every cached report when a driver re-flags the same reason', function () {
    $account = Account::factory()->facebook()->for($this->space)->create(['analytics_fetched_at' => now()]);

    metricHealth()->unavailable($account, ['comments', 'shares'], MetricUnavailableReason::PermissionMissing);

    $generation = ReportCache::generation();

    metricHealth()->unavailable($account, ['comments', 'shares'], MetricUnavailableReason::PermissionMissing);
    metricHealth()->unavailable($account->fresh(), ['comments', 'shares'], MetricUnavailableReason::PermissionMissing);

    expect(ReportCache::generation())->toBe($generation)
        ->and(metricHealth()->reasonFor($account->fresh(), 'comments'))
        ->toBe(MetricUnavailableReason::PermissionMissing);
});

it('busts every cached report when a flag is new or its reason changed', function () {
    $account = Account::factory()->facebook()->for($this->space)->create(['analytics_fetched_at' => now()]);

    metricHealth()->unavailable($account, ['comments'], MetricUnavailableReason::PermissionMissing);

    $flagged = ReportCache::generation();

    metricHealth()->unavailable($account, ['shares'], MetricUnavailableReason::PermissionMissing);

    $widened = ReportCache::generation();

    metricHealth()->unavailable($account, ['comments'], MetricUnavailableReason::MetricDeprecated);

    expect($widened)->not->toBe($flagged)
        ->and(ReportCache::generation())->not->toBe($widened);
});

/**
 * The keys a fetch reports as collected are unioned across every post it read,
 * which is right for deciding whether a metric exists at all and useless as
 * evidence about the posts the platform refused. Meta answering comments and
 * shares for some posts and 400ing on others is the ordinary case, and it used
 * to delete the flag the driver had written seconds earlier in the same job —
 * so Interactions and engagement rate went back to reading `ok` over the
 * refused posts coalescing to zero, with no banner and no reconnect anywhere
 * on the page.
 */
it('keeps a flag written during this run when other posts collected the same metric', function () {
    $account = Account::factory()->facebook()->for($this->space)->create(['analytics_fetched_at' => null]);

    $refused = publishedPost($account);
    $answered = publishedPost($account);

    $driver = Mockery::mock(AnalyticsDriver::class);
    $driver->shouldReceive('fetch')->once()->andReturnUsing(function () use ($account, $refused, $answered) {
        metricHealth()->unavailable($account, ['comments', 'shares'], MetricUnavailableReason::PermissionMissing);

        return [
            $refused->id => ['likes' => 3],
            $answered->id => ['likes' => 5, 'comments' => 2, 'shares' => 1],
        ];
    });

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldReceive('driver')->with('facebook')->andReturn($driver);

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    $account->refresh();

    expect(metricHealth()->reasonFor($account, 'comments'))->toBe(MetricUnavailableReason::PermissionMissing)
        ->and(metricHealth()->reasonFor($account, 'shares'))->toBe(MetricUnavailableReason::PermissionMissing)
        ->and(metricStatusFor($account, 'comments')['status'])->toBe(MetricStatus::Unavailable)
        ->and(metricStatusFor($account, 'likes')['status'])->toBe(MetricStatus::Ok);
});

/**
 * The in-run protection above must not outlive the run that earned it, or a
 * reconnected Page keeps claiming permission_missing forever. The
 * forgetScopedInstances() call is how a new job gets a new recorder — the queue
 * worker makes it before reserving each job — so this is the second run.
 */
it('clears a flag from an earlier run once a later run collects the metric', function () {
    $account = Account::factory()->facebook()->for($this->space)->create(['analytics_fetched_at' => now()]);

    metricHealth()->unavailable($account, ['comments', 'shares'], MetricUnavailableReason::PermissionMissing);

    app()->forgetScopedInstances();

    metricHealth()->collected($account->fresh(), ['likes', 'comments', 'shares']);

    expect(metricHealth()->reasonFor($account->fresh(), 'comments'))->toBeNull()
        ->and(metricHealth()->reasonFor($account->fresh(), 'shares'))->toBeNull();
});

it('backfills the collection stamp from a post snapshot already on disk', function () {
    $account = Account::factory()->threads()->for($this->space)->create(['analytics_fetched_at' => null]);
    $post = publishedPost($account, ['analytics' => ['views' => 5]]);

    MetricSnapshot::factory()->create([
        'subject_type' => $post->getMorphClass(),
        'subject_id' => $post->id,
        'date' => now()->subDays(3)->toDateString(),
    ]);

    healthMigration()->backfillFetchedAt();

    expect($account->fresh()->analytics_fetched_at?->toDateString())
        ->toBe(now()->subDays(3)->toDateString());
});

it('backfills the collection stamp from an account snapshot already on disk', function () {
    $account = Account::factory()->threads()->for($this->space)->create(['analytics_fetched_at' => null]);

    MetricSnapshot::factory()->create([
        'subject_type' => $account->getMorphClass(),
        'subject_id' => $account->id,
        'date' => now()->subDays(2)->toDateString(),
        'metrics' => ['followers' => 10],
    ]);

    healthMigration()->backfillFetchedAt();

    expect($account->fresh()->analytics_fetched_at?->toDateString())
        ->toBe(now()->subDays(2)->toDateString());
});

it('falls back to when a post analytics blob was last written', function () {
    $account = Account::factory()->threads()->for($this->space)->create(['analytics_fetched_at' => null]);

    publishedPost($account, [
        'analytics' => ['views' => 5],
        'updated_at' => now()->subDays(5),
    ]);

    healthMigration()->backfillFetchedAt();

    expect($account->fresh()->analytics_fetched_at?->toDateString())
        ->toBe(now()->subDays(5)->toDateString());
});

it('leaves an account with no evidence of collection unstamped', function () {
    $account = Account::factory()->threads()->for($this->space)->create(['analytics_fetched_at' => null]);

    publishedPost($account, ['analytics' => null]);

    healthMigration()->backfillFetchedAt();

    expect($account->fresh()->analytics_fetched_at)->toBeNull();
});

/**
 * The scope split ships with the account stamp empty, so without a backfill
 * every account that has been snapshotting followers for months would read as
 * never having collected them until its next run.
 */
it('backfills the account-scope stamp from the account snapshots on disk', function () {
    $account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
        'analytics_account_fetched_at' => null,
    ]);

    MetricSnapshot::factory()->create([
        'subject_type' => $account->getMorphClass(),
        'subject_id' => $account->id,
        'date' => now()->subDays(2)->toDateString(),
        'metrics' => ['followers' => 10],
    ]);

    accountStampMigration()->backfillAccountFetchedAt();

    expect($account->fresh()->analytics_account_fetched_at?->toDateString())
        ->toBe(now()->subDays(2)->toDateString());
});

it('leaves the account scope unstamped when only its posts ever collected', function () {
    $account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
        'analytics_account_fetched_at' => null,
    ]);

    $post = publishedPost($account, ['analytics' => ['views' => 5]]);

    MetricSnapshot::factory()->create([
        'subject_type' => $post->getMorphClass(),
        'subject_id' => $post->id,
        'date' => now()->subDay()->toDateString(),
    ]);

    accountStampMigration()->backfillAccountFetchedAt();

    expect($account->fresh()->analytics_account_fetched_at)->toBeNull();
});

it('never moves a collection stamp it has already written', function () {
    $account = Account::factory()->threads()->for($this->space)->create(['analytics_fetched_at' => null]);
    $post = publishedPost($account, ['analytics' => ['views' => 5]]);

    MetricSnapshot::factory()->create([
        'subject_type' => $post->getMorphClass(),
        'subject_id' => $post->id,
        'date' => now()->subDays(3)->toDateString(),
    ]);

    healthMigration()->backfillFetchedAt();

    $stamped = $account->fresh()->analytics_fetched_at;

    MetricSnapshot::factory()->create([
        'subject_type' => $post->getMorphClass(),
        'subject_id' => $post->id,
        'date' => now()->toDateString(),
    ]);

    healthMigration()->backfillFetchedAt();

    expect($account->fresh()->analytics_fetched_at->eq($stamped))->toBeTrue();
});
