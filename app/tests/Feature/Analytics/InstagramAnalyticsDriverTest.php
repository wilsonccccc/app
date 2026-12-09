<?php

use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\Drivers\InstagramAnalyticsDriver;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->account = Account::factory()->instagram()->create();
    $this->driver = new InstagramAnalyticsDriver;
});

it('fetches analytics for posts with platform ids', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'ig-123'],
    ]);

    Http::fake([
        'graph.instagram.com/v22.0/ig-123/insights*' => Http::response([
            'data' => [
                ['name' => 'views', 'values' => [['value' => 500]]],
                ['name' => 'reach', 'values' => [['value' => 300]]],
                ['name' => 'likes', 'values' => [['value' => 42]]],
                ['name' => 'comments', 'values' => [['value' => 5]]],
                ['name' => 'shares', 'values' => [['value' => 3]]],
                ['name' => 'saved', 'values' => [['value' => 8]]],
                ['name' => 'total_interactions', 'values' => [['value' => 58]]],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toHaveKey($post->id)
        ->and($results[$post->id])->toBe([
            'views' => 500,
            'reach' => 300,
            'likes' => 42,
            'comments' => 5,
            'shares' => 3,
            'saved' => 8,
            'total_interactions' => 58,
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
        'metadata' => ['platform_id' => 'ig-1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'ig-2'],
    ]);

    Http::fake([
        'graph.instagram.com/v22.0/ig-1/insights*' => Http::response([
            'data' => [
                ['name' => 'views', 'values' => [['value' => 100]]],
                ['name' => 'likes', 'values' => [['value' => 10]]],
            ],
        ]),
        'graph.instagram.com/v22.0/ig-2/insights*' => Http::response([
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

it('bounds the concurrent sweep after a successful authorization probe', function () {
    $posts = collect(range(1, 3))->map(fn (int $number): Post => Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => "ig-{$number}"],
    ]));

    $originalFactory = Http::getFacadeRoot();
    $factory = new class extends HttpFactory
    {
        public ?int $requestedConcurrency = null;

        /** @return array<array-key, mixed> */
        public function pool(callable $callback, ?int $concurrency = null): array
        {
            $this->requestedConcurrency = $concurrency;

            return $this->createPendingRequest()->pool($callback, $concurrency);
        }
    };

    Http::swap($factory);

    try {
        $factory->fake([
            'graph.instagram.com/v22.0/*/insights*' => HttpFactory::response([
                'data' => [['name' => 'views', 'values' => [['value' => 10]]]],
            ]),
        ]);

        $results = $this->driver->fetch($this->account, $posts);

        $factory->assertSentCount(3);
    } finally {
        Http::swap($originalFactory);
    }

    expect($factory->requestedConcurrency)->toBe(5)
        ->and($results)->toHaveCount(3);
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
        'graph.instagram.com/v22.0/bad-post/insights*' => Http::response(['error' => 'Not supported'], 400),
        'graph.instagram.com/v22.0/good-post/insights*' => Http::response([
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
        'graph.instagram.com/v22.0/bad-post/insights*' => Http::response(['error' => 'Not supported'], 400),
    ]);

    $this->driver->fetch($this->account, collect([$post]));

    Exceptions::assertReported(RequestException::class);
});

it('flags posts that no longer exist on instagram without reporting', function () {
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
        'graph.instagram.com/v22.0/gone-post/insights*' => Http::response([
            'error' => [
                'message' => "Unsupported get request. Object with ID 'gone-post' does not exist, cannot be loaded due to missing permissions, or does not support this operation.",
                'type' => 'IGApiException',
                'code' => 100,
                'error_subcode' => 33,
            ],
        ], 400),
        'graph.instagram.com/v22.0/alive-post/insights*' => Http::response([
            'data' => [
                ['name' => 'views', 'values' => [['value' => 7]]],
            ],
        ]),
    ]);

    Log::shouldReceive('warning')->once();

    $results = $this->driver->fetch($this->account, collect([$gone, $alive]));

    expect($results)->toHaveCount(1)
        ->and($results[$alive->id]['views'])->toBe(7)
        ->and($gone->refresh()->platform_unavailable_at)->not->toBeNull()
        ->and($alive->refresh()->platform_unavailable_at)->toBeNull();

    Exceptions::assertNothingReported();
});

it('aborts account fetch on insights permission error without reporting', function () {
    Exceptions::fake();

    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'ig-1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'ig-2'],
    ]);

    Http::fake([
        'graph.instagram.com/v22.0/ig-1/insights*' => Http::response([
            'error' => [
                'message' => 'Application does not have permission for this action',
                'type' => 'OAuthException',
                'code' => 10,
            ],
        ], 400),
        'graph.instagram.com/v22.0/ig-2/insights*' => Http::response([
            'data' => [['name' => 'views', 'values' => [['value' => 100]]]],
        ]),
    ]);

    Log::shouldReceive('warning')
        ->once()
        ->with('Instagram analytics: token missing insights permission, aborting account fetch', \Mockery::on(function ($context) {
            return ($context['account_id'] ?? null) === $this->account->id
                && ($context['status'] ?? null) === 400
                && str_contains($context['body'] ?? '', 'permission');
        }));

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toBeEmpty();
    Http::assertSentCount(1);
    Exceptions::assertNothingReported();

    // The abort skips every remaining post, so the whole post-scope catalogue
    // is uncollected and must say so rather than read as a run of zeroes.
    expect(collect($this->account->refresh()->analytics_metric_health)
        ->map(fn (array $entry): string => $entry['reason'])
        ->all()
    )->toBe([
        'post:views' => 'permission_missing',
        'post:reach' => 'permission_missing',
        'post:likes' => 'permission_missing',
        'post:comments' => 'permission_missing',
        'post:saved' => 'permission_missing',
        'post:shares' => 'permission_missing',
        'post:total_interactions' => 'permission_missing',
    ]);
});

it('treats 403 responses as permission errors and aborts', function () {
    Exceptions::fake();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'ig-1'],
    ]);

    Http::fake([
        'graph.instagram.com/v22.0/ig-1/insights*' => Http::response(['error' => 'Forbidden'], 403),
    ]);

    Log::shouldReceive('warning')->once();

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toBeEmpty();
    Exceptions::assertNothingReported();
});

