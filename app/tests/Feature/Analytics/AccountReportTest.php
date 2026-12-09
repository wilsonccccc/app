<?php

use App\Enums\Analytics\CollectionState;
use App\Enums\Analytics\MetricAccumulation;
use App\Enums\Analytics\MetricRole;
use App\Enums\Analytics\MetricStatus;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Enums\Analytics\MetricUnit;
use App\Models\Account;
use App\Models\MetricSnapshot;
use App\Models\Post;
use App\Models\Space;
use App\Services\Analytics\Metrics\InteractionsDefinition;
use App\Services\Analytics\Metrics\MetricDefinition;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\Analytics\Metrics\MetricSet;
use App\Services\Analytics\Reporting\AccountReport;
use App\Services\Analytics\Reporting\SeriesBuilder;
use Illuminate\Support\Facades\Cache;

/**
 * The report is the single source every analytics surface reads, so the rules
 * pinned here are the ones that were previously either absent or contradicted
 * between the page, the CSV export and the weekly digest.
 */
beforeEach(function () {
    $this->space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Europe/Rome']))->create();
    $this->account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);
});

function accountReport(?Account $account = null, ?Carbon\Carbon $from = null, ?Carbon\Carbon $to = null): array
{
    $account ??= test()->account;

    return app(AccountReport::class)->for(
        $account,
        $from ?? now()->subDays(6)->startOfDay(),
        $to ?? now()->endOfDay(),
        $account->space->timezone ?? 'UTC',
    );
}

function publish(array $analytics, ?Carbon\Carbon $at = null, ?Account $account = null, array $metadata = []): Post
{
    $account ??= test()->account;

    return Post::factory()
        ->for($account->space->user)
        ->for($account)
        ->published()
        ->create([
            'published_at' => $at ?? now()->subDay(),
            'analytics' => $analytics,
            'metadata' => $metadata,
        ]);
}

it('reports each platform in its own vocabulary', function () {
    publish(['views' => 100, 'likes' => 5, 'replies' => 2, 'reposts' => 1, 'quotes' => 1, 'shares' => 1]);

    $keys = collect(accountReport()['metrics'])->pluck('key');

    expect($keys)->toContain('replies')
        ->and($keys)->not->toContain('comments')
        ->and(collect(accountReport()['metrics'])->firstWhere('key', 'replies')['label'])->toBe('Replies');
});

it('labels the series as a publish-date cohort rather than a trend', function () {
    publish(['views' => 100, 'likes' => 5]);

    $report = accountReport();

    expect($report['basis']['series'])->toBe(SeriesBuilder::BASIS)
        ->and($report['basis']['values'])->toBe(SeriesBuilder::VALUES_LIFETIME)
        ->and($report['series']['basis'])->toBe(SeriesBuilder::BASIS)
        ->and($report['series']['values'])->toBe(SeriesBuilder::VALUES_LIFETIME)
        ->and($report['basis']['note'])->toContain('published that day')
        ->and($report['basis']['note'])->toContain('keeps growing');
});

/**
 * Pinterest's post metrics are rolling 90-day counters, so a day's bar shrinks
 * as its pins age out of the window — the opposite of the lifetime wording the
 * payload used to assert for every platform and the page prints verbatim under
 * its Performance heading.
 */
it('declares a rolling window rather than growth on a windowed platform', function () {
    $pinterest = Account::factory()->pinterest()->for($this->space)->create(['analytics_fetched_at' => now()]);

    publish(['impressions' => 100, 'saves' => 4, 'pin_clicks' => 2, 'outbound_clicks' => 1], account: $pinterest);

    $report = accountReport($pinterest);

    expect($report['basis']['series'])->toBe(SeriesBuilder::BASIS)
        ->and($report['basis']['values'])->toBe(SeriesBuilder::VALUES_ROLLING)
        ->and($report['series']['values'])->toBe(SeriesBuilder::VALUES_ROLLING)
        ->and($report['basis']['note'])->toContain('90-day window')
        ->and($report['basis']['note'])->toContain('age out')
        ->and($report['basis']['note'])->not->toContain('keeps growing')
        ->and($report['series']['note'])->toBe($report['basis']['note']);
});

/**
 * A rolling counter cannot be differenced across two adjacent ranges: last
 * week's pins are still inside their own 90-day window and still shedding
 * impressions, so "down 12%" would be measuring the window sliding rather than
 * the audience shrinking. Both the comparison and the movement are withheld —
 * for the headline totals and for the interaction score, whose only component on
 * Pinterest is a windowed metric too.
 */
