<?php

use App\Enums\Analytics\MetricAccumulation;
use App\Enums\Analytics\MetricScope;
use App\Enums\Analytics\MetricUnit;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\Drivers\YouTubeAnalyticsDriver;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    /**
     * Built inline rather than from `Account::factory()->youtube()`: the sid is
     * asserted on below, and the factory randomises it.
     */
    $this->account = Account::factory()->create([
        'social' => 'youtube',
        'sid' => 'UCabcdefghijklmnopqrstuv',
        'session' => json_encode([
            'access_token' => 'fake-youtube-token',
            'expires_at' => now()->addHour()->toIso8601String(),
            'refresh_token' => 'fake-youtube-refresh',
        ]),
    ]);

    $this->driver = app(YouTubeAnalyticsDriver::class);
});

/**
 * A published post on the account under test, carrying the video id YouTube
 * will be asked about.
 */
function youtubePost(Account $account, ?string $videoId): Post
{
    return Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => $videoId === null ? null : ['platform_id' => $videoId],
    ]);
}

/**
 * The recorded reason per flagged metric, dropping the `since` timestamp so an
 * expectation reads as the claim being made.
 *
 * @return array<string, string>
 */
function youtubeMetricReasons(Account $account): array
{
    return collect($account->refresh()->analytics_metric_health ?? [])
        ->map(fn (array $entry): string => $entry['reason'])
        ->all();
}