it('keeps metrics fetched before a permission error', function () {
    Exceptions::fake();

    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'ig-1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'ig-2'],
    ]);

    Http::fake([
        'graph.instagram.com/v22.0/ig-1/insights*' => Http::response([
            'data' => [['name' => 'views', 'values' => [['value' => 100]]]],
        ]),
        'graph.instagram.com/v22.0/ig-2/insights*' => Http::response([
            'error' => ['type' => 'OAuthException', 'code' => 200],
        ], 400),
    ]);

    Log::shouldReceive('warning')->once();

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toHaveCount(1)
        ->and($results[$post1->id]['views'])->toBe(100);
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
        'metadata' => ['platform_id' => 'ig-1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'ig-2'],
    ]);

    Http::fake([
        'graph.instagram.com/v22.0/ig-1/insights*' => Http::response([
            'error' => [
                'message' => 'Error validating access token: The session has been invalidated because the user changed their password.',
                'type' => 'OAuthException',
                'code' => 190,
                'error_subcode' => 460,
            ],
        ], 400),
        'graph.instagram.com/v22.0/ig-2/insights*' => Http::response([
            'data' => [['name' => 'views', 'values' => [['value' => 100]]]],
        ]),
    ]);

    Log::shouldReceive('warning')
        ->once()
        ->with('Instagram analytics: access token revoked, account flagged for reconnection', \Mockery::on(function ($context) {
            return ($context['account_id'] ?? null) === $this->account->id
                && str_contains($context['body'] ?? '', 'invalidated');
        }));

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toBeEmpty()
        ->and($this->account->refresh()->disconnected_at)->not->toBeNull();

    Http::assertSentCount(1);
    Exceptions::assertNothingReported();
});

it('fetches account metrics', function () {
    Http::fake([
        'graph.instagram.com/v22.0/*' => Http::response([
            'followers_count' => 1200,
            'follows_count' => 300,
            'media_count' => 88,
        ]),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([
        'followers' => 1200,
        'following' => 300,
        'posts' => 88,
    ]);
});

it('logs but does not report when meta returns a server-side error on insights', function () {
    Exceptions::fake();
    Log::spy();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'ig-media-1'],
    ]);

    Http::fake([
        'graph.instagram.com/*' => Http::response([
            'error' => ['code' => 1, 'message' => 'An unknown error occurred'],
        ], 500),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toBeEmpty()
        ->and($post->refresh()->platform_unavailable_at)->toBeNull()
        ->and($this->account->refresh()->disconnected_at)->toBeNull();

    Log::shouldHaveReceived('warning')->once()->with('Analytics provider request failed server-side', [
        'driver' => InstagramAnalyticsDriver::class,
        'status' => 500,
        'body' => '{"error":{"code":1,"message":"An unknown error occurred"}}',
    ]);

    Exceptions::assertNothingReported();
});

it('returns no account metrics and reports when the api call fails', function () {
    Exceptions::fake();

    Http::fake([
        'graph.instagram.com/*' => Http::response(['error' => 'nope'], 400),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([]);

    Exceptions::assertReported(RequestException::class);
});

it('skips account metrics without reporting when the token lacks permission', function () {
    Exceptions::fake();

    Http::fake([
        'graph.instagram.com/*' => Http::response([
            'error' => ['type' => 'OAuthException', 'code' => 10, 'message' => 'Permission denied'],
        ], 403),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([]);

    Exceptions::assertNothingReported();
});