it('refuses a period comparison a rolling counter cannot support', function () {
    $pinterest = Account::factory()->pinterest()->for($this->space)->create(['analytics_fetched_at' => now()]);

    publish(['impressions' => 100, 'saves' => 4, 'pin_clicks' => 2, 'outbound_clicks' => 1], account: $pinterest);
    publish(['impressions' => 400, 'saves' => 20, 'pin_clicks' => 8, 'outbound_clicks' => 4], now()->subDays(8), $pinterest);

    $report = accountReport($pinterest);
    $impressions = collect($report['totals'])->firstWhere('key', 'impressions');

    expect($impressions['value'])->toBe(100)
        ->and($impressions['previous'])->toBeNull()
        ->and($impressions['change_pct'])->toBeNull()
        ->and($report['interactions']['value'])->toBe(4)
        ->and($report['interactions']['previous'])->toBeNull()
        ->and($report['interactions']['change_pct'])->toBeNull();
});

/**
 * The same range on a platform whose counters are lifetime totals keeps its
 * comparison: the rule is the metric's accumulation, not a blanket retreat from
 * ever quoting movement.
 */
it('keeps the period comparison for a lifetime counter', function () {
    publish(['views' => 100, 'likes' => 10, 'replies' => 0, 'reposts' => 0, 'quotes' => 0, 'shares' => 0]);
    publish(['views' => 50, 'likes' => 5, 'replies' => 0, 'reposts' => 0, 'quotes' => 0, 'shares' => 0], now()->subDays(8));

    $report = accountReport();
    $views = collect($report['totals'])->firstWhere('key', 'views');

    expect($views['value'])->toBe(100)
        ->and($views['previous'])->toBe(50)
        ->and($views['change_pct'])->toBe(100.0)
        ->and($report['interactions']['previous'])->toBe(5);
});

/**
 * The window quoted in the note is the one the chartable metrics agree on. An
 * account mixing accumulations — or mixing window lengths — gets a claim that
 * says so instead of one of its metrics' behaviour standing in for all of them.
 */
it('will not pick a side when the chartable metrics disagree', function () {
    $mixed = new MetricSet(
        social: 'mixture',
        metrics: [
            MetricDefinition::post(
                key: 'views',
                label: 'Views',
                definition: 'A lifetime counter.',
                unit: MetricUnit::Events,
                role: MetricRole::Audience,
                headline: true,
            ),
            MetricDefinition::post(
                key: 'impressions',
                label: 'Impressions',
                definition: 'A rolling counter.',
                unit: MetricUnit::Events,
                role: MetricRole::Audience,
                accumulation: MetricAccumulation::Windowed,
                windowDays: 90,
            ),
        ],
        interactions: InteractionsDefinition::components(['views'], 'Interactions', 'A test total.'),
    );

    $windowed = new MetricSet(
        social: 'windows',
        metrics: [
            MetricDefinition::post(
                key: 'impressions',
                label: 'Impressions',
                definition: 'A 90-day counter.',
                unit: MetricUnit::Events,
                role: MetricRole::Audience,
                accumulation: MetricAccumulation::Windowed,
                windowDays: 90,
            ),
            MetricDefinition::post(
                key: 'saves',
                label: 'Saves',
                definition: 'A 30-day counter.',
                unit: MetricUnit::Actions,
                role: MetricRole::Amplification,
                accumulation: MetricAccumulation::Windowed,
                windowDays: 30,
            ),
        ],
        interactions: InteractionsDefinition::components(['saves'], 'Interactions', 'A test total.'),
    );

    $series = app(SeriesBuilder::class);

    expect($series->accumulation($mixed)['values'])->toBe(SeriesBuilder::VALUES_MIXED)
        ->and($series->accumulation($mixed)['note'])->toContain('not report every metric the same way')
        ->and($series->accumulation($mixed)['note'])->not->toContain('keeps growing')
        ->and($series->accumulation($windowed)['values'])->toBe(SeriesBuilder::VALUES_ROLLING)
        ->and($series->accumulation($windowed)['note'])->toContain('rolling reporting window')
        ->and($series->accumulation($windowed)['note'])->not->toContain('90-day');
});

it('flags a comparison against a cohort that has not finished maturing', function () {
    publish(['views' => 100]);

    expect(accountReport()['basis']['comparison_immature'])->toBeTrue();

    $old = accountReport(from: now()->subDays(60)->startOfDay(), to: now()->subDays(30)->endOfDay());

    expect($old['basis']['comparison_immature'])->toBeFalse();
});

