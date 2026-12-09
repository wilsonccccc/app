<?php

use App\Enums\Analytics\MetricStatus;
use App\Jobs\FetchPostAnalytics;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Drivers\LinkedInAnalyticsDriver;
use App\Services\Analytics\Reporting\CollectionStatus;
use App\Services\OAuth\OAuthManager;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->driver = app(LinkedInAnalyticsDriver::class);
});

/**
 * The recorded reason per scoped metric key, dropping the `since` timestamp so
 * an expectation reads as the claim being made.
 *
 * @return array<string, string>
 */
function linkedInMetricReasons(Account $account): array
{
    return collect($account->refresh()->analytics_metric_health ?? [])
        ->map(fn (array $entry): string => $entry['reason'])
        ->all();
}

/**
 * How one metric would be served on the analytics page right now.
 *
 * @return array{status: MetricStatus, reason: string|null, remedy: string|null}
 */
function linkedInMetricStatus(Account $account, string $key): array
{
    $status = app(CollectionStatus::class);
    $set = app(AnalyticsManager::class)->metricSet($account);

    return $status->forMetric($account, $key, $status->for($account, $set)['state']);
}

it('fetches batched org share statistics for ugc posts', function () {
    $account = Account::factory()->linkedinOrganization()->create([
        'sid' => 'urn:li:organization:2414183',
    ]);

    $post1 = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:1000000'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:1000001'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response([
            'elements' => [
                [
                    'organizationalEntity' => 'urn:li:organization:2414183',
                    'ugcPost' => 'urn:li:ugcPost:1000000',
                    'totalShareStatistics' => [
                        'clickCount' => 78,
                        'commentCount' => 24,
                        'engagement' => 0.022,
                        'impressionCount' => 5287,
                        'likeCount' => 14,
                        'shareCount' => 5,
                    ],
                ],
                [
                    'organizationalEntity' => 'urn:li:organization:2414183',
                    'ugcPost' => 'urn:li:ugcPost:1000001',
                    'totalShareStatistics' => [
                        'clickCount' => 1,
                        'commentCount' => 0,
                        'impressionCount' => 5,
                        'likeCount' => 0,
                        'shareCount' => 0,
                    ],
                ],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($account, collect([$post1, $post2]));

    expect($results[$post1->id])->toBe([
        'clicks' => 78,
        'comments' => 24,
        'impressions' => 5287,
        'likes' => 14,
        'shares' => 5,
    ])->and($results[$post2->id])->toBe([
        'clicks' => 1,
        'comments' => 0,
        'impressions' => 5,
        'likes' => 0,
        'shares' => 0,
    ]);
});

it('sends ugc posts in rest-li List format', function () {
    $account = Account::factory()->linkedinOrganization()->create([
        'sid' => 'urn:li:organization:42',
    ]);

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:5'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response(['elements' => []]),
    ]);

    $this->driver->fetch($account, collect([$post]));

    Http::assertSent(function ($request) {
        $url = $request->url();

        return str_contains($url, 'q=organizationalEntity')
            && str_contains($url, 'organizationalEntity=urn%3Ali%3Aorganization%3A42')
            && str_contains($url, 'ugcPosts=List(urn%3Ali%3AugcPost%3A5)');
    });
});

it('bounds linkedin analytics connection and response time', function () {
    $account = Account::factory()->linkedin()->create();
    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:5'],
    ]);
    $requestOptions = [];

    Http::fake(function ($request, array $options) use (&$requestOptions) {
        $requestOptions[] = $options;

        return Http::response(['elements' => [['count' => 1]]]);
    });

    $this->driver->fetch($account, collect([$post]));

    expect($requestOptions)->not->toBeEmpty()
        ->and(collect($requestOptions)->every(
            fn (array $options): bool => $options['connect_timeout'] === 5
                && $options['timeout'] === 10
        ))->toBeTrue();
});

it('separates list elements with a literal comma', function () {
    $account = Account::factory()->linkedinOrganization()->create([
        'sid' => 'urn:li:organization:42',
    ]);

    $posts = collect(['urn:li:ugcPost:5', 'urn:li:ugcPost:6'])->map(
        fn (string $urn) => Post::factory()->published()->create([
            'account_id' => $account->id,
            'user_id' => $account->space->user_id,
            'metadata' => ['platform_id' => $urn],
        ]),
    );

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response(['elements' => []]),
    ]);

    $this->driver->fetch($account, $posts);

    Http::assertSent(function ($request) {
        $url = $request->url();

        return str_contains($url, 'ugcPosts=List(urn%3Ali%3AugcPost%3A5,urn%3Ali%3AugcPost%3A6)')
            && ! str_contains($url, '%2C');
    });
});

