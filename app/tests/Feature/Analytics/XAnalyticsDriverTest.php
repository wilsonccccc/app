<?php

use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\Drivers\XAnalyticsDriver;
use App\Services\Analytics\Reporting\AccountReport;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->account = Account::factory()->x()->create();
    $this->driver = app(XAnalyticsDriver::class);
});

/**
 * The recorded reason per metric key, dropping the `since` timestamp so an
 * expectation reads as the claim being made.
 *
 * @return array<string, string>
 */
function xReasonsFor(Account $account): array
{
    return collect($account->refresh()->analytics_metric_health ?? [])
        ->map(fn (array $entry): string => $entry['reason'])
        ->all();
}

/**
 * Enough published posts to force the driver over its 100-id chunk boundary,
 * which is the only way a run can hold both a chunk that answered and one that
 * did not.
 *
 * @return Illuminate\Support\Collection<int, Post>
 */
function xPublishedPosts(Account $account, int $count): Illuminate\Support\Collection
{
    return Post::factory()
        ->count($count)
        ->published()
        ->sequence(fn ($sequence) => ['metadata' => ['platform_id' => "t-{$sequence->index}"]])
        ->create([
            'account_id' => $account->id,
            'user_id' => $account->space->user_id,
        ]);
}

it('fetches metrics for a tweet', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'tweet-1'],
    ]);

    Http::fake([
        'api.x.com/2/tweets*' => Http::response([
            'data' => [
                [
                    'id' => 'tweet-1',
                    'public_metrics' => [
                        'like_count' => 10,
                        'reply_count' => 2,
                        'retweet_count' => 5,
                        'quote_count' => 1,
                        'bookmark_count' => 4,
                        'impression_count' => 500,
                    ],
                ],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->toBe([
        'likes' => 10,
        'replies' => 2,
        'reposts' => 5,
        'quotes' => 1,
        'bookmarks' => 4,
        'impressions' => 500,
    ]);

    // A run that delivered the whole catalogue has nothing to flag.
    expect(xReasonsFor($this->account))->toBe([]);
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

it('fetches metrics for multiple tweets in one request', function () {
    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'tweet-a'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'tweet-b'],
    ]);

    Http::fake([
        'api.x.com/2/tweets*' => Http::response([
            'data' => [
                ['id' => 'tweet-a', 'public_metrics' => ['like_count' => 1, 'impression_count' => 50]],
                ['id' => 'tweet-b', 'public_metrics' => ['like_count' => 2, 'impression_count' => 100]],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toHaveCount(2)
        ->and($results[$post1->id]['likes'])->toBe(1)
        ->and($results[$post2->id]['impressions'])->toBe(100);

    Http::assertSentCount(1);
});

it('chunks platform ids by 100', function () {
    $posts = collect();
    for ($i = 1; $i <= 150; $i++) {
        $posts->push(Post::factory()->published()->create([
            'account_id' => $this->account->id,
            'user_id' => $this->account->space->user_id,
            'metadata' => ['platform_id' => "t-{$i}"],
        ]));
    }

    Http::fake([
        'api.x.com/2/tweets*' => Http::response(['data' => []]),
    ]);

    $this->driver->fetch($this->account, $posts);

    Http::assertSentCount(2);
});

it('skips failed api calls', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'tweet-bad'],
    ]);

    Http::fake([
        'api.x.com/2/tweets*' => Http::response(['error' => 'no'], 400),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toBeEmpty();

    // A 400 is our own malformed request, not a statement about what this token
    // may read, so nothing is recorded against the account.
    expect(xReasonsFor($this->account))->toBe([]);
});

it('reports failed api calls to the exception handler', function () {
    Exceptions::fake();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'tweet-bad'],
    ]);

    Http::fake([
        'api.x.com/2/tweets*' => Http::response(['error' => 'no'], 400),
    ]);

    $this->driver->fetch($this->account, collect([$post]));

    Exceptions::assertReported(RequestException::class);
});

it('ignores unknown metric names', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'tweet-x'],
    ]);

    Http::fake([
        'api.x.com/2/tweets*' => Http::response([
            'data' => [
                [
                    'id' => 'tweet-x',
                    'public_metrics' => ['like_count' => 7, 'something_else' => 99],
                ],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->toBe(['likes' => 7]);
});

it('records every post metric as unavailable when X refuses the requested fields', function () {
    Exceptions::fake();
    Log::spy();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'tweet-forbidden'],
    ]);

    Http::fake([
        'api.x.com/2/tweets*' => Http::response([
            'title' => 'Client Forbidden',
            'detail' => 'Your client is not permitted to access non_public_metrics.',
            'reason' => 'client-not-enrolled',
            'required_enrollment' => 'Appropriate Level of API Access',
        ], 403),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toBeEmpty();

    // The access level is the same on every run, so this is a diagnosis rather
    // than an incident: Sentry learns nothing from repeating it every four hours.
    Exceptions::assertNothingReported();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context) => str_contains($message, 'refused by the API')
            && $context['account_id'] === $this->account->id
            && $context['status'] === 403)
        ->once();

    // One call carries all six keys, so a refusal costs the whole post
    // catalogue — and it is recorded as not_supported rather than
    // permission_missing because no reconnect can raise the app's access level.
    expect(xReasonsFor($this->account))->toBe([
        'post:impressions' => 'not_supported',
        'post:likes' => 'not_supported',
        'post:replies' => 'not_supported',
        'post:reposts' => 'not_supported',
        'post:quotes' => 'not_supported',
        'post:bookmarks' => 'not_supported',
    ]);
});