it('distinguishes a day with no posts from a day that earned nothing', function () {
    publish(['views' => 0, 'likes' => 0], now()->subDay());

    $points = collect(accountReport()['series']['points']);

    $quiet = $points->firstWhere('date', now()->subDays(4)->setTimezone('Europe/Rome')->toDateString());
    $published = $points->firstWhere('date', now()->subDay()->setTimezone('Europe/Rome')->toDateString());

    expect($quiet['values'])->toBeNull()
        ->and($quiet['posts'])->toBe(0)
        ->and($published['values'])->toBe(['views' => 0, 'likes' => 0, 'replies' => 0, 'reposts' => 0, 'quotes' => 0, 'shares' => 0])
        ->and($published['posts'])->toBe(1);
});

it('charts an uncollectable metric as a gap rather than a flat zero', function () {
    publish(['views' => 100], now()->subDay());

    app(MetricHealthRecorder::class)->unavailable($this->account, ['likes'], MetricUnavailableReason::PermissionMissing);

    $report = accountReport($this->account->fresh());

    $day = collect($report['series']['points'])
        ->firstWhere('date', now()->subDay()->setTimezone('Europe/Rome')->toDateString());

    expect($day['values']['likes'])->toBeNull()
        ->and($day['values']['views'])->toBe(100)
        ->and($day['values']['replies'])->toBe(0)
        ->and(collect($report['totals'])->firstWhere('key', 'likes')['value'])->toBeNull();
});

it('keeps charting a paused social from its frozen history', function () {
    config()->set('analytics.disabled_socials', ['x']);

    $x = Account::factory()->x()->for($this->space)->create(['analytics_fetched_at' => now()]);
    publish(['impressions' => 100, 'likes' => 4], account: $x);

    $day = collect(accountReport($x)['series']['points'])
        ->firstWhere('date', now()->subDay()->setTimezone('Europe/Rome')->toDateString());

    expect($day['posts'])->toBe(1)
        ->and($day['values']['impressions'])->toBe(100)
        ->and($day['values']['likes'])->toBe(4);
});

it('buckets days in the space timezone', function () {
    $this->space->organization->update(['timezone' => 'Pacific/Auckland']);

    $at = now()->subDays(2)->setTimezone('UTC')->setTime(13, 0);
    publish(['views' => 10], $at);

    $expected = $at->copy()->setTimezone('Pacific/Auckland')->toDateString();

    $point = collect(accountReport()['series']['points'])->firstWhere('date', $expected);

    expect($point['posts'])->toBe(1)
        ->and(accountReport()['series']['timezone'])->toBe('Pacific/Auckland');
});

it('sums headline totals and the interaction score', function () {
    publish(['views' => 100, 'likes' => 5, 'replies' => 2, 'reposts' => 1, 'quotes' => 1, 'shares' => 1]);
    publish(['views' => 50, 'likes' => 3, 'replies' => 1, 'reposts' => 0, 'quotes' => 0, 'shares' => 0]);

    $report = accountReport();

    expect(collect($report['totals'])->firstWhere('key', 'views')['value'])->toBe(150)
        ->and($report['interactions']['value'])->toBe(14)
        ->and($report['interactions']['native'])->toBeFalse()
        ->and($report['interactions']['source'])->toBe('summed')
        ->and($report['interactions']['components'])->toBe(['likes', 'replies', 'reposts', 'quotes', 'shares']);
});

it('prefers the platform own interaction total where one exists', function () {
    $instagram = Account::factory()->instagram()->for($this->space)->create(['analytics_fetched_at' => now()]);

    publish(['views' => 100, 'reach' => 80, 'likes' => 5, 'comments' => 2, 'saved' => 1, 'shares' => 1, 'total_interactions' => 12], account: $instagram);

    $report = accountReport($instagram);

    expect($report['interactions']['source'])->toBe('native')
        ->and($report['interactions']['native'])->toBeTrue()
        ->and($report['interactions']['value'])->toBe(12)
        ->and($report['interactions']['components'])->toBe(['total_interactions']);
});

/**
 * The KPI names what it added up so a reader can check the working, so it has
 * to name the keys this range's posts were really scored from: quoting
 * `total_interactions` beside a total summed from likes, comments, saves and
 * shares contradicts the per-post rows of the very same posts.
 */