it('chunks a large batch across requests and merges the results', function () {
    $account = Account::factory()->linkedinOrganization()->create([
        'sid' => 'urn:li:organization:42',
    ]);

    $posts = collect(range(1, 21))->map(
        fn (int $n) => Post::factory()->published()->create([
            'account_id' => $account->id,
            'user_id' => $account->space->user_id,
            'metadata' => ['platform_id' => "urn:li:ugcPost:{$n}"],
        ]),
    );

    // Answers whatever the chunk asked for, so a post missing from the results
    // means it was never sent rather than never faked.
    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => function ($request) {
            preg_match_all('/ugcPost%3A(\d+)/', $request->url(), $matches);

            return Http::response([
                'elements' => collect($matches[1])->map(fn (string $id) => [
                    'ugcPost' => "urn:li:ugcPost:{$id}",
                    'totalShareStatistics' => ['impressionCount' => (int) $id],
                ])->all(),
            ]);
        },
    ]);

    $results = $this->driver->fetch($account, $posts);

    $urnsPerRequest = collect(Http::recorded())
        ->map(fn (array $pair): int => substr_count($pair[0]->url(), 'ugcPost%3A'))
        ->all();

    expect($urnsPerRequest)->toBe([20, 1])
        ->and($results)->toHaveCount(21)
        ->and($results[$posts->last()->id])->toBe(['impressions' => 21]);
});

it('routes share urns to the shares parameter', function () {
    $account = Account::factory()->linkedinOrganization()->create([
        'sid' => 'urn:li:organization:99',
    ]);

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:7132564752928563200'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response([
            'elements' => [[
                'organizationalEntity' => 'urn:li:organization:99',
                'share' => 'urn:li:share:7132564752928563200',
                'totalShareStatistics' => [
                    'impressionCount' => 100,
                    'likeCount' => 3,
                ],
            ]],
        ]),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    Http::assertSent(fn ($request) => str_contains($request->url(), '&shares=List('));
    expect($results[$post->id])->toBe(['impressions' => 100, 'likes' => 3]);
});

it('fetches per-metric analytics for member posts', function () {
    config(['services.linkedin.api_version' => '202605']);

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:7325786486870552578'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=IMPRESSION*' => Http::response([
            'elements' => [['count' => 1500]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=MEMBERS_REACHED*' => Http::response([
            'elements' => [['count' => 1200]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=REACTION*' => Http::response([
            'elements' => [['count' => 45]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=COMMENT*' => Http::response([
            'elements' => [['count' => 8]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=RESHARE*' => Http::response([
            'elements' => [['count' => 3]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=POST_SAVE*' => Http::response([
            'elements' => [['count' => 12]],
        ]),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results[$post->id])->toBe([
        'impressions' => 1500,
        'reach' => 1200,
        'likes' => 45,
        'comments' => 8,
        'shares' => 3,
        'saves' => 12,
    ]);
});

it('sums daily counts when member endpoint returns multiple elements', function () {
    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=IMPRESSION*' => Http::response([
            'elements' => [['count' => 10], ['count' => 20], ['count' => 5]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response(['elements' => []]),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results[$post->id]['impressions'])->toBe(35);
});

it('skips ugc post member posts without calling the api or reporting', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:123'],
    ]);

    Http::fake();

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results)->toBeEmpty()
        ->and($post->refresh()->platform_unavailable_at)->toBeNull();

    Http::assertNothingSent();
    Exceptions::assertNothingReported();
});

it('still fetches share member posts when a ugc post sibling is skipped', function () {
    $account = Account::factory()->linkedin()->create();

    $ugcPost = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:123'],
    ]);

    $sharePost = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:456'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([
            'elements' => [['count' => 50]],
        ]),
    ]);

    $results = $this->driver->fetch($account, collect([$ugcPost, $sharePost]));

    expect($results)->not->toHaveKey($ugcPost->id)
        ->and($results)->toHaveKey($sharePost->id);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'ugcPost'));
    Http::assertSent(fn ($request) => str_contains($request->url(), 'entity=(share:urn%3Ali%3Ashare%3A456)'));
});

it('skips posts without a platform id', function () {
    $account = Account::factory()->linkedinOrganization()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => null,
    ]);

    Http::fake();

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results)->toBeEmpty();
    Http::assertNothingSent();
});

it('continues when the org request fails', function () {
    $account = Account::factory()->linkedinOrganization()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:99'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response(['error' => 'forbidden'], 403),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results)->toBeEmpty();
});

