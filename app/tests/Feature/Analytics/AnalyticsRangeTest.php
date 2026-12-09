<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Services\Analytics\AnalyticsRange;
use App\Services\Analytics\ReportCache;
use App\Services\Analytics\Reporting\AccountReport;
use App\Services\Analytics\Reporting\PostList;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Cache\Events\RetrievingManyKeys;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * The reporting window and the shape it is served in.
 *
 * The window is parsed in the space timezone, which makes the returned Carbons
 * the right instants and the wrong wall clock: Laravel binds a
 * DateTimeInterface by formatting it in its own zone, so an Auckland range
 * filtered against UTC-stored timestamps used to slide by twelve hours in both
 * directions — losing the first morning's posts and gaining the morning after
 * the range ended, which is how the daily bars stopped summing to the KPI
 * totals printed directly above them.
 */
beforeEach(function () {
    $this->travelTo(Carbon\Carbon::parse('2026-07-20 06:00:00', 'UTC'));

    $this->space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Pacific/Auckland']))->create();
    $this->account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);
});

/**
 * @return array{0: Carbon\Carbon, 1: Carbon\Carbon}
 */
function aucklandWeek(): array
{
    return AnalyticsRange::parse('2026-07-06', '2026-07-12', 'Pacific/Auckland');
}

/**
 * Published at an Auckland wall-clock time, stored the way the publisher
 * stores it — as the UTC instant. Handing the model a zoned Carbon would write
 * the local wall clock into the column and quietly hide the bug under test.
 */
function publishAt(string $local, array $analytics, ?Account $account = null): Post
{
    $account ??= test()->account;

    return Post::factory()
        ->for($account->space->user)
        ->for($account)
        ->published()
        ->create([
            'published_at' => Carbon\Carbon::parse($local, 'Pacific/Auckland')->utc(),
            'analytics' => $analytics,
            'metadata' => [],
        ]);
}

function aucklandReport(?Account $account = null): array
{
    [$from, $to] = aucklandWeek();

    return app(AccountReport::class)->for($account ?? test()->account, $from, $to, 'Pacific/Auckland');
}

/**
 * The post list reads the same window as the report and filters on the same
 * scope, so it has to slide with it or a row would appear in one and not the
 * other for the same range.
 */
function aucklandPosts(?Account $account = null): array
{
    [$from, $to] = aucklandWeek();

    return app(PostList::class)->for($account ?? test()->account, $from, $to, 'Pacific/Auckland');
}

it('keeps the first local morning of the range inside every figure', function () {
    $inside = publishAt('2026-07-06 00:30:00', ['views' => 100, 'likes' => 4]);

    $report = aucklandReport();

    $firstDay = collect($report['series']['points'])->firstWhere('date', '2026-07-06');

    expect($report['coverage']['posts_in_range'])->toBe(1)
        ->and(collect($report['totals'])->firstWhere('key', 'views')['value'])->toBe(100)
        ->and($firstDay['posts'])->toBe(1)
        ->and($firstDay['values']['views'])->toBe(100)
        ->and(collect(aucklandPosts()['data'])->pluck('post_id')->all())->toBe([$inside->id]);
});

it('leaves the morning after the local end of the range out of every figure', function () {
    publishAt('2026-07-13 00:30:00', ['views' => 999, 'likes' => 9]);

    $report = aucklandReport();

    expect($report['coverage']['posts_in_range'])->toBe(0)
        ->and(collect($report['totals'])->firstWhere('key', 'views')['value'])->toBe(0)
        ->and(aucklandPosts()['data'])->toBe([])
        ->and(aucklandPosts()['meta']['total'])->toBe(0)
        ->and(collect($report['series']['points'])->pluck('date')->last())->toBe('2026-07-12');
});

it('sums the daily bars to the total printed above them', function () {
    publishAt('2026-07-06 00:30:00', ['views' => 100]);
    publishAt('2026-07-09 20:00:00', ['views' => 30]);
    publishAt('2026-07-12 23:30:00', ['views' => 7]);
    publishAt('2026-07-13 00:30:00', ['views' => 999]);

    $report = aucklandReport();

    $charted = collect($report['series']['points'])
        ->sum(fn (array $point): int => $point['values']['views'] ?? 0);

    expect($charted)->toBe(137)
        ->and(collect($report['totals'])->firstWhere('key', 'views')['value'])->toBe(137);
});

/**
 * The documented `date` parameter takes an ISO instant and the web query
 * string takes whatever the browser puts in it, so a range can arrive carrying
 * its own offset. Carbon keeps that offset and ignores the timezone it is
 * handed, so the window used to take its midnights in UTC while the payload
 * went on labelling itself Pacific/Auckland: eight bars under a `days=7`
 * header, the morning after the range counted and the first morning dropped.
 */
