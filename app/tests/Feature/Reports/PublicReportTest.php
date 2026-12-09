<?php

use App\Enums\Analytics\MetricUnavailableReason;
use App\Models\Account;
use App\Models\Organization;
use App\Models\Post;
use App\Models\SharedReport;
use App\Models\Space;
use App\Models\User;
use App\Services\Analytics\Metrics\MetricHealthRecorder;

function reportFor(Space $space, array $attributes = []): SharedReport
{
    return SharedReport::factory()
        ->for($space)
        ->create($attributes);
}

it('renders a report to someone with the link and no account', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Social']);
    $space = Space::factory()->for($organization)->create(['name' => 'Client Co']);
    $account = Account::factory()->threads()->for($space)->create([
        'display_name' => 'Nova Studio',
        'analytics_fetched_at' => now(),
    ]);

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Hello from the client report',
        'analytics' => ['views' => 500, 'likes' => 42],
    ]);

    $report = reportFor($space, ['title' => 'March performance']);

    $this->get($report->url())
        ->assertOk()
        ->assertSee('March performance')
        ->assertSee('Acme Social')
        ->assertSee('Nova Studio')
        ->assertSee('Hello from the client report');
});

it('keeps the report out of search results', function () {
    $report = reportFor(Space::factory()->create());

    $this->get($report->url())
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('noindex, nofollow', false);
});

it('404s an unknown link', function () {
    $this->get('/r/nothinghereatallmatching')->assertNotFound();
});

/**
 * Rotating is how a link is taken down, so the old token has to stop resolving
 * rather than merely stop being listed.
 */
it('404s a token that has been rotated away', function () {
    $report = reportFor(Space::factory()->create());
    $old = $report->url();

    $report->update(['token' => SharedReport::freshToken()]);

    $this->get($old)->assertNotFound();
});

it('counts a view without touching the edit timestamp', function () {
    $report = reportFor(Space::factory()->create());
    $updatedAt = $report->updated_at;

    $this->get($report->url())->assertOk();

    $report->refresh();

    expect($report->view_count)->toBe(1);
    expect($report->updated_at->toIso8601String())->toBe($updatedAt->toIso8601String());
});

it('covers only the accounts it names', function () {
    $space = Space::factory()->create();

    $included = Account::factory()->threads()->for($space)->create([
        'display_name' => 'Included Account',
        'analytics_fetched_at' => now(),
    ]);

    Account::factory()->threads()->for($space)->create([
        'display_name' => 'Excluded Account',
        'analytics_fetched_at' => now(),
    ]);

    $report = reportFor($space, ['account_ids' => [$included->id]]);

    $this->get($report->url())
        ->assertOk()
        ->assertSee('Included Account')
        ->assertDontSee('Excluded Account');
});

/**
 * An id belonging to another space cannot be smuggled in by editing the row:
 * the accounts are read from the space and then filtered, never resurrected
 * from the stored ids.
 */
it('ignores an account id from another space', function () {
    $space = Space::factory()->create();
    $foreign = Account::factory()->threads()->create(['display_name' => 'Someone Elses Brand']);

    $report = reportFor($space, ['account_ids' => [$foreign->id]]);

    $this->get($report->url())
        ->assertOk()
        ->assertDontSee('Someone Elses Brand');
});

/**
 * The report is the artefact that leaves the product and gets quoted back. A
 * metric the platform has stopped reporting must read as a gap here exactly as
 * it does on the page and in the CSV — never as the stale number still on disk.
 */
it('blanks a metric whose health serves no value', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create([
        'display_name' => 'Nova Studio',
        'analytics_fetched_at' => now(),
    ]);

    app(MetricHealthRecorder::class)->unavailable($account, ['views'], MetricUnavailableReason::MetricDeprecated);

    Post::factory()->for($space->user)->for($account->refresh())->published()->create([
        'published_at' => now()->subDay(),
        'content' => 'Flagged metrics',
        'analytics' => ['views' => 500, 'likes' => 42],
    ]);

    $response = $this->get(reportFor($space)->url())->assertOk();

    expect($response->getContent())->not->toContain('500');

    $response->assertSee('metric deprecated');
});

/**
 * A rate is a percentage, and it moves in percentage points. Keying the
 * formatting off a `unit` the rate payload does not carry printed a 6.47%
 * engagement rate as a bare "6" — a number that reads as six of something.
 */
it('prints a rate as a percentage, not as a bare number', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create([
        'analytics_fetched_at' => now(),
    ]);

    Post::factory()->for($space->user)->for($account)->published()->create([
        'published_at' => now()->subDay(),
        'analytics' => ['views' => 1000, 'likes' => 60, 'replies' => 4, 'reposts' => 1],
    ]);

    $content = $this->get(reportFor($space)->url())->assertOk()->getContent();

    expect($content)->toMatch(
        '/report-kpi-label">Engagement rate<\/p>\s*<p class="report-kpi-value[^"]*">\s*[\d,.]+%/'
    );
});

it('shows the Zilfu footer unless the brand hides it', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Social']);
    $space = Space::factory()->for($organization)->create();

    $this->get(reportFor($space)->url())->assertOk()->assertSee('Powered by');

    $organization->update(['branding' => ['hide_zilfu' => true]]);

    $this->get(reportFor($space)->url())->assertOk()->assertDontSee('Powered by');
});

it('lets the space owner mint a link and keeps everyone else out', function () {
    $space = Space::factory()->create();
    $stranger = User::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->post('/reports', ['range_mode' => 'rolling', 'rolling_days' => 30])
        ->assertRedirect();

    expect($space->sharedReports()->count())->toBe(1);

    $this->actingAs($stranger)
        ->withCookie('space_id', (string) $space->id)
        ->post('/reports', ['range_mode' => 'rolling', 'rolling_days' => 30])
        ->assertForbidden();
});

/**
 * The links live in a panel on the analytics page rather than behind a route
 * of their own, so the page has to carry them — and must not carry them to a
 * member who could not create one.
 */
it('carries the share panel to the space owner and to nobody else', function () {
    $space = Space::factory()->create();
    $report = reportFor($space, ['title' => 'Quarterly wrap']);
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('can_share', true)
            ->where('space_name', $space->name)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('shared_reports.0.title', 'Quarterly wrap')
                ->where('shared_reports.0.url', $report->url())
            )
        );

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('can_share', false)->where('shared_reports', null));
});

it('rotating the token retires the old link', function () {
    $space = Space::factory()->create();
    $report = reportFor($space);
    $original = $report->url();

    $this->actingAs($space->user)
        ->post("/reports/{$report->id}/rotate")
        ->assertRedirect();

    $this->get($original)->assertNotFound();
    $this->get($report->fresh()->url())->assertOk();
});