it('keeps successful metrics when a member metric request fails', function () {
    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=IMPRESSION*' => Http::response([
            'elements' => [['count' => 100]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response(['error' => 'denied'], 403),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results[$post->id])->toBe(['impressions' => 100]);
});

it('flags only the member metric linkedin refused', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=MEMBERS_REACHED*' => Http::response([
            'message' => 'Not enough permissions to access: GET /memberCreatorPostAnalytics',
        ], 403),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([
            'elements' => [['count' => 5]],
        ]),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    // The sibling queryTypes landed, so the post still carries metrics and the
    // absent `reach` key is indistinguishable on disk from a genuine zero.
    expect($results[$post->id])->not->toHaveKey('reach')
        ->and($results[$post->id]['impressions'])->toBe(5)
        ->and(linkedInMetricReasons($account))->toBe(['post:reach' => 'permission_missing']);
});

it('serves a refused member metric as unavailable rather than a measured zero', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'published_at' => now()->subDay(),
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=MEMBERS_REACHED*' => Http::response([
            'message' => 'Not enough permissions to access: GET /memberCreatorPostAnalytics',
        ], 403),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([
            'elements' => [['count' => 5]],
        ]),
    ]);

    (new FetchPostAnalytics($account))->handle(app(AnalyticsManager::class), app(OAuthManager::class));

    $account->refresh();

    // The other metrics came back, so the run legitimately stamps a collection —
    // which is exactly what used to make the missing reach read as measured.
    expect($account->analytics_fetched_at)->not->toBeNull()
        ->and($post->refresh()->analytics)->not->toHaveKey('reach')
        ->and(linkedInMetricStatus($account, 'reach'))->toBe([
            'status' => MetricStatus::Unavailable,
            'reason' => 'permission_missing',
            'remedy' => 'reconnect',
        ])
        ->and(linkedInMetricStatus($account, 'impressions')['status'])->toBe(MetricStatus::Ok);
});

it('flags a member queryType linkedin no longer accepts as deprecated', function () {
    config(['services.linkedin.api_version' => '202605']);

    Exceptions::fake();

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=POST_SAVE*' => Http::response([
            'message' => 'Invalid enum value POST_SAVE for field queryType',
            'status' => 400,
        ], 400),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([
            'elements' => [['count' => 2]],
        ]),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results[$post->id])->not->toHaveKey('saves')
        ->and(linkedInMetricReasons($account))->toBe(['post:saves' => 'metric_deprecated']);
});

it('records no metric health when a member metric fails transiently', function () {
    Exceptions::fake();
    Log::spy();

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=MEMBERS_REACHED*' => Http::response([
            'status' => 500,
            'code' => 'GATEWAY_INTERNAL_ERROR',
        ], 500),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([
            'elements' => [['count' => 5]],
        ]),
    ]);

    $this->driver->fetch($account, collect([$post]));

    // A gateway 500 is over by the next four-hourly run, so a flag would outlive
    // its cause and keep claiming reach is broken after it came back.
    expect($account->refresh()->analytics_metric_health)->toBeNull();
});

it('aborts the account fetch when LinkedIn rate limits', function () {
    $account = Account::factory()->linkedin()->create();

    $posts = collect([
        Post::factory()->published()->create([
            'account_id' => $account->id,
            'user_id' => $account->space->user_id,
            'metadata' => ['platform_id' => 'urn:li:share:1'],
        ]),
        Post::factory()->published()->create([
            'account_id' => $account->id,
            'user_id' => $account->space->user_id,
            'metadata' => ['platform_id' => 'urn:li:share:2'],
        ]),
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response(['code' => 'TOO_MANY_REQUESTS'], 429),
    ]);

    $results = $this->driver->fetch($account, $posts);

    // Rate limiting is transient: the next run asks again, so nothing is
    // recorded against the metrics this one never got to.
    expect($results)->toBeEmpty()
        ->and($account->refresh()->analytics_metric_health)->toBeNull();
    Http::assertSentCount(1);
});

it('keeps metrics fetched before the rate limit hit', function () {
    $account = Account::factory()->linkedin()->create();

    $first = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:first'],
    ]);

    $second = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:second'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*entity=(share:urn%3Ali%3Ashare%3Afirst)*' => Http::response([
            'elements' => [['count' => 9]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response(['code' => 'TOO_MANY_REQUESTS'], 429),
    ]);

    $results = $this->driver->fetch($account, collect([$first, $second]));

    expect($results)->toHaveKey($first->id)
        ->and($results)->not->toHaveKey($second->id);
});

