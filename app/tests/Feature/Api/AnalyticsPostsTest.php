<?php

use App\Enums\Analytics\CollectionState;
use App\Enums\Analytics\MetricStatus;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\Analytics\Reporting\AccountReport;

/**
 * The post list: every post in the range, sortable by any metric the account
 * declares.
 *
 * What it has to get right is that the order is the reader's — a Threads
 * account sorting by views must get views, not the interaction score dressed up
 * — that ties never reshuffle between pages, and that a metric nobody collected
 * serves null on every row instead of a zero that ranks.
 */
beforeEach(function () {
    $this->space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Europe/Rome']))->create();
    $this->account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);
});

function listedPost(Account $account, array $analytics, ?string $publishedAt = null, string $content = 'A post'): Post
{
    return Post::factory()
        ->for($account->space->user)
        ->for($account)
        ->published()
        ->create([
            'content' => $content,
            'published_at' => $publishedAt ?? now()->subDay(),
            'analytics' => $analytics,
        ]);
}

function listPosts(Space $space, Account $account, string $query = ''): Illuminate\Testing\TestResponse
{
    return test()->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/accounts/{$account->id}/analytics/posts{$query}");
}

it('lists every post in the range, newest first, with a column per declared metric', function () {
    $older = listedPost($this->account, ['views' => 900, 'likes' => 1], now()->subDays(3)->toDateTimeString());
    $newer = listedPost($this->account, ['views' => 10, 'likes' => 50], now()->subDay()->toDateTimeString());

    $response = listPosts($this->space, $this->account)->assertOk();

    expect($response->json('contract'))->toBe(AccountReport::CONTRACT)
        ->and($response->json('account.id'))->toBe($this->account->id)
        ->and($response->json('range.timezone'))->toBe('Europe/Rome')
        ->and($response->json('collection.state'))->toBe(CollectionState::Ok->value)
        ->and($response->json('sort.key'))->toBe('published_at')
        ->and($response->json('sort.direction'))->toBe('desc')
        ->and(collect($response->json('columns'))->pluck('key')->all())
        ->toBe(['views', 'likes', 'replies', 'reposts', 'quotes', 'shares'])
        ->and(collect($response->json('data'))->pluck('post_id')->all())
        ->toBe([$newer->id, $older->id])
        ->and($response->json('data.0.interactions.total'))->toBe(50)
        ->and($response->json('data.0.metrics.views.value'))->toBe(10)
        ->and($response->json('data.0.excerpt'))->toBe('A post')
        ->and($response->json('meta'))
        ->toBe(['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 2]);
});

/**
 * The list opens in publish order precisely so it does not answer the reader's
 * question for them, but the ranking the old fixed top-posts block hard-coded
 * still has to be one parameter away — that is the whole trade.
 */
it('ranks by the interaction score when asked for it', function () {
    $recentButQuiet = listedPost($this->account, ['likes' => 1], now()->subDay()->toDateTimeString());
    $olderButStrong = listedPost($this->account, ['likes' => 50], now()->subDays(3)->toDateTimeString());

    $response = listPosts($this->space, $this->account, '?sort=interactions')->assertOk();

    expect($response->json('sort.key'))->toBe('interactions')
        ->and(collect($response->json('data'))->pluck('post_id')->all())
        ->toBe([$olderButStrong->id, $recentButQuiet->id]);
});

it('sorts by a declared metric in both directions', function () {
    $few = listedPost($this->account, ['views' => 10, 'likes' => 90]);
    $many = listedPost($this->account, ['views' => 900, 'likes' => 1]);

    $desc = listPosts($this->space, $this->account, '?sort=views')->assertOk();
    $asc = listPosts($this->space, $this->account, '?sort=views&dir=asc')->assertOk();

    expect($desc->json('sort.key'))->toBe('views')
        ->and(collect($desc->json('data'))->pluck('post_id')->all())->toBe([$many->id, $few->id])
        ->and($asc->json('sort.direction'))->toBe('asc')
        ->and(collect($asc->json('data'))->pluck('post_id')->all())->toBe([$few->id, $many->id]);
});

it('breaks ties on publish time and then id, so paging never reshuffles', function () {
    $older = listedPost($this->account, ['likes' => 5], now()->subDays(3)->toDateTimeString());
    $first = listedPost($this->account, ['likes' => 5], now()->subDay()->toDateTimeString());
    $second = listedPost($this->account, ['likes' => 5], now()->subDay()->toDateTimeString());

    $ids = collect(listPosts($this->space, $this->account)->assertOk()->json('data'))
        ->pluck('post_id')
        ->all();

    expect($ids)->toBe([$second->id, $first->id, $older->id]);
});

it('pages truthfully and answers a page past the end with nothing', function () {
    collect(range(1, 3))->each(fn (int $likes) => listedPost($this->account, ['likes' => $likes]));

    $first = listPosts($this->space, $this->account, '?per_page=10&page=1')->assertOk();
    $second = listPosts($this->space, $this->account, '?per_page=10&page=2')->assertOk();

    expect($first->json('meta'))
        ->toBe(['current_page' => 1, 'last_page' => 1, 'per_page' => 10, 'total' => 3])
        ->and($first->json('data'))->toHaveCount(3)
        ->and($second->json('data'))->toBe([])
        ->and($second->json('meta'))
        ->toBe(['current_page' => 2, 'last_page' => 1, 'per_page' => 10, 'total' => 3]);
});

it('rejects a per_page outside the allowed band', function () {
    listPosts($this->space, $this->account, '?per_page=500')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
});

it('names the valid keys when a caller guesses a sort key', function () {
    $response = listPosts($this->space, $this->account, '?sort=engagement')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sort');

    expect($response->json('errors.sort.0'))
        ->toContain('published_at')
        ->toContain('interactions')
        ->toContain('views')
        ->toContain('shares');
});

it('serves a metric it cannot trust as null and marks its column unsortable', function () {
    listedPost($this->account, ['views' => 100, 'likes' => 10]);

    app(MetricHealthRecorder::class)->unavailable(
        $this->account,
        ['views'],
        MetricUnavailableReason::PermissionMissing,
    );

    $response = listPosts($this->space, $this->account, '?sort=views')->assertOk();

    $views = collect($response->json('columns'))->firstWhere('key', 'views');
    $option = collect($response->json('sort.options'))->firstWhere('key', 'views');

    expect($views['status'])->toBe(MetricStatus::Unavailable->value)
        ->and($views['reason'])->toBe(MetricUnavailableReason::PermissionMissing->value)
        ->and($option['sortable'])->toBeFalse()
        ->and($option['reason'])->toBe(MetricUnavailableReason::PermissionMissing->value)
        ->and($response->json('data.0.metrics.views.value'))->toBeNull()
        ->and($response->json('data.0.metrics.likes.value'))->toBe(10)
        ->and(collect($response->json('sort.options'))->firstWhere('key', 'likes')['sortable'])->toBeTrue();
});

it('nulls the interaction total when a component cannot be trusted', function () {
    listedPost($this->account, ['views' => 100, 'likes' => 10, 'replies' => 2]);

    app(MetricHealthRecorder::class)->unavailable(
        $this->account,
        ['likes'],
        MetricUnavailableReason::PermissionMissing,
    );

    $response = listPosts($this->space, $this->account)->assertOk();

    expect($response->json('data.0.interactions.total'))->toBeNull()
        ->and($response->json('data.0.interactions.components'))->toBeNull()
        ->and($response->json('data.0.interactions.status'))->toBe(MetricStatus::Unavailable->value)
        ->and(collect($response->json('sort.options'))->firstWhere('key', 'interactions')['sortable'])
        ->toBeFalse();
});

/**
 * Instagram is the one platform where the declared component list and the keys
 * the score can actually be built from differ: it publishes `total_interactions`
 * but falls back to likes + comments + saved + shares whenever a media type
 * comes back without it. Gating this table on the narrower list let it print a
 * score part-built from a metric Meta had refused, on the same screen as an
 * Interactions KPI that had already blanked itself over that metric.
 */
it('gates a row on every key its score can be built from, not just the declared ones', function () {
    $account = Account::factory()->instagram()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);

    listedPost($account, ['reach' => 500, 'likes' => 10, 'comments' => 5, 'shares' => 1]);

    app(MetricHealthRecorder::class)->unavailable(
        $account,
        ['saved'],
        MetricUnavailableReason::PermissionMissing,
    );

    $response = listPosts($this->space, $account)->assertOk();

    expect($response->json('data.0.interactions.total'))->toBeNull()
        ->and($response->json('data.0.interactions.status'))->toBe(MetricStatus::Unavailable->value)
        ->and(collect($response->json('sort.options'))->firstWhere('key', 'interactions')['sortable'])
        ->toBeFalse();
});

it('does not fabricate zeros for an account that has never collected', function () {
    $account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => null,
        'disconnected_at' => now(),
    ]);

    listedPost($account, ['views' => 100, 'likes' => 10]);

    $response = listPosts($this->space, $account)->assertOk();

    expect($response->json('collection.state'))->toBe(CollectionState::Disconnected->value)
        ->and($response->json('data.0.metrics.views.value'))->toBeNull()
        ->and($response->json('data.0.metrics.likes.value'))->toBeNull()
        ->and($response->json('data.0.interactions.total'))->toBeNull()
        ->and($response->json('meta.total'))->toBe(1);
});

