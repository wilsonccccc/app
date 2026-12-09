<?php

use App\Models\Account;
use App\Models\Space;
use App\Services\PlatformStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Cache::flush();
});

function healthyMetaStatus(): string
{
    return <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <rss version="2.0">
          <channel>
            <title>Graph API Status</title>
          </channel>
        </rss>
        XML;
}

/** @return array<string, mixed> */
function healthyPinterestStatus(): array
{
    return [
        'status' => ['indicator' => 'none'],
        'components' => [
            ['name' => 'The Pinterest API', 'status' => 'operational'],
            ['name' => 'Content and Core Endpoints', 'status' => 'operational'],
        ],
        'incidents' => [],
    ];
}

/** @return array<string, mixed> */
function healthyLinkedInStatus(): array
{
    return [
        'status' => ['indicator' => 'none'],
        'incidents' => [],
    ];
}

/** @return array<string, mixed> */
function healthyXStatus(): array
{
    return [
        'overall' => 'operational',
        'atla' => [
            'endpoints' => [
                ['route' => 'createPosts', 'status' => 'operational'],
                ['route' => 'mediaUpload', 'status' => 'operational'],
            ],
        ],
    ];
}

/** @param array<string, mixed>|string $pinterest */
function fakePlatformStatuses(
    string $meta,
    array|string $pinterest,
    array $linkedin,
    array $x,
): void {
    Http::fake([
        config('platform-status.sources.meta.url') => Http::response($meta),
        config('platform-status.sources.pinterest.url') => Http::response($pinterest),
        config('platform-status.sources.linkedin.url') => Http::response($linkedin),
        config('platform-status.sources.x.url') => Http::response($x),
    ]);
}

it('normalizes publishing incidents from every supported status source', function () {
    $meta = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <rss version="2.0">
          <channel>
            <title>Graph API Status</title>
            <item><title>Graph API disruption</title></item>
          </channel>
        </rss>
        XML;
    $pinterest = healthyPinterestStatus();
    $pinterest['components'][1]['status'] = 'partial_outage';
    $linkedin = healthyLinkedInStatus();
    $linkedin['status']['indicator'] = 'major';
    $x = healthyXStatus();
    $x['overall'] = 'degraded';

    fakePlatformStatuses($meta, $pinterest, $linkedin, $x);

    $this->artisan('platforms:poll-status')
        ->expectsOutput('Updated 4 platform status source(s).')
        ->assertSuccessful();

    foreach (['meta', 'pinterest', 'linkedin', 'x'] as $source) {
        expect(Cache::get(PlatformStatus::cacheKey($source)))
            ->status->toBe('degraded')
            ->status_url->toBe(config("platform-status.sources.{$source}.status_url"));
    }

    Http::assertSentCount(4);
});

it('ignores an unrelated Pinterest component incident', function () {
    $pinterest = healthyPinterestStatus();
    $pinterest['status']['indicator'] = 'major';
    $pinterest['components'][] = ['name' => 'Ads Manager — Billing', 'status' => 'major_outage'];

    fakePlatformStatuses(healthyMetaStatus(), $pinterest, healthyLinkedInStatus(), healthyXStatus());

    $this->artisan('platforms:poll-status')->assertSuccessful();

    expect(Cache::get(PlatformStatus::cacheKey('pinterest')))->status->toBe('operational');
});

it('uses the X overall state for alerts and keeps endpoint telemetry on the status page', function () {
    $x = healthyXStatus();
    $x['atla']['endpoints'][1]['status'] = 'degraded';

    fakePlatformStatuses(healthyMetaStatus(), healthyPinterestStatus(), healthyLinkedInStatus(), $x);

    $this->artisan('platforms:poll-status')->assertSuccessful();

    $space = Space::factory()->create();
    Account::factory()->for($space)->x()->create();
    $xProvider = collect(app(PlatformStatus::class)->providerStatuses())
        ->firstWhere('id', 'x');

    expect(Cache::get(PlatformStatus::cacheKey('x')))
        ->status->toBe('operational')
        ->notices->toBe(['Media uploads telemetry is degraded.'])
        ->and(app(PlatformStatus::class)->incidentsFor($space))->toBe([])
        ->and($xProvider['status'])->toBe('operational')
        ->and($xProvider['notices'])->toBe(['Media uploads telemetry is degraded.']);
});