it('skips a post when every member metric request fails', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response(['error' => 'gone'], 404),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results)->toBeEmpty()
        ->and($post->refresh()->platform_unavailable_at)->toBeNull();

    Exceptions::assertReported(RequestException::class);
});

it('flags a member post unavailable on linkedin without reporting', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([
            'message' => 'NOT_FOUND: RestException{_response=RestResponse[...]}',
        ], 404),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results)->toBeEmpty()
        ->and($post->refresh()->platform_unavailable_at)->not->toBeNull();

    Exceptions::assertNothingReported();
});

it('stops fetching remaining metrics once a member post is gone', function () {
    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([
            'message' => 'NOT_FOUND: RestException{_response=RestResponse[...]}',
        ], 404),
    ]);

    $this->driver->fetch($account, collect([$post]));

    Http::assertSentCount(1);
});

it('skips the POST_SAVE metric on api versions before 202604', function () {
    config(['services.linkedin.api_version' => '202602']);

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([
            'elements' => [['count' => 1]],
        ]),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'POST_SAVE'));
    expect($results[$post->id])->not->toHaveKey('saves');
});

it('logs an error with status and body when the org request fails', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedinOrganization()->create([
        'sid' => 'urn:li:organization:99',
    ]);

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:99'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response(['message' => 'Requested version 202506 is sunset'], 426),
    ]);

    Log::shouldReceive('error')
        ->once()
        ->with('LinkedIn org analytics: batch fetch failed', \Mockery::on(function ($context) {
            return ($context['organization'] ?? null) === 'urn:li:organization:99'
                && ($context['status'] ?? null) === 426
                && str_contains($context['body'] ?? '', 'sunset')
                && ($context['api_version'] ?? null) === config('services.linkedin.api_version')
                && array_key_exists('error', $context);
        }));

    $this->driver->fetch($account, collect([$post]));
});

it('logs an error when a member metric request fails', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=REACTION*' => Http::response(['error' => 'denied'], 403),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([
            'elements' => [['count' => 100]],
        ]),
    ]);

    Log::shouldReceive('error')
        ->once()
        ->with('LinkedIn member analytics: metric fetch failed', \Mockery::on(function ($context) use ($post) {
            return ($context['post_id'] ?? null) === $post->id
                && isset($context['queryType'])
                && ($context['status'] ?? null) === 403
                && array_key_exists('error', $context);
        }));

    $this->driver->fetch($account, collect([$post]));
});

it('reports failed requests to the exception handler', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedinOrganization()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:99'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response(['error' => 'forbidden'], 403),
    ]);

    $this->driver->fetch($account, collect([$post]));

    Exceptions::assertReported(RequestException::class);
});

it('does not report rate limit errors to the exception handler', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response(['code' => 'TOO_MANY_REQUESTS'], 429),
    ]);

    $this->driver->fetch($account, collect([$post]));

    Exceptions::assertNothingReported();
});

it('returns all six member metrics on api versions 202604 and later', function () {
    config(['services.linkedin.api_version' => '202605']);

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=IMPRESSION*' => Http::response([
            'elements' => [['count' => 10]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=MEMBERS_REACHED*' => Http::response([
            'elements' => [['count' => 8]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=REACTION*' => Http::response([
            'elements' => [['count' => 2]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=COMMENT*' => Http::response([
            'elements' => [['count' => 1]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=RESHARE*' => Http::response([
            'elements' => [['count' => 0]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=POST_SAVE*' => Http::response([
            'elements' => [['count' => 4]],
        ]),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results[$post->id])->toBe([
        'impressions' => 10,
        'reach' => 8,
        'likes' => 2,
        'comments' => 1,
        'shares' => 0,
        'saves' => 4,
    ]);
});

it('preserves sibling posts when one post has a metric failure', function () {
    $account = Account::factory()->linkedin()->create();

    $goodPost = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:good'],
    ]);

    $badPost = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:bad'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*entity=(share:urn%3Ali%3Ashare%3Agood)*' => Http::response([
            'elements' => [['count' => 7]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*entity=(share:urn%3Ali%3Ashare%3Abad)*queryType=IMPRESSION*' => Http::response([
            'elements' => [['count' => 1]],
        ]),
        'api.linkedin.com/rest/memberCreatorPostAnalytics*entity=(share:urn%3Ali%3Ashare%3Abad)*' => Http::response(['error' => 'denied'], 403),
    ]);

    $results = $this->driver->fetch($account, collect([$goodPost, $badPost]));

    expect($results)->toHaveKey($goodPost->id)
        ->and($results[$badPost->id])->toBe(['impressions' => 1]);
});

