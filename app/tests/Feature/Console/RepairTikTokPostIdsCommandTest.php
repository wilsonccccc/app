<?php

use App\Jobs\FetchPostAnalytics;
use App\Models\Account;
use App\Models\Post;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Bus::fake();
    Sleep::fake();
    $this->account = Account::factory()->tiktok()->create();
});

/**
 * @param  array<string, mixed>  $metadata
 */
function tiktokStoredPost(Account $account, array $metadata, ?string $publishedAt = null): Post
{
    return Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => $metadata,
        'published_at' => $publishedAt ?? now()->subDay(),
    ]);
}

function tiktokStatus(array $data): array
{
    return ['open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response(['data' => $data])];
}

it('rewrites a publish id to the video it produced', function () {
    $post = tiktokStoredPost($this->account, ['platform_id' => 'v_pub_url~v2-1.760']);

    Http::fake(tiktokStatus([
        'status' => 'PUBLISH_COMPLETE',
        'publicaly_available_post_id' => ['7412345678901234567'],
    ]));

    $this->artisan('posts:repair-tiktok-ids')->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('7412345678901234567')
        ->and($post->metadata['tiktok_publish_id'])->toBe('v_pub_url~v2-1.760');
});

it('fills in the video id of a post published without one', function () {
    $post = tiktokStoredPost($this->account, ['tiktok_publish_id' => 'v_pub_url~v2-1.761']);

    Http::fake(tiktokStatus([
        'status' => 'PUBLISH_COMPLETE',
        'publicaly_available_post_id' => ['7412345678901234568'],
    ]));

    $this->artisan('posts:repair-tiktok-ids')->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('7412345678901234568');
});

it('leaves posts already stored under a video id alone', function () {
    $post = tiktokStoredPost($this->account, ['platform_id' => '7412345678901234569']);

    Http::fake();

    $this->artisan('posts:repair-tiktok-ids')->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('7412345678901234569');
    Http::assertNothingSent();
});

it('leaves a recent post pending while moderation could still be running', function () {
    $post = tiktokStoredPost($this->account, ['tiktok_publish_id' => 'v_pub_url~v2-1.762'], now()->subDay());

    Http::fake(tiktokStatus(['status' => 'PUBLISH_COMPLETE']));

    $this->artisan('posts:repair-tiktok-ids')->assertSuccessful();

    expect($post->refresh()->platform_unavailable_at)->toBeNull()
        ->and($post->metadata)->not->toHaveKey('platform_id');
});

it('retires a post TikTok still names no video for once the grace period is up', function () {
    $post = tiktokStoredPost($this->account, ['tiktok_publish_id' => 'v_pub_url~v2-1.763'], now()->subDays(10));

    Http::fake(tiktokStatus(['status' => 'PUBLISH_COMPLETE']));

    $this->artisan('posts:repair-tiktok-ids')->assertSuccessful();

    expect($post->refresh()->platform_unavailable_at)->not->toBeNull();
});

it('retires a post whose publish id TikTok no longer answers for', function () {
    $post = tiktokStoredPost($this->account, ['platform_id' => 'v_pub_url~v2-1.764'], now()->subDays(30));

    Http::fake([
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response(['error' => ['code' => 'invalid_publish_id']], 400),
    ]);

    $this->artisan('posts:repair-tiktok-ids')->assertSuccessful();

    expect($post->refresh()->platform_unavailable_at)->not->toBeNull()
        ->and($post->metadata['platform_id'])->toBe('v_pub_url~v2-1.764');
});

it('writes nothing on a dry run', function () {
    $post = tiktokStoredPost($this->account, ['platform_id' => 'v_pub_url~v2-1.765']);

    Http::fake(tiktokStatus([
        'status' => 'PUBLISH_COMPLETE',
        'publicaly_available_post_id' => ['7412345678901234570'],
    ]));

    $this->artisan('posts:repair-tiktok-ids', ['--dry-run' => true])->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('v_pub_url~v2-1.765');
});

it('only touches the account it was given', function () {
    $other = Account::factory()->tiktok()->create();

    $mine = tiktokStoredPost($this->account, ['platform_id' => 'v_pub_url~v2-1.766']);
    $theirs = tiktokStoredPost($other, ['platform_id' => 'v_pub_url~v2-1.767']);

    Http::fake(tiktokStatus([
        'status' => 'PUBLISH_COMPLETE',
        'publicaly_available_post_id' => ['7412345678901234571'],
    ]));

    $this->artisan('posts:repair-tiktok-ids', ['--account' => $this->account->id])->assertSuccessful();

    expect($mine->refresh()->metadata['platform_id'])->toBe('7412345678901234571')
        ->and($theirs->refresh()->metadata['platform_id'])->toBe('v_pub_url~v2-1.767');
});

it('ignores posts on other socials', function () {
    $threads = Account::factory()->create(['social' => 'threads']);
    $post = tiktokStoredPost($threads, ['platform_id' => 'v_pub_url~v2-1.768']);

    Http::fake();

    $this->artisan('posts:repair-tiktok-ids')->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('v_pub_url~v2-1.768');
    Http::assertNothingSent();
});

it('resolves video ids before each scheduled analytics collection', function () {
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
    $repair = $events->search(fn ($event) => str_contains($event->command ?? '', 'posts:repair-tiktok-ids'));
    $analytics = $events->search(fn ($event) => str_contains($event->command ?? '', 'analytics:fetch'));

    expect($repair)->not->toBeFalse()
        ->and($analytics)->not->toBeFalse()
        ->and($repair)->toBeLessThan($analytics)
        ->and($events[$repair]->expression)->toBe($events[$analytics]->expression);
});

it('recovers documented integer ids and queues one analytics job per account', function (bool $retired) {
    $posts = collect([1, 2])->map(function ($index) use ($retired) {
        $post = tiktokStoredPost($this->account, [
            'tiktok_publish_id' => "v_pub_url~v2-{$index}",
            'privacy_level' => 'PUBLIC_TO_EVERYONE',
        ], now()->subDays(10));
        if ($retired) {
            $post->update(['platform_unavailable_at' => now()]);
        }

        return $post;
    });

    Http::fake(tiktokStatus([
        'status' => 'PUBLISH_COMPLETE',
        'publicaly_available_post_id' => [7683062956778671381],
    ]));

    $this->artisan('posts:repair-tiktok-ids', [
        '--include-unavailable' => true,
        '--fetch-analytics' => true,
    ])->assertSuccessful();

    foreach ($posts as $post) {
        expect($post->refresh()->metadata['platform_id'])->toBe('7683062956778671381')
            ->and($post->platform_unavailable_at)->toBeNull()
            ->and($post->metadata['privacy_level'])->toBe('PUBLIC_TO_EVERYONE');
    }
    Bus::assertDispatchedTimes(FetchPostAnalytics::class, 1);
    Bus::assertDispatched(FetchPostAnalytics::class, fn ($job) => $job->account->id === $this->account->id);
})->with([false, true]);

it('keeps recovery dry runs free of writes and jobs', function () {
    $post = tiktokStoredPost($this->account, ['tiktok_publish_id' => 'v_pub_url~v2-1'], now()->subDays(10));
    $post->update(['platform_unavailable_at' => now()]);
    $original = $post->refresh()->getAttributes();
    $generation = \App\Services\Analytics\ReportCache::generation();

    Http::fake(tiktokStatus([
        'status' => 'PUBLISH_COMPLETE',
        'publicaly_available_post_id' => [7683062956778671381],
    ]));

    $this->artisan('posts:repair-tiktok-ids', [
        '--include-unavailable' => true,
        '--fetch-analytics' => true,
        '--dry-run' => true,
    ])->assertSuccessful();

    expect($post->refresh()->getAttributes())->toBe($original)
        ->and(\App\Services\Analytics\ReportCache::generation())->toBe($generation);
    Bus::assertNotDispatched(FetchPostAnalytics::class);
});

it('does not retire old posts when a status lookup fails temporarily', function (int $status, string $code) {
    $post = tiktokStoredPost($this->account, ['tiktok_publish_id' => 'v_pub_url~v2-1'], now()->subDays(10));
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'error' => ['code' => $code],
        ], $status),
    ]);

    $this->artisan('posts:repair-tiktok-ids')->assertSuccessful();
    expect($post->refresh()->platform_unavailable_at)->toBeNull();
    Bus::assertNotDispatched(FetchPostAnalytics::class);
})->with([[429, 'rate_limit_exceeded'], [500, 'internal_error'], [401, 'access_token_invalid'], [200, 'internal_error']]);