it('maps video statistics onto post metrics', function () {
    $post = youtubePost($this->account, 'vid-1');

    Http::fake([
        'www.googleapis.com/youtube/v3/videos*' => Http::response([
            'items' => [[
                'id' => 'vid-1',
                'statistics' => [
                    'viewCount' => '15230',
                    'likeCount' => '412',
                    'commentCount' => '37',
                    'favoriteCount' => '0',
                ],
            ]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    // YouTube serialises every counter as a quoted string, and favoriteCount is
    // a deprecated structural zero that must never reach the catalogue.
    expect($results[$post->id])->toBe([
        'views' => 15230,
        'likes' => 412,
        'comments' => 37,
    ]);
});

it('asks about every video in one call', function () {
    $posts = collect(['vid-a', 'vid-b', 'vid-c'])->map(fn (string $id) => youtubePost($this->account, $id));

    Http::fake([
        'www.googleapis.com/youtube/v3/videos*' => Http::response([
            'items' => [
                ['id' => 'vid-a', 'statistics' => ['viewCount' => '10', 'likeCount' => '1', 'commentCount' => '0']],
                ['id' => 'vid-b', 'statistics' => ['viewCount' => '20', 'likeCount' => '2', 'commentCount' => '1']],
                ['id' => 'vid-c', 'statistics' => ['viewCount' => '30', 'likeCount' => '3', 'commentCount' => '2']],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, $posts);

    expect($results)->toHaveCount(3)
        ->and($results[$posts[1]->id])->toBe(['views' => 20, 'likes' => 2, 'comments' => 1]);

    // One call for the whole run: videos.list costs a quota unit per call, not
    // per id, so a call per post would burn the project's daily allowance.
    Http::assertSentCount(1);

    Http::assertSent(fn ($request) => $request['part'] === 'statistics'
        && $request['id'] === 'vid-a,vid-b,vid-c');
});

/**
 * Two rows can name the same video — a retried publish, or the same clip
 * scheduled to the channel twice. Keying the map one post deep left every row
 * but the last showing no views, likes or comments forever, and because nothing
 * flags a video this call did not answer for, the page read that absence as a
 * measured zero rather than as something uncollected.
 */
it('gives every post naming the same video its statistics', function () {
    $first = youtubePost($this->account, 'vid-shared');
    $second = youtubePost($this->account, 'vid-shared');

    Http::fake([
        'www.googleapis.com/youtube/v3/videos*' => Http::response([
            'items' => [
                ['id' => 'vid-shared', 'statistics' => ['viewCount' => '42', 'likeCount' => '7', 'commentCount' => '1']],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$first, $second]));

    expect($results)->toHaveKey($first->id)
        ->and($results)->toHaveKey($second->id)
        ->and($results[$first->id])->toBe($results[$second->id]);

    Http::assertSent(fn ($request) => $request['id'] === 'vid-shared');
});

it('chunks the ids at fifty per call', function () {
    $posts = collect(range(1, 51))->map(fn (int $i) => youtubePost($this->account, "vid-{$i}"));

    Http::fake([
        'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => []]),
    ]);

    $this->driver->fetch($this->account, $posts);

    Http::assertSentCount(2);
});

it('leaves out a post youtube did not answer for', function () {
    $answered = youtubePost($this->account, 'vid-known');
    $missing = youtubePost($this->account, 'vid-deleted');

    Http::fake([
        'www.googleapis.com/youtube/v3/videos*' => Http::response([
            'items' => [
                ['id' => 'vid-known', 'statistics' => ['viewCount' => '5', 'likeCount' => '0', 'commentCount' => '0']],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$answered, $missing]));

    expect($results)->toHaveCount(1)
        ->and($results)->not->toHaveKey($missing->id);
});

it('skips posts with no stored video id', function () {
    $post = youtubePost($this->account, null);

    Http::fake();

    expect($this->driver->fetch($this->account, collect([$post])))->toBeEmpty();

    Http::assertNothingSent();
});

/**
 * A video with comments disabled omits commentCount, and a video with likes
 * hidden omits likeCount. Writing a zero there would be a fabrication that
 * survives forever, because the collection job merges each run into the stored
 * blob and never overwrites a value with an absence.
 */
it('writes no key for a statistic the video omits and flags nothing', function () {
    $post = youtubePost($this->account, 'vid-nocomments');

    Http::fake([
        'www.googleapis.com/youtube/v3/videos*' => Http::response([
            'items' => [[
                'id' => 'vid-nocomments',
                'statistics' => ['viewCount' => '900', 'likeCount' => '12'],
            ]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->toBe(['views' => 900, 'likes' => 12])
        ->and($this->account->refresh()->analytics_metric_health)->toBeNull();
});

it('fetches channel statistics', function () {
    Http::fake([
        'www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [[
                'id' => 'UCabcdefghijklmnopqrstuv',
                'statistics' => [
                    'viewCount' => '1250000',
                    'subscriberCount' => '8420',
                    'hiddenSubscriberCount' => false,
                    'videoCount' => '96',
                ],
            ]],
        ]),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([
        'subscribers' => 8420,
        'channel_views' => 1250000,
        'videos' => 96,
    ]);

    Http::assertSent(fn ($request) => $request['part'] === 'statistics' && $request['mine'] === 'true');
});

/**
 * No scope makes a channel un-hide its subscriber count, so the metric is
 * recorded as NotSupported rather than PermissionMissing — offering a reconnect
 * that cannot work is worse than saying plainly that YouTube will not report it.
 */
it('omits a hidden subscriber count and records it as unsupported', function () {
    Http::fake([
        'www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [[
                'statistics' => [
                    'viewCount' => '3000',
                    'subscriberCount' => '0',
                    'hiddenSubscriberCount' => true,
                    'videoCount' => '11',
                ],
            ]],
        ]),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([
        'channel_views' => 3000,
        'videos' => 11,
    ]);

    expect(youtubeMetricReasons($this->account))->toBe([
        'account:subscribers' => 'not_supported',
    ]);
});

it('omits a subscriber count the channel did not report at all', function () {
    Http::fake([
        'www.googleapis.com/youtube/v3/channels*' => Http::response([
            'items' => [['statistics' => ['viewCount' => '10', 'videoCount' => '2']]],
        ]),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([
        'channel_views' => 10,
        'videos' => 2,
    ]);
});

/**
 * The account scope needs the same permission branch the post scope has. Without
 * it a withdrawn grant fell through to `report()` — a 403 is neither 429 nor
 * >=500 — so a channel whose grant was revoked filed a Sentry event every four
 * hours forever, and the report showed a measured-looking absence instead of a
 * reconnect prompt.
 */
it('flags every account metric and stops reporting when the token lacks the scope', function (int $status, array $errors) {
    Exceptions::fake();

    Http::fake([
        'www.googleapis.com/youtube/v3/channels*' => Http::response([
            'error' => ['code' => $status, 'errors' => $errors],
        ], $status),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([]);

    expect(youtubeMetricReasons($this->account))->toBe([
        'account:subscribers' => 'permission_missing',
        'account:channel_views' => 'permission_missing',
        'account:videos' => 'permission_missing',
    ]);

    Exceptions::assertNothingReported();
})->with([
    'a withdrawn permission' => [403, [['domain' => 'youtube.common', 'reason' => 'insufficientPermissions']]],
    'a rejected token' => [401, [['domain' => 'global', 'reason' => 'authError']]],
]);

/** The post catalogue is a separate call, so a channel refusal must not speak for it. */
it('leaves the post metrics unflagged when only the channel call is refused', function () {
    Exceptions::fake();

    Http::fake([
        'www.googleapis.com/youtube/v3/channels*' => Http::response([
            'error' => ['code' => 403, 'errors' => [['reason' => 'insufficientPermissions']]],
        ], 403),
    ]);

    $this->driver->fetchAccountMetrics($this->account);

    expect(youtubeMetricReasons($this->account))->not->toHaveKey('post:views');
});

it('records nothing on the account scope when the daily quota is exhausted', function () {
    Exceptions::fake();

    Http::fake([
        'www.googleapis.com/youtube/v3/channels*' => Http::response([
            'error' => ['code' => 403, 'errors' => [['domain' => 'youtube.quota', 'reason' => 'quotaExceeded']]],
        ], 403),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([])
        ->and($this->account->refresh()->analytics_metric_health)->toBeNull();

    Exceptions::assertNothingReported();
});

it('returns no account metrics and reports when the channel call fails', function () {
    Exceptions::fake();

    Http::fake([
        'www.googleapis.com/youtube/v3/channels*' => Http::response(['error' => ['code' => 400]], 400),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([]);

    Exceptions::assertReported(RequestException::class);
});

/**
 * Google answers quota exhaustion with 403 — the same status it uses for a
 * withdrawn permission — so classification has to read its reason string.
 * A flag raised here would outlive the outage and tell the user to reconnect a
 * channel that was never broken.
 */
it('records nothing when the daily quota is exhausted', function () {
    Exceptions::fake();

    $post = youtubePost($this->account, 'vid-1');

    Http::fake([
        'www.googleapis.com/youtube/v3/videos*' => Http::response([
            'error' => [
                'code' => 403,
                'message' => 'The request cannot be completed because you have exceeded your quota.',
                'errors' => [['domain' => 'youtube.quota', 'reason' => 'quotaExceeded']],
            ],
        ], 403),
    ]);

    expect($this->driver->fetch($this->account, collect([$post])))->toBeEmpty()
        ->and($this->account->refresh()->analytics_metric_health)->toBeNull();

    Exceptions::assertNothingReported();
});

it('flags every post metric and aborts the run when the token lacks the scope', function () {
    Exceptions::fake();

    $posts = collect(range(1, 51))->map(fn (int $i) => youtubePost($this->account, "vid-{$i}"));

    Http::fake([
        'www.googleapis.com/youtube/v3/videos*' => Http::response([
            'error' => [
                'code' => 403,
                'message' => 'The request is missing a valid API key.',
                'errors' => [['domain' => 'youtube.common', 'reason' => 'insufficientPermissions']],
            ],
        ], 403),
    ]);

    expect($this->driver->fetch($this->account, $posts))->toBeEmpty();

    // The refusal is a property of the token, so the second chunk is never sent
    // and the whole post catalogue is uncollected.
    Http::assertSentCount(1);

    expect(youtubeMetricReasons($this->account))->toBe([
        'post:views' => 'permission_missing',
        'post:likes' => 'permission_missing',
        'post:comments' => 'permission_missing',
    ]);

    Exceptions::assertNothingReported();
});

it('flags every post metric when the token itself is rejected', function () {
    Exceptions::fake();

    $post = youtubePost($this->account, 'vid-1');

    Http::fake([
        'www.googleapis.com/youtube/v3/videos*' => Http::response([
            'error' => [
                'code' => 401,
                'errors' => [['domain' => 'global', 'reason' => 'authError']],
            ],
        ], 401),
    ]);

    expect($this->driver->fetch($this->account, collect([$post])))->toBeEmpty()
        ->and(youtubeMetricReasons($this->account))->toBe([
            'post:views' => 'permission_missing',
            'post:likes' => 'permission_missing',
            'post:comments' => 'permission_missing',
        ]);

    Exceptions::assertNothingReported();
});

it('reports an unexpected failure without flagging anything', function () {
    Exceptions::fake();

    $post = youtubePost($this->account, 'vid-1');

    Http::fake([
        'www.googleapis.com/youtube/v3/videos*' => Http::response([
            'error' => ['code' => 400, 'errors' => [['reason' => 'invalidFilters']]],
        ], 400),
    ]);

    expect($this->driver->fetch($this->account, collect([$post])))->toBeEmpty()
        ->and($this->account->refresh()->analytics_metric_health)->toBeNull();

    Exceptions::assertReported(RequestException::class);
});

it('returns empty and sends nothing when there are no posts', function () {
    Http::fake();

    expect($this->driver->fetch($this->account, collect()))->toBeEmpty();

    Http::assertNothingSent();
});

/**
 * The catalogue is the honest statement of what these two Data API calls can
 * report. Watch time, impressions and retention belong to the YouTube
 * Analytics API, which this integration does not request, so nothing here may
 * imply them.
 */
it('describes exactly the metrics the data api can collect', function () {
    $set = $this->driver->metricSet($this->account);

    expect($set->social)->toBe('youtube')
        ->and($set->postKeys())->toBe(['views', 'likes', 'comments'])
        ->and($set->accountKeys())->toBe(['subscribers', 'channel_views', 'videos'])
        ->and($set->find('views', MetricScope::Post)->unit)->toBe(MetricUnit::Events)
        ->and($set->find('views', MetricScope::Post)->accumulation)->toBe(MetricAccumulation::Cumulative)
        ->and($set->find('subscribers', MetricScope::Account)->unit)->toBe(MetricUnit::People)
        ->and($set->has('reach'))->toBeFalse()
        ->and($set->has('impressions'))->toBeFalse()
        ->and($set->has('favorites'))->toBeFalse()
        ->and($set->interactions->components)->toBe(['likes', 'comments'])
        ->and($set->rates[0]->key)->toBe('engagement_rate')
        ->and($set->rateDenominator($set->rates[0])->key)->toBe('views')
        ->and($set->audienceMetric()->key)->toBe('views')
        ->and($set->supportsAudienceHistory())->toBeTrue();
});