it('names the keys the score was really built from rather than the declared one', function () {
    $instagram = Account::factory()->instagram()->for($this->space)->create(['analytics_fetched_at' => now()]);

    publish(['views' => 1000, 'reach' => 500, 'likes' => 10, 'comments' => 5, 'saved' => 2, 'shares' => 1], account: $instagram);

    $report = accountReport($instagram);

    expect($report['interactions']['value'])->toBe(18)
        ->and($report['interactions']['components'])->toBe(['likes', 'comments', 'saved', 'shares'])
        ->and($report['interactions']['source'])->toBe('summed')
        ->and($report['interactions']['native'])->toBeTrue();
});

/**
 * A range where one Reel omitted Instagram's own total and the others carried it
 * is neither reported nor summed, and both of the old answers lied: `native`
 * named a key some posts do not hold, `summed` described an addition nobody
 * performed over a list that includes the very total it is meant to replace. It
 * says `mixed`, and the components stay the union so the KPI and the per-post
 * rows still name the same keys — which is why the contract has to say out loud
 * that under `mixed` they do not add up to the total: the score here is 16, the
 * parts alone come to 13 and every listed key together comes to 25.
 */
it('admits a range that scored some posts natively and summed the rest', function () {
    $instagram = Account::factory()->instagram()->for($this->space)->create(['analytics_fetched_at' => now()]);

    publish(['views' => 100, 'reach' => 80, 'likes' => 5, 'comments' => 2, 'saved' => 1, 'shares' => 1, 'total_interactions' => 12], account: $instagram);
    publish(['views' => 50, 'reach' => 40, 'likes' => 3, 'comments' => 1, 'saved' => 0, 'shares' => 0], account: $instagram);

    $report = accountReport($instagram);

    expect($report['interactions']['source'])->toBe('mixed')
        ->and($report['interactions']['native'])->toBeTrue()
        ->and($report['interactions']['value'])->toBe(16)
        ->and($report['interactions']['components'])
        ->toBe(['total_interactions', 'likes', 'comments', 'saved', 'shares']);
});

it('describes what the score could be built from when the range published nothing', function () {
    $instagram = Account::factory()->instagram()->for($this->space)->create(['analytics_fetched_at' => now()]);

    $report = accountReport($instagram);

    expect($report['interactions']['value'])->toBe(0)
        ->and($report['interactions']['source'])->toBe('native')
        ->and($report['interactions']['native'])->toBeTrue()
        ->and($report['interactions']['components'])
        ->toBe(['total_interactions', 'likes', 'comments', 'saved', 'shares']);
});

/**
 * The fallback that lets a post without Instagram's own total be scored from
 * its parts must not outrun the health layer: `saved` was refused, so the sum
 * it feeds is a total over a metric the platform never delivered, and every
 * figure derived from that total says so rather than quoting a coalesced zero.
 */
it('will not sum an interaction total over a component the platform refused', function () {
    $instagram = Account::factory()->instagram()->for($this->space)->create(['analytics_fetched_at' => now()]);

    publish(['views' => 1000, 'reach' => 500, 'likes' => 100, 'comments' => 5, 'shares' => 2], account: $instagram);

    app(MetricHealthRecorder::class)->unavailable($instagram, ['saved'], MetricUnavailableReason::PermissionMissing);

    $report = accountReport($instagram->fresh());

    expect($report['interactions']['value'])->toBeNull()
        ->and($report['interactions']['status'])->toBe(MetricStatus::Unavailable->value)
        ->and($report['interactions']['reason'])->toBe('permission_missing')
        ->and($report['rates'][0]['value'])->toBeNull()
        ->and($report['rates'][0]['status'])->toBe(MetricStatus::Unavailable->value)
        ->and(collect($report['metrics'])->firstWhere('key', 'saved')['status'])
        ->toBe(MetricStatus::Unavailable->value);
});

it('serves a rate pooled and per post, naming what it divided by', function () {
    publish(['views' => 100, 'likes' => 10, 'replies' => 0, 'reposts' => 0, 'quotes' => 0, 'shares' => 0]);
    publish(['views' => 900, 'likes' => 0, 'replies' => 0, 'reposts' => 0, 'quotes' => 0, 'shares' => 0]);

    $rate = accountReport()['rates'][0];

    expect($rate['value'])->toBe(1.0)
        ->and($rate['per_post_mean'])->toBe(5.0)
        ->and($rate['basis'])->toBe('pooled')
        ->and($rate['denominator_key'])->toBe('views')
        ->and($rate['denominator_unit'])->toBe('events')
        ->and($rate['change_unit'])->toBe('percentage_points');
});

