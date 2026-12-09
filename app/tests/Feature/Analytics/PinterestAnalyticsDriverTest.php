<?php

use App\Enums\Analytics\CollectionState;
use App\Enums\Analytics\MetricStatus;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Drivers\PinterestAnalyticsDriver;
use App\Services\Analytics\Reporting\CollectionStatus;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->account = Account::factory()->pinterest()->create();
    $this->driver = app(PinterestAnalyticsDriver::class);
});

/**
 * The recorded reason per flagged metric, dropping the `since` timestamp so an
 * expectation reads as the claim being made.
 *
 * @return array<string, string>
 */
function pinterestMetricReasons(Account $account): array
{
    return collect($account->refresh()->analytics_metric_health ?? [])
        ->map(fn (array $entry): string => $entry['reason'])
        ->all();
}

it('fetches summary metrics for a pin', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-1'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-1/analytics*' => Http::response([
            'all' => [
                'summary_metrics' => [
                    'IMPRESSION' => 150,
                    'SAVE' => 8,
                    'PIN_CLICK' => 14,
                    'OUTBOUND_CLICK' => 3,
                ],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->toBe([
        'impressions' => 150,
        'saves' => 8,
        'pin_clicks' => 14,
        'outbound_clicks' => 3,
    ]);
});

it('skips posts without platform id', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => null,
    ]);

    Http::fake();

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toBeEmpty();
    Http::assertNothingSent();
});

