<?php

use App\Jobs\FetchPostAnalytics;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Drivers\XAnalyticsDriver;
use App\Services\OAuth\OAuthManager;
use Illuminate\Support\Facades\Queue;

/**
 * A social is switched off by leaving its OAuth keys unset, and that switches
 * its analytics off with it: without the keys its tokens cannot be refreshed.
 */
it('drops a social without OAuth keys from the supported list', function () {
    disableSocial('x');

    $supported = app(AnalyticsManager::class)->supported();

    expect($supported)->not->toContain('x')
        ->and($supported)->toContain('threads');
});

it('keeps every social supported when every one has its keys', function () {
    expect(app(AnalyticsManager::class)->supported())
        ->toBe(['instagram', 'threads', 'tiktok', 'facebook', 'pinterest', 'x', 'linkedin', 'youtube']);
});

it('still resolves the driver of a disabled social for backoffice debugging', function () {
    disableSocial('x');

    expect(app(AnalyticsManager::class)->driver('x'))->toBeInstanceOf(XAnalyticsDriver::class);
});

it('does not dispatch analytics jobs for accounts on a disabled social', function () {
    disableSocial('x');

    Queue::fake();

    $disabled = Account::factory()->x()->create();
    $enabled = Account::factory()->threads()->create();

    $this->artisan('analytics:fetch')->assertSuccessful();

    Queue::assertNotPushed(FetchPostAnalytics::class, fn (FetchPostAnalytics $job) => $job->account->is($disabled));
    Queue::assertPushed(FetchPostAnalytics::class, fn (FetchPostAnalytics $job) => $job->account->is($enabled));
});

it('dispatches analytics jobs for x accounts when x has its keys', function () {
    Queue::fake();

    $account = Account::factory()->x()->create();

    $this->artisan('analytics:fetch')->assertSuccessful();

    Queue::assertPushed(FetchPostAnalytics::class, fn (FetchPostAnalytics $job) => $job->account->is($account));
});

it('no-ops an already queued job once its social is disabled', function () {
    disableSocial('x');

    $account = Account::factory()->x()->create();

    Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'tweet-123'],
    ]);

    $manager = Mockery::mock(AnalyticsManager::class);
    $manager->shouldNotReceive('driver');

    (new FetchPostAnalytics($account))->handle($manager, app(OAuthManager::class));

    expect(Post::whereNotNull('analytics')->count())->toBe(0);
});
