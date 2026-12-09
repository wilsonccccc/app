<?php

use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\Drivers\ThreadsAnalyticsDriver;
use App\Services\Analytics\Reporting\AccountReport;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->account = Account::factory()->threads()->create();
    $this->driver = app(ThreadsAnalyticsDriver::class);
});

/**
 * The two Graph failures that mean a metric will not come back, in the shapes
 * Threads answers with.
 *
 * @return array<string, mixed>
 */
function threadsPermissionErrorBody(): array
{
    return [
        'error' => [
            'message' => '(#10) Application does not have permission for this action',
            'type' => 'THApiException',
            'code' => 10,
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function threadsDeadMetricBody(): array
{
    return [
        'error' => [
            'message' => '(#100) The value must be a valid insights metric',
            'type' => 'THApiException',
            'code' => 100,
        ],
    ];
}

function threadsPost(string $platformId): Post
{
    return Post::factory()->published()->create([
        'account_id' => test()->account->id,
        'user_id' => test()->account->space->user_id,
        'metadata' => ['platform_id' => $platformId],
    ]);
}

function threadsRequestedMetrics(Request $request): string
{
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

    return (string) ($query['metric'] ?? '');
}

it('fetches analytics for posts with platform ids', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-123'],
    ]);

    Http::fake([
        'graph.threads.net/v1.0/thread-123/insights*' => Http::response([
            'data' => [
                ['name' => 'views', 'values' => [['value' => 500]]],
                ['name' => 'likes', 'values' => [['value' => 42]]],
                ['name' => 'replies', 'values' => [['value' => 5]]],
                ['name' => 'reposts', 'values' => [['value' => 3]]],
                ['name' => 'quotes', 'values' => [['value' => 1]]],
                ['name' => 'shares', 'values' => [['value' => 2]]],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toHaveKey($post->id)
        ->and($results[$post->id])->toBe([
            'views' => 500,
            'likes' => 42,
            'replies' => 5,
            'reposts' => 3,
            'quotes' => 1,
            'shares' => 2,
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

it('fetches analytics for multiple posts', function () {
    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-2'],
    ]);

    Http::fake([
        'graph.threads.net/v1.0/thread-1/insights*' => Http::response([
            'data' => [
                ['name' => 'views', 'values' => [['value' => 100]]],
                ['name' => 'likes', 'values' => [['value' => 10]]],
            ],
        ]),
        'graph.threads.net/v1.0/thread-2/insights*' => Http::response([
            'data' => [
                ['name' => 'views', 'values' => [['value' => 200]]],
                ['name' => 'likes', 'values' => [['value' => 20]]],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toHaveCount(2)
        ->and($results[$post1->id]['views'])->toBe(100)
        ->and($results[$post2->id]['views'])->toBe(200);
});

it('skips failed api calls and continues with remaining posts', function () {
    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'bad-post'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'good-post'],
    ]);

    Http::fake([
        'graph.threads.net/v1.0/bad-post/insights*' => Http::response(['error' => 'Not supported'], 400),
        'graph.threads.net/v1.0/good-post/insights*' => Http::response([
            'data' => [
                ['name' => 'views', 'values' => [['value' => 99]]],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toHaveCount(1)
        ->and($results)->not->toHaveKey($post1->id)
        ->and($results[$post2->id]['views'])->toBe(99);
});

it('reports failed api calls to the exception handler', function () {
    Exceptions::fake();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'bad-post'],
    ]);

    Http::fake([
        'graph.threads.net/v1.0/bad-post/insights*' => Http::response(['error' => 'Not supported'], 400),
    ]);

    $this->driver->fetch($this->account, collect([$post]));

    Exceptions::assertReported(RequestException::class);
});

it('flags posts that no longer exist on threads without reporting', function () {
    Exceptions::fake();

    $gone = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'gone-post'],
    ]);

    $alive = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'alive-post'],
    ]);

    Http::fake([
        'graph.threads.net/v1.0/gone-post/insights*' => Http::response([
            'error' => [
                'message' => "Unsupported get request. Object with ID 'gone-post' does not exist, cannot be loaded due to missing permissions, or does not support this operation.",
                'type' => 'GraphMethodException',
                'code' => 100,
                'error_subcode' => 33,
            ],
        ], 400),
        'graph.threads.net/v1.0/alive-post/insights*' => Http::response([
            'data' => [
                ['name' => 'views', 'values' => [['value' => 7]]],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$gone, $alive]));

    expect($results)->toHaveCount(1)
        ->and($results[$alive->id]['views'])->toBe(7)
        ->and($gone->refresh()->platform_unavailable_at)->not->toBeNull()
        ->and($alive->refresh()->platform_unavailable_at)->toBeNull();

    Exceptions::assertNothingReported();
});

it('returns empty array when no posts given', function () {
    Http::fake();

    $results = $this->driver->fetch($this->account, collect());

    expect($results)->toBeEmpty();
});

it('flags the account for reconnection and aborts when the token is revoked', function () {
    Exceptions::fake();

    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-2'],
    ]);

    Http::fake([
        'graph.threads.net/v1.0/thread-1/insights*' => Http::response([
            'error' => [
                'message' => 'Invalid OAuth 2.0 Access Token',
                'type' => 'THApiException',
                'code' => 190,
            ],
        ], 400),
        'graph.threads.net/v1.0/thread-2/insights*' => Http::response([
            'data' => [['name' => 'views', 'values' => [['value' => 100]]]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toBeEmpty()
        ->and($this->account->refresh()->disconnected_at)->not->toBeNull();

    Http::assertSentCount(1);
    Exceptions::assertNothingReported();
});

it('flags the account for reconnection and aborts on the threads authentication error', function () {
    Exceptions::fake();

    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'thread-2'],
    ]);

    Http::fake([
        'graph.threads.net/v1.0/thread-1/insights*' => Http::response([
            'error' => [
                'message' => 'Authentication Error',
                'code' => 100,
                'type' => 'THApiException',
                'fbtrace_id' => 'A9Rt0z3DJ7Be_ERhGzR1gBT',
            ],
        ], 400),
        'graph.threads.net/v1.0/thread-2/insights*' => Http::response([
            'data' => [['name' => 'views', 'values' => [['value' => 100]]]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toBeEmpty()
        ->and($this->account->refresh()->disconnected_at)->not->toBeNull();

    Http::assertSentCount(1);
    Exceptions::assertNothingReported();
});

it('fetches account metrics', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads_insights*' => Http::response([
            'data' => [
                ['name' => 'followers_count', 'total_value' => ['value' => 1234]],
            ],
        ]),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe(['followers' => 1234]);
});

it('returns no account metrics and reports when the api call fails', function () {
    Exceptions::fake();

    Http::fake([
        'graph.threads.net/*' => Http::response(['error' => 'nope'], 400),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([]);

    Exceptions::assertReported(RequestException::class);
});

it('flags the account for reconnection when the account metrics token is revoked', function () {
    Exceptions::fake();

    Http::fake([
        'graph.threads.net/*' => Http::response([
            'error' => [
                'message' => 'Invalid OAuth 2.0 Access Token',
                'type' => 'THApiException',
                'code' => 190,
            ],
        ], 400),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([])
        ->and($this->account->refresh()->disconnected_at)->not->toBeNull();

    Exceptions::assertNothingReported();
});

it('flags the account for reconnection when account metrics hit the threads authentication error', function () {
    Exceptions::fake();

    Http::fake([
        'graph.threads.net/*' => Http::response([
            'error' => [
                'message' => 'Authentication Error',
                'code' => 100,
                'type' => 'THApiException',
                'fbtrace_id' => 'A9Rt0z3DJ7Be_ERhGzR1gBT',
            ],
        ], 400),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([])
        ->and($this->account->refresh()->disconnected_at)->not->toBeNull();

    Exceptions::assertNothingReported();
});

it('flags every post metric and aborts when the token lacks the insights permission', function () {
    Exceptions::fake();

    $post1 = threadsPost('thread-1');
    $post2 = threadsPost('thread-2');

    Http::fake([
        'graph.threads.net/v1.0/thread-1/insights*' => Http::response(threadsPermissionErrorBody(), 400),
        'graph.threads.net/v1.0/thread-2/insights*' => Http::response([
            'data' => [['name' => 'views', 'values' => [['value' => 100]]]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    $health = $this->account->refresh()->analytics_metric_health;

    expect($results)->toBeEmpty()
        ->and(array_keys($health))->toBe([
            'post:views',
            'post:likes',
            'post:replies',
            'post:reposts',
            'post:quotes',
            'post:shares',
        ])
        ->and($health['post:views']['reason'])->toBe('permission_missing')
        ->and($health['post:shares']['reason'])->toBe('permission_missing');

    Http::assertSentCount(1);
    Exceptions::assertNothingReported();
});

it('serves a refused metric as unavailable rather than a measured zero', function () {
    $this->account->update(['analytics_fetched_at' => now()]);

    $post = threadsPost('thread-1');

    Http::fake([
        'graph.threads.net/*' => Http::response(threadsPermissionErrorBody(), 400),
    ]);

    $this->driver->fetch($this->account, collect([$post]));

    $report = app(AccountReport::class)->for(
        $this->account->fresh(),
        now()->subDays(6)->startOfDay(),
        now()->endOfDay(),
        'UTC',
    );

    $views = collect($report['totals'])->firstWhere('key', 'views');

    expect($views['value'])->toBeNull()
        ->and($views['status'])->toBe('unavailable')
        ->and($views['reason'])->toBe('permission_missing')
        ->and($views['remedy'])->toBe('reconnect');
});

it('flags only the metrics threads refuses and keeps collecting the rest', function () {
    Exceptions::fake();

    $post1 = threadsPost('thread-1');
    $post2 = threadsPost('thread-2');

    Http::fake(function (Request $request) {
        return match (threadsRequestedMetrics($request)) {
            'views' => Http::response(['data' => [['name' => 'views', 'values' => [['value' => 12]]]]]),
            'likes' => Http::response(['data' => [['name' => 'likes', 'values' => [['value' => 3]]]]]),
            'views,likes' => Http::response([
                'data' => [
                    ['name' => 'views', 'values' => [['value' => 8]]],
                    ['name' => 'likes', 'values' => [['value' => 1]]],
                ],
            ]),
            default => Http::response(threadsDeadMetricBody(), 400),
        };
    });

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    $health = $this->account->refresh()->analytics_metric_health;

    expect($results[$post1->id])->toBe(['views' => 12, 'likes' => 3])
        ->and($results[$post2->id])->toBe(['views' => 8, 'likes' => 1])
        ->and(array_keys($health))->toBe([
            'post:replies',
            'post:reposts',
            'post:quotes',
            'post:shares',
        ])
        ->and($health['post:replies']['reason'])->toBe('metric_deprecated');

    Http::assertSent(fn (Request $request): bool => threadsRequestedMetrics($request) === 'views,likes');

    Exceptions::assertNothingReported();
});

it('stops asking once threads has refused every metric', function () {
    $post1 = threadsPost('thread-1');
    $post2 = threadsPost('thread-2');

    Http::fake([
        'graph.threads.net/*' => Http::response(threadsDeadMetricBody(), 400),
    ]);

    expect($this->driver->fetch($this->account, collect([$post1, $post2])))->toBeEmpty();

    Http::assertSentCount(7);
});

it('does not flag a metric when the insights call fails transiently', function (int $status) {
    $post = threadsPost('thread-1');

    Http::fake([
        'graph.threads.net/*' => Http::response(['error' => ['message' => 'try later']], $status),
    ]);

    expect($this->driver->fetch($this->account, collect([$post])))->toBeEmpty()
        ->and($this->account->refresh()->analytics_metric_health)->toBeNull();
})->with([429, 500]);

it('does not flag a metric when the connection drops', function () {
    Exceptions::fake();

    $post = threadsPost('thread-1');

    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

    expect($this->driver->fetch($this->account, collect([$post])))->toBeEmpty()
        ->and($this->account->refresh()->analytics_metric_health)->toBeNull();

    Exceptions::assertReported(ConnectionException::class);
});

it('keeps a metric whose probe fails transiently instead of flagging it', function () {
    $post = threadsPost('thread-1');

    Http::fake(function (Request $request) {
        return match (threadsRequestedMetrics($request)) {
            'views' => Http::response(['error' => ['message' => 'try later']], 500),
            'likes' => Http::response(['data' => [['name' => 'likes', 'values' => [['value' => 3]]]]]),
            default => Http::response(threadsDeadMetricBody(), 400),
        };
    });

    $results = $this->driver->fetch($this->account, collect([$post]));

    $health = $this->account->refresh()->analytics_metric_health;

    expect($results[$post->id])->toBe(['likes' => 3])
        ->and(array_keys($health))->toBe([
            'post:replies',
            'post:reposts',
            'post:quotes',
            'post:shares',
        ]);

    Http::assertSent(fn (Request $request): bool => threadsRequestedMetrics($request) === 'views');
});

it('omits followers when the insights item carries no value', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads_insights*' => Http::response([
            'data' => [
                ['name' => 'followers_count', 'values' => []],
            ],
        ]),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([]);
});