it('fetches analytics for multiple pins', function () {
    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-a'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-b'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-a/analytics*' => Http::response([
            'all' => ['summary_metrics' => ['IMPRESSION' => 200, 'SAVE' => 10, 'PIN_CLICK' => 0, 'OUTBOUND_CLICK' => 0]],
        ]),
        'api.pinterest.com/v5/pins/pin-b/analytics*' => Http::response([
            'all' => ['summary_metrics' => ['IMPRESSION' => 300, 'SAVE' => 0, 'PIN_CLICK' => 5, 'OUTBOUND_CLICK' => 1]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toHaveCount(2)
        ->and($results[$post1->id]['impressions'])->toBe(200)
        ->and($results[$post1->id]['saves'])->toBe(10)
        ->and($results[$post2->id]['impressions'])->toBe(300)
        ->and($results[$post2->id]['pin_clicks'])->toBe(5);
});

it('skips failed api calls and continues with remaining pins', function () {
    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-bad'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-good'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-bad/analytics*' => Http::response(['error' => 'no'], 400),
        'api.pinterest.com/v5/pins/pin-good/analytics*' => Http::response([
            'all' => ['summary_metrics' => ['IMPRESSION' => 99, 'SAVE' => 1, 'PIN_CLICK' => 0, 'OUTBOUND_CLICK' => 0]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toHaveCount(1)
        ->and($results)->not->toHaveKey($post1->id)
        ->and($results[$post2->id]['impressions'])->toBe(99);
});

it('reports failed api calls to the exception handler', function () {
    Exceptions::fake();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-bad'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-bad/analytics*' => Http::response(['error' => 'no'], 400),
    ]);

    $this->driver->fetch($this->account, collect([$post]));

    Exceptions::assertReported(RequestException::class);
});

it('ignores unknown metric names in summary', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-x'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-x/analytics*' => Http::response([
            'all' => ['summary_metrics' => ['IMPRESSION' => 10, 'UNKNOWN_METRIC' => 999]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->toBe(['impressions' => 10]);
});

it('omits the post entirely when api returns no summary', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-empty'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-empty/analytics*' => Http::response(['all' => []]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->not->toHaveKey($post->id);
});

it('returns empty array when no posts given', function () {
    Http::fake();

    $results = $this->driver->fetch($this->account, collect());

    expect($results)->toBeEmpty();
    Http::assertNothingSent();
});

it('fetches account metrics', function () {
    Http::fake([
        'api.pinterest.com/v5/user_account' => Http::response([
            'follower_count' => 800,
            'following_count' => 120,
            'monthly_views' => 45000,
            'pin_count' => 300,
            'board_count' => 12,
        ]),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([
        'followers' => 800,
        'following' => 120,
        'monthly_views' => 45000,
        'pins' => 300,
        'boards' => 12,
    ]);
});

it('returns no account metrics and reports when the api call fails', function () {
    Exceptions::fake();

    Http::fake([
        'api.pinterest.com/*' => Http::response(['error' => 'nope'], 400),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([]);

    Exceptions::assertReported(RequestException::class);
});

/**
 * Everything below is about the difference between a metric Pinterest refused
 * and a metric that was genuinely zero. On disk the two are identical, so a
 * refusal the driver failed to record is served as a measured zero — and these
 * are 90-day rolling counters, where a small or falling number is ordinary and
 * nothing about the value itself gives the fabrication away.
 */
it('flags every post metric and aborts the run when pinterest refuses the token', function () {
    Exceptions::fake();

    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-2'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-1/analytics*' => Http::response([
            'code' => 7,
            'message' => 'You are not permitted to access that resource.',
        ], 403),
        'api.pinterest.com/v5/pins/pin-2/analytics*' => Http::response([
            'all' => ['summary_metrics' => ['IMPRESSION' => 10, 'SAVE' => 1, 'PIN_CLICK' => 0, 'OUTBOUND_CLICK' => 0]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toBeEmpty();
    Http::assertSentCount(1);
    Exceptions::assertNothingReported();

    // The abort skips every remaining pin, so the whole post-scope catalogue is
    // uncollected and must say so rather than read as a run of zeroes.
    expect(pinterestMetricReasons($this->account))->toBe([
        'post:impressions' => 'permission_missing',
        'post:saves' => 'permission_missing',
        'post:pin_clicks' => 'permission_missing',
        'post:outbound_clicks' => 'permission_missing',
    ]);
});

it('flags every post metric when the token itself is rejected', function () {
    Exceptions::fake();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-1'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-1/analytics*' => Http::response([
            'code' => 2,
            'message' => 'Authentication failed.',
        ], 401),
    ]);

    expect($this->driver->fetch($this->account, collect([$post])))->toBeEmpty()
        ->and(pinterestMetricReasons($this->account))->toBe([
            'post:impressions' => 'permission_missing',
            'post:saves' => 'permission_missing',
            'post:pin_clicks' => 'permission_missing',
            'post:outbound_clicks' => 'permission_missing',
        ]);

    Exceptions::assertNothingReported();
});

it('flags the requested metrics as deprecated when pinterest rejects the metric types', function () {
    Exceptions::fake();

    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-2'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/*/analytics*' => Http::response([
            'code' => 1,
            'message' => "Parameter 'metric_types' has an invalid value: OUTBOUND_CLICK",
        ], 400),
    ]);

    expect($this->driver->fetch($this->account, collect([$post1, $post2])))->toBeEmpty()
        ->and(pinterestMetricReasons($this->account))->toBe([
            'post:impressions' => 'metric_deprecated',
            'post:saves' => 'metric_deprecated',
            'post:pin_clicks' => 'metric_deprecated',
            'post:outbound_clicks' => 'metric_deprecated',
        ]);

    // Every pin asks for the same metric_types, so there is nothing left to try.
    Http::assertSentCount(1);
    Exceptions::assertNothingReported();
});

/**
 * A rate limit or a Pinterest outage comes back on the next four-hourly cycle,
 * so a flag raised for one would outlive the problem it described and tell the
 * reader to reconnect a connection that was never broken.
 */
it('does not flag anything when the failure is transient', function () {
    Exceptions::fake();

    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-limited'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-down'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-limited/analytics*' => Http::response(['code' => 29, 'message' => 'Rate limit exceeded'], 429),
        'api.pinterest.com/v5/pins/pin-down/analytics*' => Http::response(['message' => 'Internal server error'], 500),
    ]);

    expect($this->driver->fetch($this->account, collect([$post1, $post2])))->toBeEmpty()
        ->and($this->account->refresh()->analytics_metric_health)->toBeNull();

    // Neither pin aborted the run, and neither is worth a Sentry report.
    Http::assertSentCount(2);
    Exceptions::assertNothingReported();
});

/**
 * These are 90-day rolling counters, so a key Pinterest omits from a summary it
 * did answer is not a refusal: a pin with no destination link has no outbound
 * clicks to report, and a fresh pin has nothing yet. Flagging on absence would
 * mark healthy metrics broken on ordinary pins.
 */
it('does not flag a metric pinterest simply left out of a summary it answered', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-linkless'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-linkless/analytics*' => Http::response([
            'all' => ['summary_metrics' => ['IMPRESSION' => 40, 'SAVE' => 0, 'PIN_CLICK' => 2]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->toBe(['impressions' => 40, 'saves' => 0, 'pin_clicks' => 2])
        ->and($this->account->refresh()->analytics_metric_health)->toBeNull();
});

/**
 * The whole point of recording the refusal: the report layer has a stamp from an
 * earlier successful run, so without a flag it serves impressions as a measured
 * zero under an "Ok" status and offers the reader nothing to do about it.
 */
it('serves a refused metric as unavailable rather than as a measured zero', function () {
    $this->account->forceFill(['analytics_fetched_at' => now()->subHours(4)])->save();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'pin-1'],
    ]);

    Http::fake([
        'api.pinterest.com/v5/pins/pin-1/analytics*' => Http::response([
            'code' => 7,
            'message' => 'You are not permitted to access that resource.',
        ], 403),
    ]);

    $this->driver->fetch($this->account, collect([$post]));

    $account = $this->account->fresh();
    $collection = app(CollectionStatus::class)->for($account, app(AnalyticsManager::class)->metricSet($account));
    $impressions = app(CollectionStatus::class)->forMetric($account, 'impressions', $collection['state']);

    expect($collection['state'])->toBe(CollectionState::Partial)
        ->and($collection['reason'])->toBe(MetricUnavailableReason::PermissionMissing->value)
        ->and($collection['remedy'])->toBe('reconnect')
        ->and($impressions['status'])->toBe(MetricStatus::Unavailable)
        ->and($impressions['reason'])->toBe(MetricUnavailableReason::PermissionMissing->value)
        ->and($impressions['remedy'])->toBe('reconnect');
});