it('does not retire old posts after a connection failure', function () {
    $post = tiktokStoredPost($this->account, ['tiktok_publish_id' => 'v_pub_url~v2-1'], now()->subDays(10));
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Timed out'));
    $this->artisan('posts:repair-tiktok-ids')->assertSuccessful();
    expect($post->refresh()->platform_unavailable_at)->toBeNull();
});

it('only rechecks unavailable posts when explicitly requested', function () {
    $post = tiktokStoredPost($this->account, ['tiktok_publish_id' => 'v_pub_url~v2-1']);
    $post->update(['platform_unavailable_at' => now()]);
    Http::fake();
    $this->artisan('posts:repair-tiktok-ids')->assertSuccessful();
    Http::assertNothingSent();
});

it('collects metrics and a permalink after recovering an excluded post', function () {
    $post = tiktokStoredPost($this->account, ['tiktok_publish_id' => 'v_pub_url~v2-1'], now()->subDays(10));
    $post->update(['platform_unavailable_at' => now()]);
    $url = 'https://www.tiktok.com/@creator/video/7683062956778671381';
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
            'data' => ['status' => 'PUBLISH_COMPLETE', 'publicaly_available_post_id' => [7683062956778671381]],
            'error' => ['code' => 'ok'],
        ]),
        'open.tiktokapis.com/v2/video/query/*' => Http::response([
            'data' => ['videos' => [[
                'id' => '7683062956778671381', 'share_url' => $url,
                'view_count' => 100, 'like_count' => 3, 'comment_count' => 2, 'share_count' => 1,
            ]]],
            'error' => ['code' => 'ok'],
        ]),
    ]);
    $this->artisan('posts:repair-tiktok-ids', [
        '--include-unavailable' => true, '--fetch-analytics' => true,
    ])->assertSuccessful();

    $oauth = Mockery::mock(\App\Services\OAuth\OAuthManager::class);
    $oauth->shouldReceive('isEnabled')->with('tiktok')->andReturnTrue();
    $oauth->shouldReceive('ensureFreshToken')->once();
    Bus::dispatched(FetchPostAnalytics::class)->first()->handle(
        app(\App\Services\Analytics\AnalyticsManager::class), $oauth,
    );

    expect($post->refresh()->analytics)->toMatchArray(['views' => 100, 'likes' => 3, 'comments' => 2, 'shares' => 1])
        ->and($post->metadata['permalink'])->toBe($url)
        ->and($this->account->refresh()->analytics_fetched_at)->not->toBeNull();
    expect(\App\Models\MetricSnapshot::query()->where('subject_id', $post->id)->exists())->toBeTrue();
    Http::assertSent(fn ($request) => str_contains($request->url(), '/video/query/')
        && $request->data()['filters']['video_ids'] === ['7683062956778671381']);
});
