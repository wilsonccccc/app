<?php

use App\Jobs\FetchPostAnalytics;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\AnalyticsManager;
use App\Services\OAuth\OAuthManager;
use Illuminate\Support\Facades\Queue;

it('drops disabled socials from the supported list', function () {
    config(['analytics.disabled_socials' => ['x']]);

    $supported = app(AnalyticsManager::class)->supported();

    expect($supported)->not->toContain('x')
        ->and($supported)->toContain('threads');
});

it('keeps every social supported when nothing is disabled', function () {
    config(['analytics.disabled_socials' => []]);

    expect(app(AnalyticsManager::class)->supported())->toContain('x');
});

it('still resolves the driver of a disabled social for backoffice debugging', function () {
    config(['analytics.disabled_socials' => ['x']]);

    expect(app(AnalyticsManager::class)->driver('x'))->toBeInstanceOf(App\Services\Analytics\Drivers\XAnalyticsDriver::class);
});

it('does not dispatch analytics jobs for accounts on a disabled social', function () {
    config(['analytics.disabled_socials' => ['x']]);

    Queue::fake();

    $disabled = Account::factory()->x()->create();
    $enabled = Account::factory()->threads()->create();

    $this->artisan('analytics:fetch')->assertSuccessful();

    Queue::assertNotPushed(FetchPostAnalytics::class, fn (FetchPostAnalytics $job) => $job->account->is($disabled));
    Queue::assertPushed(FetchPostAnalytics::class, fn (FetchPostAnalytics $job) => $job->account->is($enabled));
});

it('no-ops an already queued job once its social is disabled', function () {
    config(['analytics.disabled_socials' => ['x']]);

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