it('updates the other sources and keeps a fresh cached answer when one poll fails', function () {
    $previous = [
        'status' => 'degraded',
        'status_url' => config('platform-status.sources.meta.status_url'),
        'checked_at' => now()->subMinute()->toIso8601String(),
    ];
    Cache::put(PlatformStatus::cacheKey('meta'), $previous, now()->addMinutes(15));

    Http::fake(function (Request $request) {
        return match ($request->url()) {
            config('platform-status.sources.meta.url') => throw new ConnectionException('Meta timed out'),
            config('platform-status.sources.pinterest.url') => Http::response(healthyPinterestStatus()),
            config('platform-status.sources.linkedin.url') => Http::response(healthyLinkedInStatus()),
            config('platform-status.sources.x.url') => Http::response(healthyXStatus()),
        };
    });

    $this->artisan('platforms:poll-status')
        ->expectsOutput('Updated 3 platform status source(s).')
        ->expectsOutput('Could not update 1 platform status source(s); fresh cached answers were kept.')
        ->assertSuccessful();

    expect(Cache::get(PlatformStatus::cacheKey('meta')))->toBe($previous)
        ->and(Cache::get(PlatformStatus::cacheKey('linkedin')))->status->toBe('operational');
});

it('shares incidents only for platforms connected to the current space', function () {
    $space = Space::factory()->create();
    Account::factory()->for($space)->instagram()->create();
    Account::factory()->for($space)->pinterest()->create();

    Cache::put(PlatformStatus::cacheKey('meta'), [
        'status' => 'degraded',
        'status_url' => config('platform-status.sources.meta.status_url'),
        'checked_at' => now()->toIso8601String(),
    ], now()->addMinutes(15));
    Cache::put(PlatformStatus::cacheKey('linkedin'), [
        'status' => 'degraded',
        'status_url' => config('platform-status.sources.linkedin.status_url'),
        'checked_at' => now()->toIso8601String(),
    ], now()->addMinutes(15));

    $props = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->viewData('page')['props'];

    expect($props['platform_incidents'])
        ->toHaveCount(1)
        ->sequence(fn ($incident) => $incident
            ->platform->toBe('instagram')
            ->name->toBe('Instagram')
            ->source->toBe('meta')
            ->source_url->toBe(config('platform-status.sources.meta.status_url')));
});

it('stops sharing an incident after its source cache expires', function () {
    $space = Space::factory()->create();
    Account::factory()->for($space)->linkedin()->create();

    Cache::put(PlatformStatus::cacheKey('linkedin'), [
        'status' => 'degraded',
        'status_url' => config('platform-status.sources.linkedin.status_url'),
        'checked_at' => now()->toIso8601String(),
    ], now()->addMinute());

    $this->travel(2)->minutes();

    expect(app(PlatformStatus::class)->incidentsFor($space))->toBe([]);
});

it('exposes fresh provider answers and unknown checks on the public status page', function () {
    Cache::put(PlatformStatus::cacheKey('meta'), [
        'status' => 'degraded',
        'status_url' => config('platform-status.sources.meta.status_url'),
        'checked_at' => '2026-09-10T12:00:00+00:00',
    ], now()->addMinutes(15));
    Cache::put(PlatformStatus::cacheKey('pinterest'), [
        'status' => 'operational',
        'status_url' => config('platform-status.sources.pinterest.status_url'),
        'checked_at' => '2026-09-10T12:01:00+00:00',
    ], now()->addMinutes(15));

    $this->get('/status')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('status')
            ->has('providers', 4)
            ->where('providers.0.id', 'meta')
            ->where('providers.0.name', 'Meta')
            ->where('providers.0.status', 'degraded')
            ->where('providers.0.platforms', ['Threads', 'Instagram', 'Facebook'])
            ->where('providers.0.checked_at', '2026-09-10T12:00:00+00:00')
            ->where('providers.1.id', 'pinterest')
            ->where('providers.1.status', 'operational')
            ->where('providers.2.id', 'linkedin')
            ->where('providers.2.status', 'unknown')
            ->where('providers.2.checked_at', null)
            ->where('providers.3.id', 'x')
            ->where('providers.3.status', 'unknown'));
});