it('records the metrics X omitted from every tweet as unavailable', function () {
    Exceptions::fake();
    Log::spy();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'tweet-trimmed'],
    ]);

    Http::fake([
        'api.x.com/2/tweets*' => Http::response([
            'data' => [
                [
                    'id' => 'tweet-trimmed',
                    'public_metrics' => ['like_count' => 3, 'reply_count' => 1],
                ],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->toBe(['likes' => 3, 'replies' => 1]);

    Exceptions::assertNothingReported();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context) => str_contains($message, 'omitted from every tweet')
            && $context['metrics'] === ['impressions', 'reposts', 'quotes', 'bookmarks'])
        ->once();

    // X answers 200 with the fields it is willing to serve, so a refusal can
    // arrive without an error. Only the keys it withheld are flagged.
    expect(xReasonsFor($this->account))->toBe([
        'post:impressions' => 'not_supported',
        'post:reposts' => 'not_supported',
        'post:quotes' => 'not_supported',
        'post:bookmarks' => 'not_supported',
    ]);
});

it('flags nothing when a chunk is lost to a rate limit', function () {
    Exceptions::fake();

    $posts = xPublishedPosts($this->account, 101);

    Http::fake([
        'api.x.com/2/tweets*' => Http::sequence()
            ->push(['data' => [['id' => 't-0', 'public_metrics' => ['like_count' => 4]]]])
            ->push(['title' => 'Too Many Requests'], 429),
    ]);

    $results = $this->driver->fetch($this->account, $posts);

    expect($results)->toHaveCount(1);
    Http::assertSentCount(2);

    // X's rate limits are aggressive and say nothing about which fields this
    // token may read, so the five keys the surviving chunk never mentioned are
    // still unknown rather than unsupported.
    Exceptions::assertNothingReported();
    expect($this->account->refresh()->analytics_metric_health)->toBeNull();
});

it('keeps the metrics an earlier chunk supplied when a later one is refused', function () {
    Exceptions::fake();
    Log::spy();

    $posts = xPublishedPosts($this->account, 101);

    Http::fake([
        'api.x.com/2/tweets*' => Http::sequence()
            ->push(['data' => [['id' => 't-0', 'public_metrics' => ['like_count' => 4, 'impression_count' => 90]]]])
            ->push(['reason' => 'client-not-enrolled'], 403),
    ]);

    $results = $this->driver->fetch($this->account, $posts);

    expect($results)->toHaveCount(1);

    // Two keys demonstrably collect on this account, so the refusal only costs
    // the four it never delivered.
    expect(xReasonsFor($this->account))->toBe([
        'post:replies' => 'not_supported',
        'post:reposts' => 'not_supported',
        'post:quotes' => 'not_supported',
        'post:bookmarks' => 'not_supported',
    ]);
});

it('serves a refused metric as unavailable rather than as a measured zero', function () {
    config(['analytics.disabled_socials' => []]);

    $this->account->forceFill([
        'analytics_fetched_at' => now(),
        'analytics_account_fetched_at' => now(),
    ])->save();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'published_at' => now()->subDay(),
        'metadata' => ['platform_id' => 'tweet-report'],
        'analytics' => ['likes' => 10],
    ]);

    Http::fake([
        'api.x.com/2/tweets*' => Http::response([
            'data' => [['id' => 'tweet-report', 'public_metrics' => ['like_count' => 10]]],
        ]),
    ]);

    $this->driver->fetch($this->account, collect([$post]));

    $report = app(AccountReport::class)->for(
        $this->account->refresh(),
        now()->subDays(6)->startOfDay(),
        now()->endOfDay(),
        $this->account->space->timezone ?? 'UTC',
    );

    $impressions = collect($report['totals'])->firstWhere('key', 'impressions');
    $likes = collect($report['totals'])->firstWhere('key', 'likes');
    $rate = collect($report['rates'])->firstWhere('key', 'engagement_rate');

    // Impressions were never collected, and a coalesced zero would both quote a
    // number nobody measured and make the engagement rate above it read as if
    // the post had been shown to nobody.
    expect($impressions['value'])->toBeNull()
        ->and($impressions['status'])->toBe('unavailable')
        ->and($impressions['reason'])->toBe('not_supported')
        ->and($impressions['remedy'])->toBeNull()
        ->and($likes['value'])->toEqual(10)
        ->and($likes['status'])->toBe('ok')
        ->and($rate['value'])->toBeNull()
        ->and($rate['status'])->toBe('unavailable');
});

it('fetches account metrics', function () {
    Http::fake([
        'api.x.com/2/users/me*' => Http::response([
            'data' => [
                'id' => '123',
                'public_metrics' => [
                    'followers_count' => 9000,
                    'following_count' => 150,
                    'tweet_count' => 4200,
                    'listed_count' => 3,
                ],
            ],
        ]),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([
        'followers' => 9000,
        'following' => 150,
        'posts' => 4200,
    ]);
});

it('returns no account metrics and reports when the api call fails', function () {
    Exceptions::fake();

    Http::fake([
        'api.x.com/*' => Http::response(['error' => 'nope'], 400),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([]);

    Exceptions::assertReported(RequestException::class);
});

it('returns no account metrics when the session has no token', function () {
    $account = Account::factory()->x()->create([
        'session' => json_encode(['refresh_token' => 'only-refresh']),
    ]);

    Http::fake();

    expect($this->driver->fetchAccountMetrics($account))->toBe([]);

    Http::assertNothingSent();
});
