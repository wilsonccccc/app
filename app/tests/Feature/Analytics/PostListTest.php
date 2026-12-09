<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Services\Analytics\ReportCache;
use App\Services\Analytics\Reporting\PostList;
use Illuminate\Support\Facades\DB;

/**
 * The post list at the service level: how a row explains its own interaction
 * score, and how the range is ordered and paged.
 *
 * The HTTP surface is covered in tests/Feature/Api/AnalyticsPostsTest.php. What
 * is pinned here is what only this class can answer — that a row's `source`
 * describes the blob beside it rather than the platform's declaration, that the
 * publish-order fast path in SQL preserves ties across pages, and that a
 * derived ordering is cached and dies with the generation token.
 */
beforeEach(function () {
    $this->space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Europe/Rome']))->create();
});

function postList(Account $account, string $sort = PostList::DEFAULT_SORT, string $direction = 'desc', int $perPage = PostList::DEFAULT_PER_PAGE, int $page = 1): array
{
    return app(PostList::class)->for(
        $account,
        now()->subDays(30)->startOfDay(),
        now()->endOfDay(),
        $account->space->timezone ?? 'UTC',
        $sort,
        $direction,
        $perPage,
        $page,
    );
}

function listedRow(Account $account, array $analytics, ?string $publishedAt = null): Post
{
    return Post::factory()
        ->for($account->space->user)
        ->for($account)
        ->published()
        ->create([
            'published_at' => $publishedAt ?? now()->subDay(),
            'analytics' => $analytics,
        ]);
}

/**
 * Instagram is the platform the fallback exists for: it publishes its own
 * total_interactions for most media and omits it for others, so one account's
 * rows genuinely carry both provenances. Reporting the declaration would tell a
 * consumer the platform handed over a single figure for a row whose components
 * map names the four parts Zilfu added up.
 */
it('says how each row was really scored, not how the platform says it scores', function () {
    $account = Account::factory()->instagram()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);

    $reported = listedRow($account, [
        'total_interactions' => 40,
        'likes' => 30,
        'comments' => 5,
        'saved' => 3,
        'shares' => 2,
        'reach' => 500,
    ], now()->subDay()->toDateTimeString());

    $omitted = listedRow($account, [
        'likes' => 12,
        'comments' => 3,
        'saved' => 1,
        'shares' => 0,
        'reach' => 400,
    ], now()->subDays(2)->toDateTimeString());

    $rows = collect(postList($account)['data'])->keyBy('post_id');

    expect($rows->get($reported->id)['interactions']['source'])->toBe('native')
        ->and($rows->get($reported->id)['interactions']['total'])->toBe(40)
        ->and(array_keys($rows->get($reported->id)['interactions']['components']))
        ->toBe(['total_interactions'])
        ->and($rows->get($omitted->id)['interactions']['source'])->toBe('summed')
        ->and($rows->get($omitted->id)['interactions']['total'])->toBe(16)
        ->and($rows->get($omitted->id)['interactions']['components'])
        ->toBe(['likes' => 12, 'comments' => 3, 'saved' => 1, 'shares' => 0]);
});

it('pages publish time with stable id ordering across tied timestamps', function (string $direction) {
    $account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);

    $older = listedRow($account, ['likes' => 1], now()->subDays(5)->toDateTimeString());
    $tied = collect(range(1, 23))->map(fn (): Post => listedRow(
        $account, ['likes' => 2], now()->subDays(3)->startOfDay()->toDateTimeString(),
    ));
    $newer = listedRow($account, ['likes' => 3], now()->subDay()->toDateTimeString());
    $tiedIds = $tied->reverse()->pluck('id')->all();
    $expected = $direction === 'desc'
        ? [$newer->id, ...$tiedIds, $older->id]
        : [$older->id, ...$tiedIds, $newer->id];

    $pages = collect(range(1, 4))->map(
        fn (int $page): array => postList($account, 'published_at', $direction, 10, $page),
    );

    expect($pages->flatMap(fn (array $page): array => array_column($page['data'], 'post_id'))->all())
        ->toBe($expected)
        ->and($pages->map(fn (array $page): int => count($page['data']))->all())->toBe([10, 10, 5, 0]);

    foreach ($pages as $index => $page) {
        expect($page['meta'])->toBe(['current_page' => $index + 1, 'last_page' => 3, 'per_page' => 10, 'total' => 25]);
    }
})->with(['asc', 'desc']);

/**
 * Paging the fast path must not read the range: the whole point of ordering
 * publish time in SQL is that a year-long range costs a COUNT and a LIMIT rather
 * than every eligible post with its JSON blob. The candidate select for the
 * derived orderings is the only query that asks for `analytics`, so its absence
 * is what proves the page did not scan.
 */
