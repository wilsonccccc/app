<?php

use App\Enums\Analytics\MetricUnavailableReason;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use Illuminate\Support\Str;

it('downloads a csv of post metrics', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create([
        'display_name' => 'Nova Studio',
        'analytics_fetched_at' => now(),
    ]);

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Hello analytics world',
        'analytics' => ['views' => 500, 'likes' => 42],
    ]);

    $response = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export?from='.now()->subDays(7)->toDateString().'&to='.now()->toDateString());

    $response->assertOk();
    $response->assertDownload('analytics-nova-studio-'.now()->subDays(7)->toDateString().'-to-'.now()->toDateString().'.csv');
    $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $content = $response->streamedContent();

    expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($content)->toContain('Hello analytics world')
        ->toContain($account->display_name)
        ->toContain('threads')
        ->toContain('500')
        ->toContain('42');
});

/**
 * The columns are the account's declared post metrics in declaration order, so
 * the file has the same shape every week — a metric the platform did not
 * deliver leaves an empty cell instead of dropping its column.
 */
it('names its columns after the declared metric catalogue', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create(['analytics_fetched_at' => now()]);

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Partial metrics',
        'analytics' => ['views' => 500, 'likes' => 42],
    ]);

    $content = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export')
        ->streamedContent();

    $lines = explode("\n", $content);

    expect(trim($lines[0]))->toBe("\xEF\xBB\xBF".'"published_at (UTC)",account,platform,content,Views,Likes,Replies,Reposts,Quotes,Shares')
        ->and(trim($lines[1]))->toEndWith('500,42,,,,');
});

/**
 * Facebook spells one heading "Like reactions" precisely because the number
 * behind it is the Like reaction alone, not every reaction on the post.
 */
it('labels each platform column in that platform own vocabulary', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->facebook()->for($space)->create(['analytics_fetched_at' => now()]);

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'analytics' => ['likes' => 5],
    ]);

    $content = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export')
        ->streamedContent();

    expect($content)->toContain('"Like reactions"')
        ->not->toContain(',likes,');
});

/**
 * YouTube declares three post metrics and no more, so its header row is three
 * columns wide. A fourth appearing here would mean a driver started writing a
 * metric the catalogue does not describe — most likely one of the two YouTube
 * reports but nobody can trust (favoriteCount is a deprecated zero,
 * dislikeCount is owner-only).
 */
it('pins the youtube column set to its declared catalogue', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->youtube()->for($space)->create(['analytics_fetched_at' => now()]);

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'analytics' => ['views' => 800, 'likes' => 30, 'comments' => 10],
    ]);

    $content = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export')
        ->streamedContent();

    $lines = explode("\n", $content);

    expect(trim($lines[0]))->toBe("\xEF\xBB\xBF".'"published_at (UTC)",account,platform,content,Views,Likes,Comments')
        ->and(trim($lines[1]))->toEndWith('800,30,10');
});

it('neutralizes spreadsheet formulas in exported content', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'content' => '=HYPERLINK("http://evil.test","click")',
        'analytics' => ['views' => 1],
    ]);

    $content = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export')
        ->streamedContent();

    expect($content)->toContain('\'=HYPERLINK')
        ->not->toContain(',"=HYPERLINK');
});

it('exports timestamps in the space timezone', function () {
    $space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Europe/Athens']))->create();
    $account = Account::factory()->threads()->for($space)->create();

    $publishedAt = now('UTC')->subDay()->setTime(22, 0);

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => $publishedAt,
        'analytics' => ['views' => 1],
    ]);

    $content = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export')
        ->streamedContent();

    expect($content)->toContain('published_at (Europe/Athens)')
        ->toContain($publishedAt->copy()->setTimezone('Europe/Athens')->toDateTimeString());
});

it('exports the requested account only', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create();
    $otherAccount = Account::factory()->threads()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Included post',
        'analytics' => ['views' => 1],
    ]);

    Post::factory()->for($space->user)->for($otherAccount)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Excluded post',
        'analytics' => ['views' => 1],
    ]);

    $response = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export?account_id='.$account->id);

    $response->assertOk();

    expect($response->streamedContent())->toContain('Included post')
        ->not->toContain('Excluded post');
});

/**
 * The link is an `<a href>` download, so a bookmarked multi-select URL reads
 * its first account rather than being redirected the way the page is.
 */
it('reads the first account out of a legacy multi-select link', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create();
    $otherAccount = Account::factory()->threads()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Included post',
        'analytics' => ['views' => 1],
    ]);

    Post::factory()->for($space->user)->for($otherAccount)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Excluded post',
        'analytics' => ['views' => 1],
    ]);

    $response = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export?account_ids[]='.$account->id.'&account_ids[]='.$otherAccount->id);

    $response->assertOk();

    expect($response->streamedContent())->toContain('Included post')
        ->not->toContain('Excluded post');
});

