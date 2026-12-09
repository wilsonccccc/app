<?php

use App\Enums\Analytics\CollectionState;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\Analytics\Reporting\AccountReport;

/**
 * The REST surface over AccountReport.
 *
 * The index is the discovery call an agent makes first, so what it has to get
 * right is that every account keeps its own row and its own collection state —
 * a paused or disconnected account is visible rather than quietly folded into
 * a total. The show endpoint is the same report the page renders.
 */
beforeEach(function () {
    $this->space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Europe/Rome']))->create();
    $this->account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);
});

function publishForReport(Account $account, array $analytics): Post
{
    return Post::factory()
        ->for($account->space->user)
        ->for($account)
        ->published()
        ->create([
            'published_at' => now()->subDay(),
            'analytics' => $analytics,
        ]);
}

it('lists one summary row per account without merging them', function () {
    publishForReport($this->account, ['views' => 100, 'likes' => 10]);

    $other = Account::factory()->pinterest()->for($this->space)->create([
        'display_name' => 'Zzz last alphabetically',
        'analytics_fetched_at' => null,
    ]);

    $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/analytics")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.account.id', $this->account->id)
        ->assertJsonPath('data.0.collection.state', CollectionState::Ok->value)
        ->assertJsonPath('data.0.headline_metric', 'views')
        ->assertJsonPath('data.0.coverage.posts_in_range', 1)
        ->assertJsonPath('data.1.account.id', $other->id)
        ->assertJsonPath('data.1.collection.state', CollectionState::NeverCollected->value)
        ->assertJsonStructure(['data' => [['account', 'collection', 'headline_metric', 'totals', 'interactions', 'rates', 'coverage']]]);
});

it('serves the full report for one account', function () {
    publishForReport($this->account, ['views' => 100, 'likes' => 10, 'replies' => 2]);

    $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$this->account->id}/analytics")
        ->assertOk()
        ->assertJsonPath('data.contract', AccountReport::CONTRACT)
        ->assertJsonPath('data.account.id', $this->account->id)
        ->assertJsonPath('data.range.timezone', 'Europe/Rome')
        ->assertJsonPath('data.headline_metric', 'views')
        ->assertJsonPath('data.totals.0.key', 'views')
        ->assertJsonPath('data.totals.0.value', 100)
        ->assertJsonPath('data.interactions.value', 12)
        ->assertJsonCount(7, 'data.metrics')
        ->assertJsonStructure(['data' => [
            'contract', 'account', 'range', 'basis', 'collection', 'coverage', 'metrics',
            'headline_metric', 'totals', 'interactions', 'rates', 'series', 'audience',
        ]]);
});

it('honours the requested range in the space timezone', function () {
    $from = now()->subDays(29)->toDateString();
    $to = now()->toDateString();

    $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$this->account->id}/analytics?from={$from}&to={$to}")
        ->assertOk()
        ->assertJsonPath('data.range.from', $from)
        ->assertJsonPath('data.range.to', $to)
        ->assertJsonPath('data.range.days', 30)
        ->assertJsonPath('data.range.timezone', 'Europe/Rome');
});

it('forbids a user who is not in the space', function () {
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->getJson("/api/spaces/{$this->space->id}/analytics")
        ->assertForbidden();

    $this->actingAs($stranger)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$this->account->id}/analytics")
        ->assertForbidden();
});

it('rejects an unauthenticated caller', function () {
    $this->getJson("/api/spaces/{$this->space->id}/analytics")->assertUnauthorized();

    $this->getJson("/api/spaces/{$this->space->id}/accounts/{$this->account->id}/analytics")
        ->assertUnauthorized();
});

it('does not report an account belonging to another space', function () {
    $foreign = Account::factory()->threads()->create(['analytics_fetched_at' => now()]);

    $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$foreign->id}/analytics")
        ->assertNotFound();
});

it('lets a read-only member read analytics', function () {
    $member = User::factory()->create();
    $this->space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    publishForReport($this->account, ['views' => 40]);

    $this->actingAs($member)
        ->getJson("/api/spaces/{$this->space->id}/analytics")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($member)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$this->account->id}/analytics")
        ->assertOk()
        ->assertJsonPath('data.account.id', $this->account->id);
});

it('reports a paused platform with its catalogue intact', function () {
    config()->set('analytics.disabled_socials', ['x']);

    $x = Account::factory()->x()->for($this->space)->create(['analytics_fetched_at' => now()]);
    publishForReport($x, ['impressions' => 100, 'likes' => 4]);

    $response = $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$x->id}/analytics")
        ->assertOk();

    expect($response->json('data.collection.state'))->toBe(CollectionState::Paused->value)
        ->and($response->json('data.collection.reason'))->toBe('social_disabled')
        ->and($response->json('data.metrics'))->not->toBeEmpty();

    $summary = collect($this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/analytics")
        ->assertOk()
        ->json('data'))
        ->firstWhere('account.id', $x->id);

    expect($summary['collection']['state'])->toBe(CollectionState::Paused->value);
});

it('serves an account whose platform has no driver rather than failing', function () {
    $account = Account::factory()->for($this->space)->create(['social' => 'myspace']);

    $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$account->id}/analytics")
        ->assertOk()
        ->assertJsonPath('data.collection.state', CollectionState::Unsupported->value)
        ->assertJsonPath('data.metrics', [])
        ->assertJsonPath('data.series', null)
        ->assertJsonPath('data.audience.supported', false);
});

it('rejects a from parameter that is not a date', function () {
    $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/analytics?from=yesterday-ish")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('from');
});