it('pages publish order without loading the range', function () {
    $account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);

    collect(range(1, 25))->each(fn (int $likes) => listedRow(
        $account,
        ['likes' => $likes],
        now()->subDays(10)->addMinutes($likes)->toDateTimeString(),
    ));

    DB::enableQueryLog();

    $page = postList($account, PostList::SORT_PUBLISHED_AT, 'desc', PostList::MIN_PER_PAGE, 2);

    $queries = collect(DB::getQueryLog())->pluck('query');

    DB::disableQueryLog();

    expect($page['meta']['total'])->toBe(25)
        ->and($page['data'])->toHaveCount(10)
        ->and($queries->filter(fn (string $query): bool => str_contains($query, 'select "id", "published_at", "analytics"')))
        ->toBeEmpty()
        ->and($queries->filter(fn (string $query): bool => str_contains($query, 'select count(*)')))
        ->toHaveCount(1);
});

/**
 * A metric ordering is derived from every blob in the range, so it is cached —
 * and because the cache key carries the ReportCache generation token, a sync
 * that changes the numbers changes the ordering too. Rewriting a blob behind the
 * cache's back is how the test tells the difference between "cached" and "read
 * fresh every time".
 */
it('caches a derived ordering and rebuilds it once the generation is busted', function () {
    $account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);

    $quiet = listedRow($account, ['views' => 10], now()->subDay()->toDateTimeString());
    $loud = listedRow($account, ['views' => 900], now()->subDays(2)->toDateTimeString());

    expect(collect(postList($account, 'views')['data'])->pluck('post_id')->all())
        ->toBe([$loud->id, $quiet->id]);

    Post::query()->whereKey($quiet->id)->update(['analytics' => json_encode(['views' => 5000])]);

    expect(collect(postList($account, 'views')['data'])->pluck('post_id')->all())
        ->toBe([$loud->id, $quiet->id]);

    ReportCache::bust();

    expect(collect(postList($account, 'views')['data'])->pluck('post_id')->all())
        ->toBe([$quiet->id, $loud->id]);
});

/**
 * Deleting a post busts nothing — only a fetch or a health write rotates the
 * generation the ordering is keyed by — so the cached ordering outlives the row
 * it names. Slicing it blind returned a short page with a visible gap under a
 * footer that still counted the deleted post, while the publish-order view of the
 * same data answered correctly because it re-queries: two sort orders
 * contradicting each other on one screen.
 */
it('drops a deleted post from a cached ordering without waiting for a sync', function () {
    $account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);

    $posts = collect(range(1, 3))
        ->map(fn (int $views): Post => listedRow(
            $account,
            ['views' => $views * 10],
            now()->subDays(6)->addMinutes($views)->toDateTimeString(),
        ));

    $loudest = $posts->last();

    expect(postList($account, 'views')['meta']['total'])->toBe(3);

    $loudest->delete();

    $page = postList($account, 'views');

    expect(collect($page['data'])->pluck('post_id')->all())
        ->not->toContain($loudest->id)
        ->and($page['data'])->toHaveCount(2)
        ->and($page['meta']['total'])->toBe(2)
        ->and($page['meta']['total'])->toBe(postList($account, 'published_at')['meta']['total']);
});

/**
 * The cached ordering is the whole range, sliced per request, so page number and
 * page size stay out of the key — which only holds if two pages of one ordering
 * never serve the same post or lose one between them.
 */
it('slices one cached ordering into truthful pages', function (string $direction) {
    $account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);

    $posts = collect(range(1, 25))
        ->map(fn (int $views): Post => listedRow(
            $account,
            ['views' => $views * 10],
            now()->subDays(6)->addMinutes($views)->toDateTimeString(),
        ));

    $expected = ($direction === 'desc' ? $posts->reverse() : $posts)->pluck('id')->values()->all();

    $pages = collect(range(1, 4))
        ->map(fn (int $page): array => postList($account, 'views', $direction, 10, $page));

    expect($pages->flatMap(fn (array $page): array => collect($page['data'])->pluck('post_id')->all())->all())
        ->toBe($expected)
        ->and($pages->map(fn (array $page): int => count($page['data']))->all())->toBe([10, 10, 5, 0]);

    foreach ($pages as $index => $page) {
        expect($page['meta'])->toBe(['current_page' => $index + 1, 'last_page' => 3, 'per_page' => 10, 'total' => 25]);
    }
})->with(['asc', 'desc']);

/**
 * The interaction ordering reads the same per-blob score the rows publish, so a
 * post Instagram reported a total for and a post it did not have to rank against
 * each other on comparable figures rather than one of them scoring zero.
 */
it('ranks a summed post against a natively reported one', function () {
    $account = Account::factory()->instagram()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);

    $native = listedRow($account, ['total_interactions' => 20, 'likes' => 20], now()->subDay()->toDateTimeString());
    $summed = listedRow($account, ['likes' => 40, 'comments' => 10], now()->subDays(2)->toDateTimeString());

    $list = postList($account, PostList::SORT_INTERACTIONS);

    expect(collect($list['data'])->pluck('post_id')->all())->toBe([$summed->id, $native->id])
        ->and(collect($list['data'])->pluck('interactions.source')->all())->toBe(['summed', 'native']);
});
