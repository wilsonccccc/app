<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Services\Analytics\Reporting\AccountReport;
use Carbon\Carbon;

/**
 * The page ships six props: the picker, the window and two deferred payloads.
 *
 * Everything the old eight props carried separately — the previous period, top
 * posts and follower history — now arrives inside one report computed
 * server-side, so the page cannot render a comparison built from a different
 * range than the totals beside it.
 */
beforeEach(function () {
    $this->space = Space::factory()->create();
    $this->account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);
});

it('ships the picker and the window, and defers the report and the posts', function () {
    $this->actingAs($this->space->user)
        ->withCookie('space_id', (string) $this->space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->has('accounts.data', 1)
            ->where('accounts.data.0.id', $this->account->id)
            ->where('account_id', $this->account->id)
            ->where('from', Carbon::today()->subDays(6)->toDateString())
            ->where('to', Carbon::today()->toDateString())
            ->where('timezone', 'UTC')
            ->missing('report')
            ->missing('posts')
            ->missing('chartData')
            ->missing('previousChartData')
            ->missing('topPosts')
            ->missing('followerData')
            ->missing('lastSyncedAt')
            ->missing('nextSyncAt')
            ->missing('account_ids')
        );
});

it('carries the previous period and audience inside the report', function () {
    $recent = Post::factory()->for($this->space->user)->for($this->account)->published()->create([
        'published_at' => now()->subDay(),
        'analytics' => ['views' => 100, 'likes' => 10],
    ]);

    Post::factory()->for($this->space->user)->for($this->account)->published()->create([
        'published_at' => now()->subDays(8),
        'analytics' => ['views' => 50, 'likes' => 5],
    ]);

    $this->account->snapshots()->create([
        'date' => now()->startOfDay(),
        'metrics' => ['followers' => 250],
    ]);

    $this->actingAs($this->space->user)
        ->withCookie('space_id', (string) $this->space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.contract', AccountReport::CONTRACT)
                ->where('report.account.id', $this->account->id)
                ->where('report.headline_metric', 'views')
                ->has('report.metrics', 7)
                ->where('report.range.previous_from', Carbon::today()->subDays(13)->toDateString())
                ->where('report.range.previous_to', Carbon::today()->subDays(7)->toDateString())
                ->where('report.totals.0.key', 'views')
                ->where('report.totals.0.value', 100)
                ->where('report.totals.0.previous', 50)
                ->missing('report.top_posts')
                ->where('report.audience.supported', true)
                ->where('report.audience.latest.values.followers', 250)
                ->has('report.series.points', 7)
                ->has('posts.data', 1)
                ->where('posts.data.0.post_id', $recent->id)
                ->where('posts.data.0.metrics.views.value', 100)
                ->where('posts.sort.key', 'published_at')
            )
        );
});

/**
 * A sort key outlives the account it was chosen on: a bookmark, a shared link
 * or a switch to a platform with a different catalogue all arrive carrying one
 * this account never declared. REST answers that with a 422, but the page would
 * then render an error where the reader's posts should be, so it falls back and
 * the payload says which key it actually applied.
 */
it('falls back to the default sort rather than erroring on a key this account does not have', function () {
    Post::factory()->for($this->space->user)->for($this->account)->published()->create([
        'published_at' => now()->subDay(),
        'analytics' => ['views' => 100, 'likes' => 10],
    ]);

    $this->actingAs($this->space->user)
        ->withCookie('space_id', (string) $this->space->id)
        ->get('/analytics?sort=saves')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('posts.sort.key', 'published_at')
                ->has('posts.data', 1)
            )
        );
});

it('applies a sort key the account does declare', function () {
    $viewed = Post::factory()->for($this->space->user)->for($this->account)->published()->create([
        'published_at' => now()->subDays(2),
        'analytics' => ['views' => 900, 'likes' => 1],
    ]);

    $liked = Post::factory()->for($this->space->user)->for($this->account)->published()->create([
        'published_at' => now()->subDay(),
        'analytics' => ['views' => 10, 'likes' => 50],
    ]);

    $this->actingAs($this->space->user)
        ->withCookie('space_id', (string) $this->space->id)
        ->get('/analytics?sort=views')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('posts.sort.key', 'views')
                ->where('posts.data.0.post_id', $viewed->id)
                ->where('posts.data.1.post_id', $liked->id)
            )
        );
});