it('anchors an offset-carrying date in the timezone the payload claims', function () {
    publishAt('2026-07-06 00:30:00', ['views' => 100]);
    publishAt('2026-07-13 06:00:00', ['views' => 999]);

    [$from, $to] = AnalyticsRange::parse(
        '2026-07-06T00:00:00Z',
        '2026-07-12T00:00:00Z',
        'Pacific/Auckland',
    );

    $report = app(AccountReport::class)->for($this->account, $from, $to, 'Pacific/Auckland');

    $dates = collect($report['series']['points'])->pluck('date');

    expect($report['range']['days'])->toBe(7)
        ->and($dates->all())->toHaveCount(7)
        ->and($dates->first())->toBe('2026-07-06')
        ->and($dates->last())->toBe('2026-07-12')
        ->and($report['coverage']['posts_in_range'])->toBe(1)
        ->and(collect($report['totals'])->firstWhere('key', 'views')['value'])->toBe(100);
});

/**
 * Only the web picker used to refuse a future day. REST and MCP took whatever
 * they were handed, so an agent asking for "this month" mid-month got a window
 * running to the 31st: 31 days counted in a range that had 20, trailing null
 * points plotting a month into the future, and a comparison cohort slid back by
 * that inflated span. The ceiling is the space's own today — 06:00 UTC is
 * already the 20th in Auckland, so a UTC ceiling would cut the day the user is
 * living in.
 */
it('clamps a future end of range to the end of the space own today', function () {
    [$from, $to] = AnalyticsRange::parse('2026-07-14', '2026-08-31', 'Pacific/Auckland');

    expect($from->toDateTimeString())->toBe('2026-07-14 00:00:00')
        ->and($to->toDateTimeString())->toBe('2026-07-20 23:59:59')
        ->and($to->timezoneName)->toBe('Pacific/Auckland');
});

/**
 * The clamp must not shorten today into a range that stops at its midnight —
 * today is partially elapsed, not absent, so a post published an hour ago still
 * belongs to the window.
 */
it('keeps today inside the window the clamp produces', function () {
    publishAt('2026-07-20 17:00:00', ['views' => 42]);

    [$from, $to] = AnalyticsRange::parse('2026-07-20', '2026-12-31', 'Pacific/Auckland');

    $report = app(AccountReport::class)->for($this->account, $from, $to, 'Pacific/Auckland');

    expect($report['range']['days'])->toBe(1)
        ->and($report['range']['to'])->toBe('2026-07-20')
        ->and($report['coverage']['posts_in_range'])->toBe(1)
        ->and(collect($report['totals'])->firstWhere('key', 'views')['value'])->toBe(42);
});

/**
 * A wholly-future range survives the clamp as an inversion and falls back to
 * the documented default week, which the payload then names. Answering with an
 * empty window labelled as a real one is the failure being fixed, and clamping
 * both ends would invent a one-day window nobody asked for.
 */
it('falls back to the default week when the whole range is in the future', function () {
    [$from, $to] = AnalyticsRange::parse('2026-08-01', '2026-08-31', 'Pacific/Auckland');

    expect($from->toDateString())->toBe('2026-07-14')
        ->and($to->toDateString())->toBe('2026-07-20')
        ->and($to->toTimeString())->toBe('23:59:59');
});

it('leaves a range that is entirely in the past alone', function () {
    [$from, $to] = AnalyticsRange::parse('2026-05-01', '2026-05-31', 'Pacific/Auckland');

    expect($from->toDateTimeString())->toBe('2026-05-01 00:00:00')
        ->and($to->toDateTimeString())->toBe('2026-05-31 23:59:59');
});

/**
 * The span allowance is measured back from `to`, so the clamp has to run first:
 * clamping afterwards would spend the 365 days on days that have not happened
 * yet and answer a two-year request with a few months.
 */
it('spends the whole span allowance on days that exist', function () {
    [$from, $to] = AnalyticsRange::parse('2025-01-01', '2026-12-31', 'Pacific/Auckland');

    expect($to->toDateString())->toBe('2026-07-20')
        ->and($from->toDateString())->toBe('2025-07-20')
        ->and((int) $from->diffInDays($to))->toBe(365);
});

/**
 * A request for today can arrive carrying a time of day — the ISO instant the
 * documented `date` parameter accepts reads as noon in Auckland — and the clamp
 * lands `to` on this morning's midnight. Compared as instants that reads as an
 * inverted range, which would answer a plain request for today with last week.
 */
it('reads a same-day request that carries a time as that day', function () {
    [$from, $to] = AnalyticsRange::parse(
        '2026-07-20T00:00:00Z',
        '2026-07-20T00:00:00Z',
        'Pacific/Auckland',
    );

    expect($from->toDateTimeString())->toBe('2026-07-20 00:00:00')
        ->and($to->toDateTimeString())->toBe('2026-07-20 23:59:59');
});