it('flags all posts in a batch deleted on linkedin without reporting', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedinOrganization()->create([
        'sid' => 'urn:li:organization:99',
    ]);

    $post1 = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:2'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response([
            'message' => 'Unable to get activityIds from any of the given shares. Either the shares/ugcPosts do not have corresponding activities or they have been deleted.',
            'status' => 400,
        ], 400),
    ]);

    $results = $this->driver->fetch($account, collect([$post1, $post2]));

    expect($results)->toBeEmpty()
        ->and($post1->refresh()->platform_unavailable_at)->not->toBeNull()
        ->and($post2->refresh()->platform_unavailable_at)->not->toBeNull();

    Exceptions::assertNothingReported();
});

it('does not flag posts on other org batch errors', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedinOrganization()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:99'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response([
            'message' => 'Invalid query parameters passed to request',
            'status' => 400,
        ], 400),
    ]);

    $this->driver->fetch($account, collect([$post]));

    expect($post->refresh()->platform_unavailable_at)->toBeNull();
    Exceptions::assertReported(RequestException::class);
});

it('flags the whole post catalogue when linkedin refuses the org batch', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedinOrganization()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:99'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response([
            'message' => 'Not enough permissions to access: GET /organizationalEntityShareStatistics',
        ], 403),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    // One call carries every post metric a page reports, so all of them are
    // uncollected — and the page's follower count, which is fetched elsewhere
    // and at another scope, is not.
    expect($results)->toBeEmpty()
        ->and(linkedInMetricReasons($account))->toBe([
            'post:impressions' => 'permission_missing',
            'post:unique_impressions' => 'permission_missing',
            'post:likes' => 'permission_missing',
            'post:comments' => 'permission_missing',
            'post:shares' => 'permission_missing',
            'post:clicks' => 'permission_missing',
        ]);
});

it('records no metric health when the org batch fails on a sunset version', function () {
    Exceptions::fake();

    $account = Account::factory()->linkedinOrganization()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:ugcPost:99'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/organizationalEntityShareStatistics*' => Http::response([
            'message' => 'Requested version 202506 is sunset',
        ], 426),
    ]);

    $this->driver->fetch($account, collect([$post]));

    // A version we no longer send is fixed by a deploy, not a reconnect, so the
    // Sentry report is the whole remedy and the page is told nothing.
    expect($account->refresh()->analytics_metric_health)->toBeNull();
});

it('returns empty array when no posts given', function () {
    $account = Account::factory()->linkedinOrganization()->create();

    Http::fake();

    $results = $this->driver->fetch($account, collect());

    expect($results)->toBeEmpty();
    Http::assertNothingSent();
});

it('fetches the organization follower count as account metrics', function () {
    $account = Account::factory()->linkedinOrganization()->create([
        'sid' => 'urn:li:organization:2414183',
    ]);

    Http::fake([
        'api.linkedin.com/rest/networkSizes/*' => Http::response(['firstDegreeSize' => 3720778]),
    ]);

    expect($this->driver->fetchAccountMetrics($account))->toBe(['followers' => 3720778]);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'networkSizes')
        && str_contains($request->url(), 'edgeType=COMPANY_FOLLOWED_BY_MEMBER'));
});

it('returns no account metrics for member accounts', function () {
    $account = Account::factory()->linkedin()->create();

    Http::fake();

    expect($this->driver->fetchAccountMetrics($account))->toBe([]);

    Http::assertNothingSent();
});

it('returns no account metrics when the follower count fetch fails', function () {
    Exceptions::fake();
    Log::spy();

    $account = Account::factory()->linkedinOrganization()->create();

    Http::fake([
        'api.linkedin.com/*' => Http::response(['message' => 'boom'], 500),
    ]);

    expect($this->driver->fetchAccountMetrics($account))->toBe([]);

    Log::shouldHaveReceived('error')->once();
    Exceptions::assertNothingReported();
});

it('logs but does not report provider 5xx failures on member metrics', function () {
    Exceptions::fake();
    Log::spy();

    $account = Account::factory()->linkedin()->create();

    $post = Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => 'urn:li:share:1'],
    ]);

    Http::fake([
        'api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([
            'status' => 500,
            'code' => 'GATEWAY_INTERNAL_ERROR',
            'message' => 'RestException{...}',
        ], 500),
    ]);

    $results = $this->driver->fetch($account, collect([$post]));

    expect($results)->toBeEmpty()
        ->and($post->refresh()->platform_unavailable_at)->toBeNull();

    Log::shouldHaveReceived('error')
        ->atLeast()->once()
        ->withArgs(fn (string $message) => $message === 'LinkedIn member analytics: metric fetch failed');
    Exceptions::assertNothingReported();
});