it('moves rates in percentage points and counts in percent', function () {
    publish(['views' => 100, 'likes' => 2], now()->subDay());
    publish(['views' => 100, 'likes' => 4], now()->subDays(10));

    $report = accountReport(from: now()->subDays(6)->startOfDay(), to: now()->endOfDay());

    expect($report['rates'][0]['change_pp'])->toBe(-2.0)
        ->and($report['rates'][0]['change_unit'])->toBe('percentage_points')
        ->and(collect($report['totals'])->firstWhere('key', 'likes')['change_unit'])->toBe('percent');
});

it('never divides by an uncollected metric', function () {
    publish(['views' => 100, 'likes' => 10]);

    app(MetricHealthRecorder::class)->unavailable(
        $this->account,
        ['likes'],
        MetricUnavailableReason::PermissionMissing,
    );

    $report = accountReport($this->account->fresh());

    expect($report['rates'][0]['value'])->toBeNull()
        ->and($report['rates'][0]['status'])->toBe(MetricStatus::Unavailable->value)
        ->and($report['rates'][0]['reason'])->toBe('permission_missing')
        ->and($report['rates'][0]['remedy'])->toBe('reconnect')
        ->and(collect($report['totals'])->firstWhere('key', 'likes')['value'])->toBeNull()
        ->and($report['collection']['state'])->toBe(CollectionState::Partial->value);
});

it('still reports metrics that are healthy when a sibling is not', function () {
    publish(['views' => 100, 'likes' => 10]);

    app(MetricHealthRecorder::class)->unavailable($this->account, ['likes'], MetricUnavailableReason::PermissionMissing);

    $totals = collect(accountReport($this->account->fresh())['totals']);

    expect($totals->firstWhere('key', 'views')['value'])->toBe(100)
        ->and($totals->firstWhere('key', 'views')['status'])->toBe(MetricStatus::Ok->value);
});

it('reports a paused social with its catalogue intact', function () {
    config()->set('analytics.disabled_socials', ['x']);

    $x = Account::factory()->x()->for($this->space)->create(['analytics_fetched_at' => now()]);
    publish(['impressions' => 100, 'likes' => 4], account: $x);

    $report = accountReport($x);

    expect($report['collection']['state'])->toBe(CollectionState::Paused->value)
        ->and($report['collection']['reason'])->toBe('social_disabled')
        ->and($report['metrics'])->not->toBeEmpty()
        ->and(collect($report['totals'])->firstWhere('key', 'impressions')['status'])->toBe(MetricStatus::Paused->value);
});

it('separates never collected from nothing published', function () {
    $fresh = Account::factory()->threads()->for($this->space)->create(['analytics_fetched_at' => null]);

    expect(accountReport($fresh)['collection']['state'])->toBe(CollectionState::NeverCollected->value);

    publish(['views' => 1]);

    expect(accountReport()['collection']['state'])->toBe(CollectionState::Ok->value)
        ->and(accountReport()['coverage']['posts_in_range'])->toBe(1);
});

it('reports a disconnected account as needing a reconnect', function () {
    $this->account->update(['disconnected_at' => now()]);

    $report = accountReport($this->account->fresh());

    expect($report['collection']['state'])->toBe(CollectionState::Disconnected->value)
        ->and($report['collection']['remedy'])->toBe('reconnect');
});

it('reports an account whose social has no driver', function () {
    $account = Account::factory()->for($this->space)->create(['social' => 'myspace']);

    $report = accountReport($account);

    expect($report['collection']['state'])->toBe(CollectionState::Unsupported->value)
        ->and($report['metrics'])->toBe([])
        ->and($report['series'])->toBeNull()
        ->and($report['audience']['supported'])->toBeFalse();
});

it('counts imported posts apart from authored ones', function () {
    publish(['views' => 10]);
    publish(['views' => 20], metadata: ['imported_at' => now()->toIso8601String()]);

    expect(accountReport()['coverage'])->toMatchArray([
        'posts_in_range' => 2,
        'posts_imported' => 1,
    ]);
});

it('excludes an empty analytics blob from coverage and totals', function () {
    publish(['views' => 10]);
    publish([]);

    expect(accountReport()['coverage']['posts_in_range'])->toBe(1)
        ->and(collect(accountReport()['totals'])->firstWhere('key', 'views')['value'])->toBe(10);
});

