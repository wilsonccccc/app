<?php

use App\Enums\Analytics\MetricStatus;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Services\Analytics\Reporting\AccountReport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The page reports one account at a time. Its props are the picker (accounts,
 * account_id), the window (from, to, timezone) and two deferred payloads
 * (report, posts) — nothing is pooled across platforms any more, so every
 * assertion below is scoped to the account the page actually opened on.
 */
function pageAccount(Space $space, array $attributes = []): Account
{
    return Account::factory()->threads()->for($space)->create([
        'analytics_fetched_at' => now(),
        ...$attributes,
    ]);
}

function pagePost(Account $account, array $analytics, ?Carbon $at = null): Post
{
    return Post::factory()
        ->for($account->space->user)
        ->for($account)
        ->published()
        ->create([
            'published_at' => $at ?? Carbon::today()->subDay(),
            'analytics' => $analytics,
        ]);
}

it('renders the analytics page', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->has('accounts')
            ->has('account_id')
            ->has('from')
            ->has('to')
            ->where('timezone', 'UTC')
        );
});

it('returns the report and posts as deferred props', function () {
    $space = Space::factory()->create();
    $account = pageAccount($space);

    pagePost($account, ['views' => 100, 'likes' => 10], Carbon::today()->subDays(2));

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->has('accounts.data', 1)
            ->where('account_id', $account->id)
            ->missing('report')
            ->missing('posts')
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.contract', AccountReport::CONTRACT)
                ->where('report.account.id', $account->id)
                ->where('report.totals.0.key', 'views')
                ->where('report.totals.0.value', 100)
                ->where('report.interactions.value', 10)
                ->has('report.series.points', 7)
                ->has('posts.data', 1)
                ->where('posts.data.0.metrics.views.value', 100)
                ->where('posts.data.0.metrics.likes.value', 10)
            )
        );
});

it('scopes data to the current space', function () {
    $space = Space::factory()->create();
    $otherSpace = Space::factory()->create();

    $account = pageAccount($space);
    $otherAccount = pageAccount($otherSpace);

    pagePost($account, ['views' => 100]);
    pagePost($otherAccount, ['views' => 999]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->has('accounts.data', 1)
            ->where('accounts.data.0.id', $account->id)
            ->where('account_id', $account->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.account.id', $account->id)
                ->where('report.totals.0.value', 100)
                ->has('posts.data', 1)
            )
        );
});

it('defaults to the last 7 days', function () {
    $space = Space::factory()->create();
    $account = pageAccount($space);

    pagePost($account, ['views' => 100], Carbon::today()->subDays(2));
    pagePost($account, ['views' => 999], Carbon::today()->subDays(30));

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->where('from', Carbon::today()->subDays(6)->toDateString())
            ->where('to', Carbon::today()->toDateString())
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
                ->where('posts.data.0.metrics.views.value', 100)
                ->where('report.totals.0.value', 100)
                ->has('report.series.points', 7)
            )
        );
});

it('honors from and to query params', function () {
    $space = Space::factory()->create();
    $account = pageAccount($space);

    pagePost($account, ['views' => 50], Carbon::parse('2026-04-10'));
    pagePost($account, ['views' => 200], Carbon::parse('2026-04-20'));

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?from=2026-04-15&to=2026-04-25')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->where('from', '2026-04-15')
            ->where('to', '2026-04-25')
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.range.from', '2026-04-15')
                ->where('report.range.to', '2026-04-25')
                ->where('report.totals.0.value', 200)
                ->has('posts.data', 1)
                ->where('posts.data.0.metrics.views.value', 200)
            )
        );
});

it('falls back to defaults on invalid dates', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?from=not-a-date&to=also-bad')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->where('from', Carbon::today()->subDays(6)->toDateString())
            ->where('to', Carbon::today()->toDateString())
        );
});

it('resolves today in the space timezone', function () {
    $space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Pacific/Auckland']))->create();
    pageAccount($space);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('timezone', 'Pacific/Auckland')
            ->where('to', Carbon::today('Pacific/Auckland')->toDateString())
            ->where('from', Carbon::today('Pacific/Auckland')->subDays(6)->toDateString())
        );
});

it('reports nothing for a space with no accounts', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->has('accounts.data', 0)
            ->where('account_id', null)
            ->where('report', null)
            ->where('posts', null)
        );
});

it('collapses a legacy multi-select url onto its first account', function () {
    $space = Space::factory()->create();
    $account = pageAccount($space);
    $second = pageAccount($space);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?account_ids[]='.$account->id.'&account_ids[]='.$second->id.'&from=2026-04-15')
        ->assertRedirect(route('analytics', ['from' => '2026-04-15', 'account_id' => $account->id]));
});

it('falls back to an account of this space when asked for a foreign one', function () {
    $space = Space::factory()->create();
    $account = pageAccount($space);

    $foreign = pageAccount(Space::factory()->create());

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?account_id='.$foreign->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account_id', $account->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.account.id', $account->id)
            )
        );
});

it('reports the requested account when it belongs to the space', function () {
    $space = Space::factory()->create();
    $account = pageAccount($space, ['display_name' => 'Alpha']);
    $second = pageAccount($space, ['display_name' => 'Beta']);

    pagePost($account, ['views' => 10]);
    pagePost($second, ['views' => 20]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?account_id='.$second->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account_id', $second->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.account.id', $second->id)
                ->where('report.totals.0.value', 20)
                ->has('posts.data', 1)
            )
        );
});

it('opens on the account that published most recently', function () {
    $space = Space::factory()->create();
    $stale = pageAccount($space, ['display_name' => 'Alpha']);
    $recent = pageAccount($space, ['display_name' => 'Zulu']);

    pagePost($stale, ['views' => 10], Carbon::today()->subDays(5));
    pagePost($recent, ['views' => 20], Carbon::today()->subDay());

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account_id', $recent->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.account.id', $recent->id)
            )
        );
});

/**
 * The post list shares AccountReport's envelope helpers, so a partial mock has
 * to answer the one of them that reaches for the report's own collaborators —
 * otherwise the deferred `posts` prop explodes on a half-built mock and the
 * page under test never renders, which says nothing about caching.
 */
function stubReportFor(int $times): void
{
    test()->partialMock(AccountReport::class, function ($mock) use ($times) {
        $mock->shouldReceive('for')
            ->times($times)
            ->andReturn(['contract' => AccountReport::CONTRACT]);

        $mock->shouldReceive('worstHealth')
            ->andReturn(['status' => MetricStatus::Ok, 'reason' => null, 'remedy' => null]);
    });
}

it('caches the report across identical requests', function () {
    $space = Space::factory()->create();
    pageAccount($space);

    stubReportFor(1);

    $loadReport = fn () => $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload->has('report'))
        );

    $loadReport();
    $loadReport();
});

it('recomputes the report when the generation token changes', function () {
    $space = Space::factory()->create();
    pageAccount($space);

    stubReportFor(2);

    $loadReport = fn () => $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload->has('report'))
        );

    $loadReport();
    Cache::forever('analytics:generation', 'next');
    $loadReport();
});

it('requires authentication', function () {
    $this->get('/analytics')->assertRedirect('/signin');
});
