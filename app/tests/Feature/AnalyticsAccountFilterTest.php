<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\Space;

/**
 * The picker is single-select: `account_id` names exactly one account, and the
 * report and the post list both follow it. There is no longer a way to ask for
 * several accounts at once, which is what makes pooling two platforms into one
 * number impossible rather than merely discouraged.
 */
function analyticsAccount(Space $space, array $attributes = []): Account
{
    return Account::factory()->threads()->for($space)->create([
        'analytics_fetched_at' => now(),
        ...$attributes,
    ]);
}

function publishAnalyticsPost(Account $account, int $views = 100, ?Carbon\Carbon $at = null): Post
{
    return Post::factory()
        ->for($account->space->user)
        ->for($account)
        ->published()
        ->create([
            'published_at' => $at ?? now()->subDay(),
            'analytics' => ['views' => $views, 'likes' => 10],
        ]);
}

it('reports the account named by account_id', function () {
    $space = Space::factory()->create();
    $account = analyticsAccount($space, ['display_name' => 'Alpha']);
    $otherAccount = analyticsAccount($space, ['display_name' => 'Beta']);

    publishAnalyticsPost($account, 100);
    publishAnalyticsPost($otherAccount, 700);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?account_id='.$otherAccount->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('analytics')
            ->has('accounts.data', 2)
            ->where('account_id', $otherAccount->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.account.id', $otherAccount->id)
                ->where('report.totals.0.key', 'views')
                ->where('report.totals.0.value', 700)
                ->has('posts.data', 1)
                ->where('posts.data.0.metrics.views.value', 700)
            )
        );
});

it('changes the report when the selection changes', function () {
    $space = Space::factory()->create();
    $account = analyticsAccount($space);
    $otherAccount = analyticsAccount($space);

    publishAnalyticsPost($account, 100);
    publishAnalyticsPost($otherAccount, 700);

    $reportFor = fn (Account $selected, int $views) => $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?account_id='.$selected->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account_id', $selected->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.account.id', $selected->id)
                ->where('report.totals.0.value', $views)
                ->has('posts.data', 1)
                ->where('posts.data.0.metrics.views.value', $views)
            )
        );

    $reportFor($account, 100);
    $reportFor($otherAccount, 700);
});

it('falls back to a legitimate account for an unknown id', function () {
    $space = Space::factory()->create();
    $account = analyticsAccount($space);

    publishAnalyticsPost($account);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?account_id=999999')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account_id', $account->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.account.id', $account->id)
                ->where('report.totals.0.value', 100)
                ->has('posts.data', 1)
            )
        );
});

it('never reports an account belonging to another space', function () {
    $space = Space::factory()->create();
    $account = analyticsAccount($space);
    publishAnalyticsPost($account, 100);

    $otherSpace = Space::factory()->create();
    $foreignAccount = analyticsAccount($otherSpace);
    publishAnalyticsPost($foreignAccount, 700);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?account_id='.$foreignAccount->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('accounts.data', 1)
            ->where('account_id', $account->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.account.id', $account->id)
                ->where('report.totals.0.value', 100)
                ->has('posts.data', 1)
                ->where('posts.data.0.metrics.views.value', 100)
            )
        );
});

it('picks the most recently published account when none is asked for', function () {
    $space = Space::factory()->create();
    $dormant = analyticsAccount($space, ['display_name' => 'Alpha']);
    $active = analyticsAccount($space, ['display_name' => 'Zulu']);

    publishAnalyticsPost($dormant, 100, now()->subDays(20));
    publishAnalyticsPost($active, 700);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account_id', $active->id)
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('report.account.id', $active->id)
                ->where('report.totals.0.value', 700)
            )
        );
});

it('prefers a connected account over a disconnected one by default', function () {
    $space = Space::factory()->create();
    $disconnected = analyticsAccount($space, ['display_name' => 'Alpha', 'disconnected_at' => now()]);
    $connected = analyticsAccount($space, ['display_name' => 'Zulu']);

    publishAnalyticsPost($disconnected);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('accounts.data', 2)
            ->where('account_id', $connected->id)
        );
});
