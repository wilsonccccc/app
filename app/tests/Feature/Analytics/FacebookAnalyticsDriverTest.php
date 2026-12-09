<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\User;
use App\Services\Analytics\Drivers\FacebookAnalyticsDriver;
use App\Services\OAuth\AccountScopes;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->account = Account::factory()->facebook()->create();
    $this->driver = app(FacebookAnalyticsDriver::class);
});

/**
 * The recorded reason per metric key, dropping the `since` timestamp so an
 * expectation reads as the claim being made.
 *
 * @return array<string, string>
 */
function reasonsFor(Account $account): array
{
    return collect($account->refresh()->analytics_metric_health ?? [])
        ->map(fn (array $entry): string => $entry['reason'])
        ->all();
}

/**
 * A body both non-insights calls can read: the reactions call takes `shares`
 * and the two aliases, the comments call takes `comments`, and neither is
 * confused by the other's keys.
 *
 * @return array<string, mixed>
 */
function fbEngagement(int $shares = 0, int $likes = 0, int $loves = 0, int $comments = 0): array
{
    return [
        'shares' => ['count' => $shares],
        'like_reactions' => ['summary' => ['total_count' => $likes]],
        'love_reactions' => ['summary' => ['total_count' => $loves]],
        'comments' => ['summary' => ['total_count' => $comments]],
    ];
}

function fbPost(Account $account, string $platformId): Post
{
    return Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => $platformId],
    ]);
}

