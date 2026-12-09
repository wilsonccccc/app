<?php

use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Analytics\ListAccountPostsTool;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\Analytics\Reporting\AccountReport;
use Laravel\Mcp\Server\Testing\TestResponse;

/**
 * The MCP surface over PostList.
 *
 * The list itself is tested against the service; what is guarded here is the
 * MCP-specific half — the argument contract, the space and account checks MCP
 * has to make by hand because it has no route-model binding, and the fact that
 * an agent can reach a ranking at all now that the report no longer carries a
 * top-posts block.
 */
beforeEach(function () {
    $this->space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Europe/Rome']))->create();
    $this->account = Account::factory()->threads()->for($this->space)->create([
        'display_name' => 'Alpha Threads',
        'analytics_fetched_at' => now(),
    ]);
});

function publishForPostsTool(Account $account, array $analytics, int $daysAgo = 1): Post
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
 * The tool answers with a JSON document in a text block, which is what an agent
 * reads. Decoding it back is the only way to assert on order and on page
 * boundaries, neither of which a substring match can see.
 *
 * @return array<string, mixed>
 */
function postsToolPayload(TestResponse $response): array
{
    $text = (fn (): array => $this->content())->call($response);

    return json_decode($text[0], true)['data'];
}

function callPostsTool(User $user, array $arguments): TestResponse
{
    return SocialMediaServer::actingAs($user)->tool(ListAccountPostsTool::class, $arguments);
}

it('lists the range posts with the account own metric columns', function () {
    $older = publishForPostsTool($this->account, ['views' => 50, 'likes' => 5], daysAgo: 3);
    $newer = publishForPostsTool($this->account, ['views' => 10, 'likes' => 1], daysAgo: 1);

    $response = callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
    ])->assertOk();

    $payload = postsToolPayload($response);

    expect($payload['contract'])->toBe(AccountReport::CONTRACT)
        ->and($payload['account']['id'])->toBe($this->account->id)
        ->and($payload['range']['timezone'])->toBe('Europe/Rome')
        ->and(array_column($payload['columns'], 'key'))
        ->toBe(['views', 'likes', 'replies', 'reposts', 'quotes', 'shares'])
        ->and($payload['sort']['key'])->toBe('published_at')
        ->and($payload['sort']['direction'])->toBe('desc')
        ->and(array_column($payload['sort']['options'], 'key'))->toContain('interactions')
        ->and($payload['meta'])->toMatchArray([
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => 20,
            'total' => 2,
        ])
        ->and(array_column($payload['data'], 'post_id'))->toBe([$newer->id, $older->id])
        ->and($payload['data'][0]['metrics']['views']['value'])->toBe(10);
});

it('sorts by any metric the account declares, in either direction', function () {
    $quiet = publishForPostsTool($this->account, ['views' => 900, 'likes' => 1], daysAgo: 2);
    $liked = publishForPostsTool($this->account, ['views' => 10, 'likes' => 40], daysAgo: 4);

    $response = callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'sort' => 'likes',
    ])->assertOk();

    $payload = postsToolPayload($response);

    expect($payload['sort']['key'])->toBe('likes')
        ->and(array_column($payload['data'], 'post_id'))->toBe([$liked->id, $quiet->id]);

    $ascending = postsToolPayload(callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'sort' => 'likes',
        'dir' => 'asc',
    ])->assertOk());

    expect($ascending['sort']['direction'])->toBe('asc')
        ->and(array_column($ascending['data'], 'post_id'))->toBe([$quiet->id, $liked->id]);
});

it('pages through the range and stays truthful past the end', function () {
    foreach (range(1, 12) as $index) {
        publishForPostsTool($this->account, ['views' => $index, 'likes' => $index], daysAgo: 1);
    }

    $second = postsToolPayload(callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'per_page' => 10,
        'page' => 2,
    ])->assertOk());

    expect($second['meta'])->toMatchArray([
        'current_page' => 2,
        'last_page' => 2,
        'per_page' => 10,
        'total' => 12,
    ])->and($second['data'])->toHaveCount(2);

    $past = postsToolPayload(callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'per_page' => 10,
        'page' => 5,
    ])->assertOk());

    expect($past['data'])->toBe([])
        ->and($past['meta']['total'])->toBe(12)
        ->and($past['meta']['last_page'])->toBe(2);
});

it('honours the requested range in the space timezone', function () {
    publishForPostsTool($this->account, ['views' => 5], daysAgo: 20);

    $from = now()->subDays(29)->toDateString();
    $to = now()->toDateString();

    $payload = postsToolPayload(callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'from' => $from,
        'to' => $to,
    ])->assertOk());

    expect($payload['range']['from'])->toBe($from)
        ->and($payload['range']['to'])->toBe($to)
        ->and($payload['range']['timezone'])->toBe('Europe/Rome')
        ->and($payload['meta']['total'])->toBe(1);
});

it('names the sortable keys when asked for one this account does not have', function () {
    callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'sort' => 'saves',
    ])->assertHasErrors(['Unknown sort key [saves].']);
});

it('rejects arguments outside the contract', function () {
    callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'dir' => 'sideways',
    ])->assertHasErrors(['The dir parameter must be asc or desc.']);

    callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'per_page' => 500,
    ])->assertHasErrors(['The per_page parameter must be between 10 and 100.']);

    callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
        'page' => 0,
    ])->assertHasErrors(['The page parameter must be 1 or higher.']);
});

it('errors when listing posts for another user space', function () {
    $stranger = User::factory()->create();

    callPostsTool($stranger, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
    ])->assertHasErrors(['You do not have access to this space.']);
});

it('errors when the account belongs to another space', function () {
    $foreign = Account::factory()->threads()->create(['analytics_fetched_at' => now()]);

    callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $foreign->id,
    ])->assertHasErrors(['Account does not belong to this space.']);
});

it('errors when the space is soft-deleted', function () {
    $this->space->delete();

    callPostsTool($this->space->user, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
    ])->assertHasErrors(['Space not found.']);
});

it('errors without an account id', function () {
    callPostsTool($this->space->user, ['space_id' => $this->space->id])
        ->assertHasErrors(['account id']);
});

it('lets a read-only member list posts', function () {
    $member = User::factory()->create();
    $this->space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    publishForPostsTool($this->account, ['views' => 40, 'likes' => 4]);

    $payload = postsToolPayload(callPostsTool($member, [
        'space_id' => $this->space->id,
        'account_id' => $this->account->id,
    ])->assertOk());

    expect($payload['meta']['total'])->toBe(1);
});
