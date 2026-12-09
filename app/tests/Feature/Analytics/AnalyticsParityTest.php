<?php

use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Analytics\GetAccountAnalyticsTool;
use App\Mcp\Tools\Analytics\ListAccountPostsTool;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;

/**
 * The page, the API and MCP all read AccountReport and PostList, so the
 * guarantee worth pinning is not that each surface is individually correct but
 * that they cannot disagree. The old stack computed its numbers in three places
 * and drifted; if anyone reintroduces a per-surface transform, this test fails.
 */
beforeEach(function () {
    $this->space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Europe/Rome']))->create();
    $this->account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);

    $this->from = now($this->space->timezone)->subDays(6)->toDateString();
    $this->to = now($this->space->timezone)->toDateString();
});

function parityPost(Account $account, array $analytics, int $daysAgo = 1): Post
{
    return Post::factory()
        ->for($account->space->user)
        ->for($account)
        ->published()
        ->create([
            'published_at' => now()->subDays($daysAgo),
            'analytics' => $analytics,
        ]);
}

/**
 * A deferred prop is only resolved on the follow-up partial reload, so the
 * payload the page actually renders has to be read out of that reload rather
 * than off the initial response.
 *
 * @return array<string, mixed>
 */
function parityPageProp(Space $space, string $prop, string $query): array
{
    $payload = null;

    test()->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/analytics?'.$query)
        ->assertOk()
        ->assertInertia(function ($page) use (&$payload, $prop) {
            $page->component('analytics')->loadDeferredProps(function ($reload) use (&$payload, $prop) {
                $payload = $reload->toArray()['props'][$prop];
            });
        });

    return $payload;
}

/**
 * The tool answers with a JSON document in a text block; decoding it is the
 * only way to compare it key for key against the other two surfaces.
 *
 * @return array<string, mixed>
 */
function parityToolPayload(User $user, string $tool, array $arguments): array
{
    $response = SocialMediaServer::actingAs($user)->tool($tool, $arguments)->assertOk();

    $text = (fn (): array => $this->content())->call($response);

    return json_decode($text[0], true)['data'];
}

it('serves the page, the api and mcp the identical report', function () {
    parityPost($this->account, ['views' => 100, 'likes' => 10, 'replies' => 2]);
    parityPost($this->account, ['views' => 50, 'likes' => 5], daysAgo: 9);

    $this->account->snapshots()->create([
        'date' => now()->startOfDay(),
        'metrics' => ['followers' => 250],
    ]);

    $page = parityPageProp(
        $this->space,
        'report',
        "account_id={$this->account->id}&from={$this->from}&to={$this->to}",
    );

    $api = $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$this->account->id}/analytics?from={$this->from}&to={$this->to}")
        ->assertOk()
        ->json('data');

    $mcp = parityToolPayload($this->space->user, GetAccountAnalyticsTool::class, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'from' => $this->from,
        'to' => $this->to,
    ]);

    expect($page)->not->toBeNull()
        ->and($api)->toEqual($page)
        ->and($mcp)->toEqual($page);
});

/**
 * The post list is the reason all three surfaces were built on one service: a
 * ranking an agent reads over MCP and a ranking the reader sees on the page are
 * the same claim about the same posts, so they have to be the same rows in the
 * same order with the same nulls.
 */
it('serves the page, the api and mcp the identical post list', function () {
    $quiet = parityPost($this->account, ['views' => 900, 'likes' => 1], daysAgo: 2);
    $liked = parityPost($this->account, ['views' => 10, 'likes' => 40], daysAgo: 4);

    $query = "account_id={$this->account->id}&from={$this->from}&to={$this->to}&sort=likes&dir=desc&page=1";

    $page = parityPageProp($this->space, 'posts', $query);

    $api = $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$this->account->id}/analytics/posts?from={$this->from}&to={$this->to}&sort=likes&dir=desc&page=1")
        ->assertOk()
        ->json();

    $mcp = parityToolPayload($this->space->user, ListAccountPostsTool::class, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'from' => $this->from,
        'to' => $this->to,
        'sort' => 'likes',
        'dir' => 'desc',
        'page' => 1,
    ]);

    expect($page)->not->toBeNull()
        ->and(array_column($page['data'], 'post_id'))->toBe([$liked->id, $quiet->id])
        ->and($api)->toEqual($page)
        ->and($mcp)->toEqual($page);
});

/**
 * Health gating is the figure most likely to be re-derived per surface, because
 * it is the one a surface is tempted to "fix" with a coalesced zero. All three
 * must null the same cells for the same reason.
 */
it('agrees across surfaces about a page of posts it cannot fully trust', function () {
    $account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => null,
        'disconnected_at' => now(),
    ]);

    parityPost($account, ['views' => 100, 'likes' => 10]);

    $page = parityPageProp($this->space, 'posts', "account_id={$account->id}&from={$this->from}&to={$this->to}");

    $api = $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/accounts/{$account->id}/analytics/posts?from={$this->from}&to={$this->to}")
        ->assertOk()
        ->json();

    $mcp = parityToolPayload($this->space->user, ListAccountPostsTool::class, [
        'space_id' => $this->space->id,
        'account_id' => $account->id,
        'from' => $this->from,
        'to' => $this->to,
    ]);

    expect($page['data'][0]['interactions']['total'])->toBeNull()
        ->and($page['data'][0]['metrics']['views']['value'])->toBeNull()
        ->and($api)->toEqual($page)
        ->and($mcp)->toEqual($page);
});