it('fetches analytics for posts with platform ids', function () {
    $post = fbPost($this->account, 'page_post-123');

    Http::fake([
        'graph.facebook.com/v22.0/page_post-123/insights*' => Http::response([
            'data' => [
                ['name' => 'post_total_media_view_unique', 'values' => [['value' => 800]]],
                ['name' => 'post_clicks', 'values' => [['value' => 50]]],
            ],
        ]),
        'graph.facebook.com/v22.0/page_post-123?fields=*' => Http::response(
            fbEngagement(shares: 3, likes: 42, loves: 7, comments: 12)
        ),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results)->toHaveKey($post->id)
        ->and($results[$post->id])->toBe([
            'reach' => 800,
            'clicks' => 50,
            'shares' => 3,
            'likes' => 42,
            'loves' => 7,
            'comments' => 12,
        ]);

    expect(reasonsFor($this->account))->toBe([]);
});

it('reads reactions from the reactions edge, not from insights', function () {
    $post = fbPost($this->account, 'fb-react');

    Http::fake([
        'graph.facebook.com/v22.0/fb-react/insights*' => Http::response(['data' => []]),
        'graph.facebook.com/v22.0/fb-react?fields=*' => Http::response(fbEngagement(likes: 11, loves: 4)),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    // post_reactions_*_total need read_insights; the reactions edge needs only
    // pages_read_engagement, so likes and loves must survive an empty insights
    // response entirely.
    expect($results[$post->id]['likes'])->toBe(11)
        ->and($results[$post->id]['loves'])->toBe(4);

    Http::assertSent(fn ($request) => str_contains(urldecode($request->url()), 'reactions.type(LIKE)')
        && str_contains(urldecode($request->url()), 'reactions.type(LOVE)'));

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'post_reactions_like_total'));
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
    $post1 = fbPost($this->account, 'fb-1');
    $post2 = fbPost($this->account, 'fb-2');

    Http::fake([
        'graph.facebook.com/v22.0/fb-1/insights*' => Http::response([
            'data' => [['name' => 'post_total_media_view_unique', 'values' => [['value' => 100]]]],
        ]),
        'graph.facebook.com/v22.0/fb-1?fields=*' => Http::response(fbEngagement(likes: 10, comments: 1)),
        'graph.facebook.com/v22.0/fb-2/insights*' => Http::response([
            'data' => [['name' => 'post_total_media_view_unique', 'values' => [['value' => 200]]]],
        ]),
        'graph.facebook.com/v22.0/fb-2?fields=*' => Http::response(fbEngagement(shares: 2, likes: 20, comments: 4)),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toHaveCount(2)
        ->and($results[$post1->id]['reach'])->toBe(100)
        ->and($results[$post1->id]['comments'])->toBe(1)
        ->and($results[$post2->id]['reach'])->toBe(200)
        ->and($results[$post2->id]['shares'])->toBe(2);
});

it('records the metrics Meta answers 200 with nothing for, instead of storing them as zero', function () {
    Exceptions::fake();

    $post = fbPost($this->account, 'fb-empty');

    Http::fake([
        // Graph does not error when the token lacks read_insights. It answers
        // 200 with an empty data array, which is the whole reason this driver
        // has to write the absence down.
        'graph.facebook.com/v22.0/fb-empty/insights*' => Http::response(['data' => []]),
        'graph.facebook.com/v22.0/fb-empty?fields=*' => Http::response(fbEngagement(shares: 1, likes: 9, comments: 2)),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->toBe([
        'shares' => 1,
        'likes' => 9,
        'loves' => 0,
        'comments' => 2,
    ]);

    expect(reasonsFor($this->account))->toBe([
        'post:reach' => 'not_supported',
        'post:clicks' => 'not_supported',
    ]);

    Exceptions::assertNothingReported();
});

it('does not store a zero for a metric Meta names but puts no value on', function () {
    $post = fbPost($this->account, 'fb-valueless');

    Http::fake([
        'graph.facebook.com/v22.0/fb-valueless/insights*' => Http::response([
            'data' => [
                ['name' => 'post_total_media_view_unique', 'values' => []],
                ['name' => 'post_clicks', 'values' => [['value' => 7]]],
            ],
        ]),
        'graph.facebook.com/v22.0/fb-valueless?fields=*' => Http::response(fbEngagement()),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->not->toHaveKey('reach')
        ->and($results[$post->id]['clicks'])->toBe(7)
        ->and(reasonsFor($this->account))->toBe(['post:reach' => 'not_supported']);
});

it('offers a reconnect only to an account that could hold read_insights', function () {
    $owner = User::factory()->appOwner()->create();
    $account = Account::factory()->facebook()->for(
        \App\Models\Space::factory()->for($owner)
    )->create();

    $post = fbPost($account, 'fb-owner');

    Http::fake([
        'graph.facebook.com/v22.0/fb-owner/insights*' => Http::response(['data' => []]),
        'graph.facebook.com/v22.0/fb-owner?fields=*' => Http::response(fbEngagement()),
    ]);

    $this->driver->fetch($account, collect([$post]));

    // read_insights is requested for the app owner, so a page of theirs that
    // reports nothing is a grant they can go and give.
    expect(reasonsFor($account))->toBe([
        'post:reach' => 'permission_missing',
        'post:clicks' => 'permission_missing',
    ]);
});

it('does not offer a reconnect once read_insights is actually granted', function () {
    $owner = User::factory()->appOwner()->create();
    $account = Account::factory()->facebook()->for(
        \App\Models\Space::factory()->for($owner)
    )->create();

    app(AccountScopes::class)->recordGranted($account, ['pages_read_engagement', 'read_insights']);

    $post = fbPost($account, 'fb-granted');

    Http::fake([
        'graph.facebook.com/v22.0/fb-granted/insights*' => Http::response(['data' => []]),
        'graph.facebook.com/v22.0/fb-granted?fields=*' => Http::response(fbEngagement()),
    ]);

    $this->driver->fetch($account, collect([$post]));

    // The permission is there and Meta still reports nothing, so reconnecting
    // would change nothing and must not be advertised.
    expect(reasonsFor($account))->toBe([
        'post:reach' => 'not_supported',
        'post:clicks' => 'not_supported',
    ]);
});

it('stops asking for insights once Meta refuses the permission outright', function () {
    Exceptions::fake();

    $post1 = fbPost($this->account, 'fb-a');
    $post2 = fbPost($this->account, 'fb-b');

    Http::fake(function ($request) {
        if (str_contains($request->url(), '/insights')) {
            return Http::response([
                'error' => ['message' => '(#200) Requires read_insights permission', 'code' => 200],
            ], 400);
        }

        return Http::response(fbEngagement(likes: 3));
    });

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results[$post1->id]['likes'])->toBe(3)
        ->and($results[$post2->id]['likes'])->toBe(3);

    // A permission is an account-wide answer: one refusal, then two calls per
    // post for the metrics that need no permission at all.
    Http::assertSentCount(5);

    expect(reasonsFor($this->account))->toBe([
        'post:reach' => 'not_supported',
        'post:clicks' => 'not_supported',
    ]);

    // Expected and already recorded on the account, so not Sentry's problem.
    Exceptions::assertNothingReported();
});

it('keeps insights and reactions when comments are gated by a missing permission, without reporting', function () {
    Exceptions::fake();
    Log::spy();

    $post = fbPost($this->account, 'fb-no-comments');

    Http::fake(function ($request) {
        if (str_contains($request->url(), '/insights')) {
            return Http::response([
                'data' => [
                    ['name' => 'post_total_media_view_unique', 'values' => [['value' => 555]]],
                    ['name' => 'post_clicks', 'values' => [['value' => 25]]],
                ],
            ]);
        }

        if (str_contains(urldecode($request->url()), 'comments.summary')) {
            return Http::response([
                'error' => ['message' => "(#10) This endpoint requires the 'pages_read_user_content' permission", 'code' => 10],
            ], 400);
        }

        return Http::response(fbEngagement(shares: 6, likes: 4, loves: 1));
    });

    $results = $this->driver->fetch($this->account, collect([$post]));

    // Shares used to ride on the comments call and died with it. They need only
    // pages_read_engagement, so they must survive.
    expect($results[$post->id])->toBe([
        'reach' => 555,
        'clicks' => 25,
        'shares' => 6,
        'likes' => 4,
        'loves' => 1,
    ]);

    Exceptions::assertNothingReported();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context) => str_contains($message, 'pages_read_user_content')
            && $context['account_id'] === $this->account->id
            && $context['post_id'] === $post->id)
        ->once();

    // A log line is not readable by the report; the reason has to be on the
    // account so comments are served as unavailable, not as zero.
    expect(reasonsFor($this->account))->toBe(['post:comments' => 'permission_missing']);
});

it('flags reactions and shares when their own call is refused', function () {
    Exceptions::fake();
    Log::spy();

    $post = fbPost($this->account, 'fb-no-react');

    Http::fake(function ($request) {
        if (str_contains($request->url(), '/insights')) {
            return Http::response(['data' => [['name' => 'post_clicks', 'values' => [['value' => 2]]]]]);
        }

        if (str_contains(urldecode($request->url()), 'comments.summary')) {
            return Http::response(fbEngagement(comments: 5));
        }

        return Http::response([
            'error' => ['message' => '(#10) Application does not have permission for this action', 'code' => 10],
        ], 400);
    });

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->toBe(['clicks' => 2, 'comments' => 5]);

    expect(reasonsFor($this->account))->toBe([
        'post:shares' => 'permission_missing',
        'post:likes' => 'permission_missing',
        'post:loves' => 'permission_missing',
        'post:reach' => 'not_supported',
    ]);

    Exceptions::assertNothingReported();
});

it('flags insights instead of reporting when Meta refuses to load the post', function () {
    Exceptions::fake();
    Log::spy();

    $post = fbPost($this->account, 'fb-refused');

    Http::fake(function ($request) {
        if (str_contains($request->url(), '/insights')) {
            return Http::response([
                'error' => [
                    'message' => "Unsupported get request. Object with ID 'fb-refused' does not exist, cannot be loaded due to missing permissions, or does not support this operation.",
                    'type' => 'GraphMethodException',
                    'code' => 100,
                    'error_subcode' => 33,
                ],
            ], 400);
        }

        return Http::response(fbEngagement(shares: 2, likes: 9));
    });

    $results = $this->driver->fetch($this->account, collect([$post]));

    // The refusal is Meta's third dialect for a permission it has always
    // answered with codes 10 and 200 elsewhere on the same post, so it belongs
    // in the log with them, not in Sentry once per post every four hours.
    expect($results[$post->id])->toBe([
        'shares' => 2,
        'likes' => 9,
        'loves' => 0,
        'comments' => 0,
    ]);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context) => str_contains($message, 'insights refused')
            && $context['account_id'] === $this->account->id
            && $context['platform_id'] === 'fb-refused')
        ->once();

    // Meta answered definitively, so the absence is a hole and not an outage:
    // the page has to say so rather than serve it as a measured zero.
    expect(reasonsFor($this->account))->toBe([
        'post:reach' => 'not_supported',
        'post:clicks' => 'not_supported',
    ]);

    Exceptions::assertNothingReported();
});

it('keeps asking for insights after a refused post', function () {
    Exceptions::fake();
    Log::spy();

    $gone = fbPost($this->account, 'fb-gone');
    $alive = fbPost($this->account, 'fb-alive');

    Http::fake(function ($request) {
        if (! str_contains($request->url(), '/insights')) {
            return Http::response(fbEngagement());
        }

        if (str_contains($request->url(), 'fb-gone')) {
            return Http::response([
                'error' => [
                    'message' => "Unsupported get request. Object with ID 'fb-gone' does not exist, cannot be loaded due to missing permissions, or does not support this operation.",
                    'type' => 'GraphMethodException',
                    'code' => 100,
                    'error_subcode' => 33,
                ],
            ], 400);
        }

        return Http::response([
            'data' => [['name' => 'post_total_media_view_unique', 'values' => [['value' => 42]]]],
        ]);
    });

    $results = $this->driver->fetch($this->account, collect([$gone, $alive]));

    // One deleted post reads exactly like a refused Page, so unlike codes 10
    // and 200 this must not switch insights off for the posts behind it.
    expect($results[$alive->id]['reach'])->toBe(42);

    // And the sweep still flags only what nothing reported all run.
    expect(reasonsFor($this->account))->toBe(['post:clicks' => 'not_supported']);

    Exceptions::assertNothingReported();
});

it('probes metrics individually when Meta rejects one and keeps the survivors', function () {
    Exceptions::fake();
    Log::spy();

    $post1 = fbPost($this->account, 'fb-a');
    $post2 = fbPost($this->account, 'fb-b');

    $alive = ['post_clicks'];

    Http::fake(function ($request) use ($alive) {
        if (! str_contains($request->url(), '/insights')) {
            return Http::response(fbEngagement(shares: 1, comments: 2));
        }

        $metrics = explode(',', $request->data()['metric']);

        if (array_diff($metrics, $alive) !== []) {
            return Http::response([
                'error' => ['message' => '(#100) The value must be a valid insights metric', 'type' => 'OAuthException', 'code' => 100],
            ], 400);
        }

        return Http::response([
            'data' => array_map(fn (string $m) => ['name' => $m, 'values' => [['value' => 5]]], $metrics),
        ]);
    });

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results[$post1->id]['clicks'])->toBe(5)
        ->and($results[$post2->id]['clicks'])->toBe(5);

    // post1: combined + 2 probes + 2 engagement, post2: trimmed combined + 2.
    Http::assertSentCount(8);

    Log::shouldHaveReceived('warning')->once()->with('Facebook insights metrics rejected by Meta, continuing without them', [
        'account_id' => $this->account->id,
        'platform_id' => 'fb-a',
        'invalid' => ['post_total_media_view_unique'],
        'valid' => $alive,
    ]);

    // Deprecation has no remedy and the end-of-run sweep's reason does; the
    // more specific answer must not be overwritten by the vaguer one.
    expect(reasonsFor($this->account))->toBe(['post:reach' => 'metric_deprecated']);

    Exceptions::assertNothingReported();
});

it('keeps probing later posts when one post answers no metric at all', function () {
    Exceptions::fake();
    Log::spy();

    $video = fbPost($this->account, 'fb-video');
    $normal = fbPost($this->account, 'fb-normal');

    Http::fake(function ($request) {
        if (! str_contains($request->url(), '/insights')) {
            return Http::response(fbEngagement());
        }

        if (str_contains($request->url(), 'fb-video')) {
            return Http::response([
                'error' => ['message' => '(#100) The value must be a valid insights metric', 'type' => 'OAuthException', 'code' => 100],
            ], 400);
        }

        return Http::response([
            'data' => [['name' => 'post_total_media_view_unique', 'values' => [['value' => 77]]]],
        ]);
    });

    $results = $this->driver->fetch($this->account, collect([$video, $normal]));

    // A node that answers no post_* metric is one odd post, not Meta retiring
    // the catalogue mid-run — the next post must still be asked.
    expect($results[$normal->id]['reach'])->toBe(77);
});

it('keeps engagement when the insights call fails, without inventing a reason', function () {
    Exceptions::fake();

    $post = fbPost($this->account, 'fb-no-insights');

    Http::fake([
        'graph.facebook.com/v22.0/fb-no-insights/insights*' => Http::response(['error' => 'oops'], 500),
        'graph.facebook.com/v22.0/fb-no-insights?fields=*' => Http::response(fbEngagement(shares: 4, comments: 8)),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post]));

    expect($results[$post->id])->toBe([
        'shares' => 4,
        'likes' => 0,
        'loves' => 0,
        'comments' => 8,
    ]);

    // An outage is not a hole in what the Page publishes. Blanking reach on a
    // bad afternoon would be its own lie.
    expect(reasonsFor($this->account))->toBe([]);
});