/**
 * The report cache renders its key from the local date strings, so the two
 * ways of writing one range share a key. They therefore have to select the
 * same posts — otherwise whichever form asked first decided what the other
 * one was served.
 */
it('selects one window for the two ways the same range can be written', function () {
    [$plainFrom, $plainTo] = aucklandWeek();

    [$isoFrom, $isoTo] = AnalyticsRange::parse(
        '2026-07-06T00:00:00Z',
        '2026-07-12T00:00:00Z',
        'Pacific/Auckland',
    );

    expect($isoFrom->eq($plainFrom))->toBeTrue()
        ->and($isoTo->eq($plainTo))->toBeTrue()
        ->and($isoFrom->timezoneName)->toBe('Pacific/Auckland');
});

/**
 * Chile moves its clocks at midnight, so 2026-09-06 has no 00:00 in
 * America/Santiago: asking for the start of that day lands on 01:00, and a
 * cursor stepping by whole days carried the extra hour forward until the last
 * day of the range fell outside it. The series lost a day, so the bars stopped
 * summing to the total above them and stopped matching the coverage count
 * beside them. Havana, Cairo and Beirut jump at midnight too — six windows a
 * year each, and every one of them is a selectable space timezone.
 *
 * The clock moves past that September for this case only: the window now stops
 * at the space's today, so asking for a range Chile has not reached yet would
 * answer with the default week and never reach the cursor under test.
 */
it('plots every day of a range whose local midnight does not exist', function () {
    $this->travelTo(Carbon\Carbon::parse('2026-09-30 12:00:00', 'UTC'));

    $santiago = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'America/Santiago']))->create();
    $account = Account::factory()->threads()->for($santiago)->create([
        'analytics_fetched_at' => now(),
    ]);

    foreach (['2026-09-04 10:00:00' => 5, '2026-09-08 10:00:00' => 11] as $local => $views) {
        Post::factory()
            ->for($santiago->user)
            ->for($account)
            ->published()
            ->create([
                'published_at' => Carbon\Carbon::parse($local, 'America/Santiago')->utc(),
                'analytics' => ['views' => $views],
                'metadata' => [],
            ]);
    }

    [$from, $to] = AnalyticsRange::parse('2026-09-04', '2026-09-08', 'America/Santiago');

    $report = app(AccountReport::class)->for($account, $from, $to, 'America/Santiago');

    $charted = collect($report['series']['points'])
        ->sum(fn (array $point): int => $point['values']['views'] ?? 0);

    expect(collect($report['series']['points'])->pluck('date')->all())
        ->toBe(['2026-09-04', '2026-09-05', '2026-09-06', '2026-09-07', '2026-09-08'])
        ->and($charted)->toBe(16)
        ->and(collect($report['totals'])->firstWhere('key', 'views')['value'])->toBe(16)
        ->and($report['coverage']['days_in_range'])->toBe(5);
});

it('exports the same posts the page counted', function () {
    publishAt('2026-07-06 00:30:00', ['views' => 100]);
    publishAt('2026-07-13 00:30:00', ['views' => 999]);

    [$from, $to] = aucklandWeek();

    $exported = Post::query()
        ->where('account_id', $this->account->id)
        ->analyticsEligible()
        ->publishedBetween($from, $to)
        ->pluck('analytics');

    expect($exported)->toHaveCount(1)
        ->and($exported->first()['views'])->toBe(100);
});

it('reads the audience history by the user own day, not by an instant', function () {
    $pinterest = Account::factory()->pinterest()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);

    foreach (['2026-07-06' => 100, '2026-07-12' => 160] as $date => $followers) {
        App\Models\MetricSnapshot::factory()->create([
            'subject_type' => (new Account)->getMorphClass(),
            'subject_id' => $pinterest->id,
            'date' => $date,
            'metrics' => ['followers' => $followers],
        ]);
    }

    $audience = aucklandReport($pinterest)['audience'];

    expect(collect($audience['points'])->pluck('date')->all())->toBe(['2026-07-06', '2026-07-12'])
        ->and($audience['change']['followers'])->toBe(60);
});

it('caches a report per timezone so a zone change is not served the old buckets', function () {
    publishAt('2026-07-06 00:30:00', ['views' => 100]);

    [$from, $to] = aucklandWeek();
    $report = app(AccountReport::class);

    $auckland = $report->cached($this->account, $from, $to, 'Pacific/Auckland');
    $utc = $report->cached($this->account, $from, $to, 'UTC');

    expect($auckland['range']['timezone'])->toBe('Pacific/Auckland')
        ->and($utc['range']['timezone'])->toBe('UTC')
        ->and($auckland['series']['timezone'])->toBe('Pacific/Auckland')
        ->and($utc['series']['timezone'])->toBe('UTC');
});