it('serves an account whose platform has no driver rather than failing', function () {
    $account = Account::factory()->for($this->space)->create(['social' => 'myspace']);

    listedPost($account, ['views' => 100]);

    $response = listPosts($this->space, $account)->assertOk();

    expect($response->json('collection.state'))->toBe(CollectionState::Unsupported->value)
        ->and($response->json('columns'))->toBe([])
        ->and($response->json('data'))->toBe([])
        ->and($response->json('meta.total'))->toBe(0)
        ->and(collect($response->json('sort.options'))->pluck('key')->all())
        ->toBe(['published_at', 'interactions']);
});

it('leaves out posts published outside the range', function () {
    $inside = listedPost($this->account, ['likes' => 1], now()->subDays(2)->toDateTimeString());
    listedPost($this->account, ['likes' => 9], now()->subDays(40)->toDateTimeString());

    $from = now()->subDays(7)->toDateString();
    $to = now()->toDateString();

    $response = listPosts($this->space, $this->account, "?from={$from}&to={$to}")->assertOk();

    expect(collect($response->json('data'))->pluck('post_id')->all())->toBe([$inside->id])
        ->and($response->json('meta.total'))->toBe(1)
        ->and($response->json('range.from'))->toBe($from);
});

it('is closed to a user who is not in the space', function () {
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$this->account->id}/analytics/posts")
        ->assertForbidden();
});

it('rejects an unauthenticated caller', function () {
    $this->getJson("/api/spaces/{$this->space->id}/accounts/{$this->account->id}/analytics/posts")
        ->assertUnauthorized();
});

it('does not list posts for an account belonging to another space', function () {
    $foreign = Account::factory()->threads()->create(['analytics_fetched_at' => now()]);

    listPosts($this->space, $foreign)->assertNotFound();
});