it('returns every declared account metric, not followers alone', function () {
    $pinterest = Account::factory()->pinterest()->for($this->space)->create(['analytics_fetched_at' => now()]);

    MetricSnapshot::factory()->create([
        'subject_type' => (new Account)->getMorphClass(),
        'subject_id' => $pinterest->id,
        'date' => now()->subDays(2)->startOfDay(),
        'metrics' => ['followers' => 100, 'monthly_views' => 5000, 'pins' => 40, 'boards' => 3],
    ]);

    MetricSnapshot::factory()->create([
        'subject_type' => (new Account)->getMorphClass(),
        'subject_id' => $pinterest->id,
        'date' => now()->startOfDay(),
        'metrics' => ['followers' => 120, 'monthly_views' => 6000, 'pins' => 42, 'boards' => 3],
    ]);

    $audience = accountReport($pinterest)['audience'];

    expect($audience['supported'])->toBeTrue()
        ->and($audience['metrics'])->toContain('monthly_views')
        ->and($audience['metrics'])->toContain('boards')
        ->and($audience['latest']['values']['followers'])->toBe(120)
        ->and($audience['change']['followers'])->toBe(20)
        ->and($audience['labels']['monthly_views'])->toBe('Monthly views');
});

/**
 * YouTube's three post metrics are lifetime counters on the video, and its
 * engagement rate divides interactions by views rather than by people — views
 * count plays, so the figure reads lower than the by-follower benchmarks
 * published elsewhere. Pinned here so a later edit cannot quietly repoint the
 * denominator.
 */
it('totals a youtube channel and rates its interactions against views', function () {
    $youtube = Account::factory()->youtube()->for($this->space)->create(['analytics_fetched_at' => now()]);

    publish(['views' => 800, 'likes' => 30, 'comments' => 10], account: $youtube);

    $report = accountReport($youtube);
    $totals = collect($report['totals']);

    expect($totals->firstWhere('key', 'views')['value'])->toBe(800)
        ->and($totals->firstWhere('key', 'likes')['value'])->toBe(30)
        ->and($totals->firstWhere('key', 'comments')['value'])->toBe(10)
        ->and($report['interactions']['value'])->toBe(40)
        ->and(collect($report['rates'])->firstWhere('key', 'engagement_rate')['value'])->toBe(5.0);
});

it('says a platform exposes no audience history rather than drawing an empty chart', function () {
    $tiktok = Account::factory()->tiktok()->for($this->space)->create(['analytics_fetched_at' => now()]);

    expect(accountReport($tiktok)['audience']['supported'])->toBeFalse();
});

/**
 * The report no longer carries a per-post block at all: every post in the range
 * is served by PostList, sortable by any metric, and the ranking assertions that
 * used to live here are in tests/Feature/Api/AnalyticsPostsTest.php.
 */
it('carries no per-post rows, because the post list owns them now', function () {
    publish(['views' => 900, 'likes' => 1]);

    expect(accountReport())->not->toHaveKey('top_posts');
});

it('does not mutate the carbon instances it was handed', function () {
    $from = now()->subDays(6)->startOfDay();
    $to = now()->endOfDay();
    $originalFrom = $from->copy();
    $originalTo = $to->copy();

    app(AccountReport::class)->for($this->account, $from, $to, 'UTC');

    expect($from->toIso8601String())->toBe($originalFrom->toIso8601String())
        ->and($to->toIso8601String())->toBe($originalTo->toIso8601String());
});

it('keeps showing frozen values when collection is paused', function () {
    config()->set('analytics.disabled_socials', ['x']);

    $x = Account::factory()->x()->for($this->space)->create(['analytics_fetched_at' => now()]);
    publish(['impressions' => 100, 'likes' => 4], account: $x);

    $report = accountReport($x);
    $impressions = collect($report['totals'])->firstWhere('key', 'impressions');

    expect($impressions['value'])->toBe(100)
        ->and($impressions['status'])->toBe(MetricStatus::Paused->value)
        ->and($report['interactions']['value'])->toBe(4);
});

it('invalidates cached reports when a reconnect clears metric health', function () {
    app(MetricHealthRecorder::class)->unavailable($this->account, ['likes'], MetricUnavailableReason::PermissionMissing);

    $before = Cache::get('analytics:generation');

    app(MetricHealthRecorder::class)->reset($this->account->fresh());

    expect(Cache::get('analytics:generation'))->not->toBe($before);
});

it('states the contract version in the payload rather than the url', function () {
    expect(accountReport()['contract'])->toBe(AccountReport::CONTRACT);
});