it('answers the index without building a report it throws away', function () {
    publishAt('2026-07-06 00:30:00', ['views' => 100, 'likes' => 4]);

    [$from, $to] = aucklandWeek();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $summary = app(AccountReport::class)->summaries([$this->account], $from, $to, 'Pacific/Auckland')[0];

    $summaryQueries = count(DB::getQueryLog());

    expect(array_keys($summary))->toBe([
        'account', 'collection', 'headline_metric', 'totals', 'interactions', 'rates', 'coverage',
    ])
        ->and(collect($summary['totals'])->firstWhere('key', 'views')['value'])->toBe(100)
        ->and($summary['coverage']['posts_in_range'])->toBe(1);

    Cache::flush();
    DB::flushQueryLog();

    app(AccountReport::class)->for($this->account, $from, $to, 'Pacific/Auckland');

    expect($summaryQueries)->toBeLessThan(count(DB::getQueryLog()));

    DB::disableQueryLog();
});

it('serves the index from a report that is already cached', function () {
    publishAt('2026-07-06 00:30:00', ['views' => 100]);

    [$from, $to] = aucklandWeek();
    $report = app(AccountReport::class);

    $full = $report->cached($this->account, $from, $to, 'Pacific/Auckland');
    $summary = $report->summaries([$this->account], $from, $to, 'Pacific/Auckland')[0];

    expect($summary['totals'])->toBe($full['totals'])
        ->and($summary['coverage'])->toBe($full['coverage']);
});

it('reads every account\'s cached index rows in one cache round trip', function () {
    $other = Account::factory()->for($this->space)->create(['social' => 'instagram']);

    [$from, $to] = aucklandWeek();
    $report = app(AccountReport::class);

    $cold = $report->summaries([$this->account, $other], $from, $to, 'Pacific/Auckland');

    $reads = [];
    Event::listen(RetrievingKey::class, function (RetrievingKey $event) use (&$reads) {
        $reads[] = $event->key;
    });
    Event::listen(RetrievingManyKeys::class, function (RetrievingManyKeys $event) use (&$reads) {
        $reads[] = $event->keys;
    });

    $warm = $report->summaries([$this->account, $other], $from, $to, 'Pacific/Auckland');

    expect($warm)->toBe($cold)
        ->and(array_column(array_column($warm, 'account'), 'id'))->toBe([$this->account->id, $other->id])
        ->and($reads)->toHaveCount(2)
        ->and($reads[0])->toBe(ReportCache::KEY)
        ->and($reads[1])->toHaveCount(4);
});

it('summarises an account whose social has no analytics driver', function () {
    $account = Account::factory()->for($this->space)->create(['social' => 'myspace']);

    [$from, $to] = aucklandWeek();

    $summary = app(AccountReport::class)->summaries([$account], $from, $to, 'Pacific/Auckland')[0];

    expect($summary['collection']['state'])->toBe('unsupported')
        ->and($summary['totals'])->toBe([])
        ->and($summary['interactions'])->toBeNull()
        ->and($summary['coverage'])->toBeNull();
});

/**
 * Cached reports outlive a deploy — the generation token only rotates on a fetch
 * or a health write, and the cache store is the database — so a release that
 * changes the payload shape would go on serving the old shape for up to
 * TTL_HOURS: long enough for a client typed against the new one to read a field
 * that is simply absent, and for claims the release corrected to keep being
 * published. Every analytics key therefore carries the contract, and bumping it
 * is what retires the entries written under the old one.
 */
it('does not serve a report cached under a superseded contract', function () {
    publishAt('2026-07-06 00:30:00', ['views' => 100, 'likes' => 4]);

    [$from, $to] = aucklandWeek();

    /**
     * Written under the key the contract-less build produced, which is exactly
     * what survives in the cache store across the deploy that introduces a new
     * shape. Drop the contract from reportKey() and this entry becomes a hit.
     */
    $staleKey = sprintf(
        'analytics:report:%s:%d:%s_%s:%s',
        ReportCache::generation(),
        $this->account->id,
        $from->toDateString(),
        $to->toDateString(),
        'Pacific/Auckland',
    );

    Cache::forever($staleKey, ['contract' => 'analytics.v0', 'totals' => []]);

    $report = app(AccountReport::class)->cached($this->account, $from, $to, 'Pacific/Auckland');

    expect($report['contract'])->toBe(AccountReport::CONTRACT)
        ->and(collect($report['totals'])->firstWhere('key', 'views')['value'])->toBe(100);
});