/**
 * Never every account at once: pooling is the behaviour this export was
 * rebuilt to remove, so an unfiltered request still gets exactly one account.
 */
it('exports one account when none is requested', function () {
    $space = Space::factory()->create();
    $quiet = Account::factory()->threads()->for($space)->create(['display_name' => 'Quiet']);
    $busy = Account::factory()->threads()->for($space)->create(['display_name' => 'Busy']);

    Post::factory()->for($space->user)->for($quiet)->published()->create([
        'published_at' => now()->subDays(30),
        'content' => 'Stale post',
        'analytics' => ['views' => 1],
    ]);

    Post::factory()->for($space->user)->for($busy)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Recent post',
        'analytics' => ['views' => 1],
    ]);

    $content = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export?from='.now()->subDays(60)->toDateString().'&to='.now()->toDateString())
        ->streamedContent();

    expect($content)->toContain('Recent post')
        ->not->toContain('Stale post');
});

/**
 * A download names no account on screen, so substituting one is invisible: an
 * id from another space used to return 200 and a complete CSV of the reader's
 * own default account, which is the file they then forward as the truth about
 * the account they asked for. The REST report 404s on the same input.
 */
it('cannot export an account from another space', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create(['analytics_fetched_at' => now()]);

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Own post',
        'analytics' => ['views' => 1],
    ]);

    $otherSpace = Space::factory()->create();
    $foreignAccount = Account::factory()->threads()->for($otherSpace)->create();

    Post::factory()->for($otherSpace->user)->for($foreignAccount)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Foreign secret post',
        'analytics' => ['views' => 1],
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export?account_id='.$foreignAccount->id)
        ->assertNotFound();
});

/**
 * A nightly script keeps requesting the id it was written with long after the
 * account is gone. Answering with somebody else's rows under a filename that
 * names that other account is how a wrong export survives review.
 */
it('cannot export an account id that no longer exists', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create(['analytics_fetched_at' => now()]);

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Own post',
        'analytics' => ['views' => 1],
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export?account_id='.($account->id + 999))
        ->assertNotFound();
});

it('rejects legacy account ids from another space', function () {
    $space = Space::factory()->create();
    Account::factory()->threads()->for($space)->create();

    $otherSpace = Space::factory()->create();
    $foreignAccount = Account::factory()->threads()->for($otherSpace)->create();

    Post::factory()->for($otherSpace->user)->for($foreignAccount)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Foreign secret post',
        'analytics' => ['views' => 1],
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export?account_ids[]='.$foreignAccount->id)
        ->assertNotFound();
});

/**
 * The stored blob keeps the last number the platform gave for a metric it has
 * since stopped reporting. The page reads "—" for it and REST serves null, so
 * the CSV — the copy that gets forwarded — must not be the one surface still
 * quoting it.
 */
it('exports a blank cell for a metric whose health serves no value', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create(['analytics_fetched_at' => now()]);

    app(MetricHealthRecorder::class)->unavailable($account, ['views'], MetricUnavailableReason::MetricDeprecated);

    Post::factory()->for($space->user)->for($account->refresh())->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Flagged metrics',
        'analytics' => ['views' => 500, 'likes' => 42],
    ]);

    $content = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export')
        ->streamedContent();

    $lines = explode("\n", $content);

    expect(trim($lines[0]))->toContain('"Views (unavailable: metric_deprecated)"')
        ->and(trim($lines[1]))->toEndWith(',,42,,,,')
        ->and($content)->not->toContain('500');
});

/**
 * Five accounts in a space used to produce five files with identical names, so
 * the wrong one could not be spotted once it left the app.
 */
it('names the exported account in the filename', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create(['display_name' => 'Acme HQ / Main']);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export?from='.now()->subDays(7)->toDateString().'&to='.now()->toDateString())
        ->assertDownload('analytics-acme-hq-main-'.now()->subDays(7)->toDateString().'-to-'.now()->toDateString().'.csv');

    expect(Str::slug($account->display_name))->toBe('acme-hq-main');
});

it('exports headers only for a space with no accounts', function () {
    $space = Space::factory()->create();

    $content = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics/export')
        ->streamedContent();

    expect(trim($content))->toBe("\xEF\xBB\xBF".'"published_at (UTC)",account,platform,content');
});

it('requires authentication', function () {
    $this->get('/analytics/export')->assertRedirect();
});