it('skips posts when every call fails', function () {
    $post1 = fbPost($this->account, 'bad-post');
    $post2 = fbPost($this->account, 'good-post');

    Http::fake([
        'graph.facebook.com/v22.0/bad-post/insights*' => Http::response(['error' => 'no'], 400),
        'graph.facebook.com/v22.0/bad-post?fields=*' => Http::response(['error' => 'no'], 400),
        'graph.facebook.com/v22.0/good-post/insights*' => Http::response([
            'data' => [['name' => 'post_total_media_view_unique', 'values' => [['value' => 99]]]],
        ]),
        'graph.facebook.com/v22.0/good-post?fields=*' => Http::response(fbEngagement()),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toHaveCount(1)
        ->and($results)->not->toHaveKey($post1->id)
        ->and($results[$post2->id]['reach'])->toBe(99);
});

it('reports failed calls to the exception handler', function () {
    Exceptions::fake();

    $post = fbPost($this->account, 'bad-post');

    Http::fake([
        'graph.facebook.com/v22.0/bad-post/insights*' => Http::response(['error' => 'no'], 400),
        'graph.facebook.com/v22.0/bad-post?fields=*' => Http::response(['error' => 'no'], 400),
    ]);

    $this->driver->fetch($this->account, collect([$post]));

    // Insights, reactions and comments are three calls now, so three reports.
    Exceptions::assertReportedCount(3);
    Exceptions::assertReported(RequestException::class);
});

it('returns empty array when no posts given', function () {
    Http::fake();

    $results = $this->driver->fetch($this->account, collect());

    expect($results)->toBeEmpty();
});

it('flags the account for reconnection and aborts when the token is revoked', function () {
    Exceptions::fake();

    $post1 = fbPost($this->account, 'fb-1');
    $post2 = fbPost($this->account, 'fb-2');

    Http::fake([
        'graph.facebook.com/*' => Http::response([
            'error' => [
                'message' => 'Error validating access token: The session has been invalidated because the user changed their password.',
                'type' => 'OAuthException',
                'code' => 190,
                'error_subcode' => 460,
            ],
        ], 400),
    ]);

    $results = $this->driver->fetch($this->account, collect([$post1, $post2]));

    expect($results)->toBeEmpty()
        ->and($this->account->refresh()->disconnected_at)->not->toBeNull();

    Http::assertSentCount(1);
    Exceptions::assertNothingReported();
});

it('fetches account metrics', function () {
    Http::fake([
        'graph.facebook.com/v22.0/*' => Http::response([
            'followers_count' => 5400,
            'fan_count' => 5100,
        ]),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([
        'followers' => 5400,
        'likes' => 5100,
    ]);
});

it('returns no account metrics and reports when the api call fails', function () {
    Exceptions::fake();

    Http::fake([
        'graph.facebook.com/*' => Http::response(['error' => 'nope'], 400),
    ]);

    expect($this->driver->fetchAccountMetrics($this->account))->toBe([]);

    Exceptions::assertReported(RequestException::class);
});
