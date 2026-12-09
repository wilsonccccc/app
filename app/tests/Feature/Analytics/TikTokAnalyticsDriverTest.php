<?php

use App\Enums\Analytics\MetricStatus;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\Drivers\TikTokAnalyticsDriver;
use App\Services\Analytics\Reporting\AccountReport;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->account = Account::factory()->tiktok()->create();
    $this->driver = app(TikTokAnalyticsDriver::class);
});

/**
 * The recorded reason per metric key, dropping the `since` timestamp so an
 * expectation reads as the claim being made.
 *
 * @return array<string, string>
 */
function tiktokReasonsFor(Account $account): array
{
    return collect($account->refresh()->analytics_metric_health ?? [])
        ->map(fn (array $entry): string => $entry['reason'])
        ->all();
}

it('fetches analytics for posts with platform ids', function () {
    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'video-123'],
    ]);

    Http::fake([
        'open.tiktokapis.com/v2/video/query/*' => Http::response([
            'error' => ['code' => 'ok'],
            'data' => [
                'videos' => [
                    [
                        'id' => 'video-123',
                        'view_count' => 1000,
                        'like_count' => 50,
                        'comment_count' => 10,
                        'share_count' => 5,
                    ],
                ],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toHaveKey($post->id)
        ->and($results[$post->id])->toBe([
            'views' => 1000,
            'likes' => 50,
            'comments' => 10,
            'shares' => 5,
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

it('never sends a publish id, and keeps the rest of its chunk collecting', function () {
    $broken = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'v_pub_url~v2-1.760'],
    ]);

    $healthy = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'video-999'],
    ]);

    Http::fake([
        'open.tiktokapis.com/v2/video/query/*' => Http::response([
            'error' => ['code' => 'ok'],
            'data' => ['videos' => [['id' => 'video-999', 'view_count' => 7]]],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$broken, $healthy]));

    expect($results)->toHaveKey($healthy->id)
        ->and($results)->not->toHaveKey($broken->id);

    /** TikTok refuses the whole request over one bad id, so it must never travel. */
    Http::assertSent(fn ($request) => $request->data()['filters']['video_ids'] === ['video-999']);
});

it('fetches analytics for multiple posts', function () {
    $post1 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'video-1'],
    ]);

    $post2 = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'video-2'],
    ]);

    Http::fake([
        'open.tiktokapis.com/v2/video/query/*' => Http::response([
            'error' => ['code' => 'ok'],
            'data' => [
                'videos' => [
                    [
                        'id' => 'video-1',
                        'view_count' => 100,
                        'like_count' => 10,
                        'comment_count' => 2,
                        'share_count' => 1,
                    ],
                    [
                        'id' => 'video-2',
                        'view_count' => 200,
                        'like_count' => 20,
                        'comment_count' => 4,
                        'share_count' => 2,
                    ],
                ],
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toHaveCount(2)
        ->and($results[$post1->id]['views'])->toBe(100)
        ->and($results[$post2->id]['views'])->toBe(200);
});

it('chunks requests for more than 20 posts', function () {
    $posts = collect();

    for ($i = 1; $i <= 21; $i++) {
        $posts->push(Post::factory()->published()->create([
            'account_id' => $this->account->id,
            'user_id' => $this->account->space->user_id,
            'metadata' => ['platform_id' => "video-{$i}"],
        ]));
    }

    Http::fake([
        'open.tiktokapis.com/v2/video/query/*' => Http::response([
            'error' => ['code' => 'ok'],
            'data' => [
                'videos' => $posts->map(fn ($post) => [
                    'id' => $post->metadata['platform_id'],
                    'view_count' => 100,
                    'like_count' => 10,
                    'comment_count' => 2,
                    'share_count' => 1,
                ])->all(),
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, $posts);

    Http::assertSentCount(2);
});

it('skips failed api calls and continues', function () {
    $posts = collect();

    // Create 21 posts to force 2 chunks (20 + 1)
    for ($i = 1; $i <= 21; $i++) {
        $posts->push(Post::factory()->published()->create([
            'account_id' => $this->account->id,
            'user_id' => $this->account->space->user_id,
            'metadata' => ['platform_id' => "video-{$i}"],
        ]));
    }

    $lastPost = $posts->last();

    Http::fakeSequence()
        ->push(['error' => ['code' => 'invalid_request']], 400)
        ->push([
            'error' => ['code' => 'ok'],
            'data' => [
                'videos' => [
                    [
                        'id' => $lastPost->metadata['platform_id'],
                        'view_count' => 99,
                        'like_count' => 9,
                        'comment_count' => 1,
                        'share_count' => 0,
                    ],
                ],
            ],
        ]);

    $results = $this->driver->fetch($this->account, $posts);

    Http::assertSentCount(2);
    expect($results)->toHaveCount(1)
        ->and($results[$lastPost->id]['views'])->toBe(99);
});

it('reports failed api calls to the exception handler', function () {
    Exceptions::fake();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'video-bad'],
    ]);

    Http::fake([
        'open.tiktokapis.com/v2/video/query/*' => Http::response(['error' => ['code' => 'invalid_request']], 400),
    ]);

    $this->driver->fetch($this->account, collect([$post]));

    Exceptions::assertReported(RequestException::class);
});

it('returns empty array when no posts given', function () {
    Http::fake();

    $results = $this->driver->fetch($this->account, collect());

    expect($results)->toBeEmpty();
});

/**
 * TikTok answers a missing scope with HTTP 200 and an error body, which the
 * driver used to skip as if the chunk were empty. Nothing was stored, and a
 * refused metric and a genuine zero are the same absence on disk.
 */
it('flags every post metric and aborts when a 200 body refuses the scope', function () {
    Exceptions::fake();
    Log::spy();

    $posts = collect();

    for ($i = 1; $i <= 21; $i++) {
        $posts->push(Post::factory()->published()->create([
            'account_id' => $this->account->id,
            'user_id' => $this->account->space->user_id,
            'metadata' => ['platform_id' => "video-{$i}"],
        ]));
    }

    Http::fake([
        'open.tiktokapis.com/v2/video/query/*' => Http::response([
            'error' => [
                'code' => 'scope_not_authorized',
                'message' => 'The access token does not have the required scope',
            ],
        ]),
    ]);

    $results = $this->driver->fetch($this->account, $posts);

    expect($results)->toBeEmpty();

    // One `fields` list covers every metric, so the refusal is account-wide:
    // the second chunk is never asked.
    Http::assertSentCount(1);
    Exceptions::assertNothingReported();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context) => str_contains($message, 'video stats scope')
            && $context['account_id'] === $this->account->id
            && $context['error_code'] === 'scope_not_authorized')
        ->once();

    expect(tiktokReasonsFor($this->account))->toBe([
        'post:views' => 'permission_missing',
        'post:likes' => 'permission_missing',
        'post:comments' => 'permission_missing',
        'post:shares' => 'permission_missing',
    ]);
});

it('flags the same refusal when it arrives as a 401', function () {
    Exceptions::fake();
    Log::spy();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'video-1'],
    ]);

    Http::fake([
        'open.tiktokapis.com/v2/video/query/*' => Http::response([
            'error' => ['code' => 'scope_permission_missed', 'message' => 'permission missed'],
        ], 401),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toBeEmpty()
        ->and(tiktokReasonsFor($this->account))->toBe([
            'post:views' => 'permission_missing',
            'post:likes' => 'permission_missing',
            'post:comments' => 'permission_missing',
            'post:shares' => 'permission_missing',
        ]);

    // A refusal the user can act on is not a crash report.
    Exceptions::assertNothingReported();
});

/**
 * Quota, spam throttling and TikTok's own outages clear on their own by the
 * next run, so flagging them would tell the user to reconnect a healthy
 * connection.
 */
it('does not flag a transient refusal', function (int $status, array $body) {
    Exceptions::fake();

    $post = Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'metadata' => ['platform_id' => 'video-1'],
    ]);

    Http::fake([
        'open.tiktokapis.com/v2/video/query/*' => Http::response($body, $status),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toBeEmpty()
        ->and($this->account->refresh()->analytics_metric_health)->toBeNull();

    Exceptions::assertNothingReported();
})->with([
    'rate limit in a 200 body' => [200, ['error' => ['code' => 'rate_limit_exceeded', 'message' => 'slow down']]],
    'server error in a 200 body' => [200, ['error' => ['code' => 'internal_error', 'message' => 'oops']]],
    'http rate limit' => [429, ['error' => ['code' => 'rate_limit_exceeded']]],
    'http server error' => [500, ['error' => ['code' => 'internal_error']]],
]);

/**
 * The flag exists to change what the report serves. Without it the post has no
 * stored views, MetricSet coalesces the absence to 0, and the page quotes that
 * zero as measured.
 */
it('serves a refused metric as unavailable rather than a zero', function () {
    Exceptions::fake();

    $this->account->update(['analytics_fetched_at' => now()]);

    Post::factory()->published()->create([
        'account_id' => $this->account->id,
        'user_id' => $this->account->space->user_id,
        'published_at' => now()->subDay(),
        'metadata' => ['platform_id' => 'video-1'],
        'analytics' => [],
    ]);

    Http::fake([
        'open.tiktokapis.com/v2/video/query/*' => Http::response([
            'error' => ['code' => 'scope_not_authorized', 'message' => 'no scope'],
        ]),
    ]);

    $this->driver->fetch($this->account, Post::query()->where('account_id', $this->account->id)->get());

    $report = app(AccountReport::class)->for(
        $this->account->fresh(),
        now()->subDays(6)->startOfDay(),
        now()->endOfDay(),
        'UTC',
    );

    $views = collect($report['totals'])->firstWhere('key', 'views');

    expect($views['value'])->toBeNull()
        ->and($views['status'])->toBe(MetricStatus::Unavailable->value)
        ->and($views['reason'])->toBe('permission_missing')
        ->and($views['remedy'])->toBe('reconnect');
});
