<?php

use App\Enums\Analytics\CollectionState;
use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Analytics\GetAccountAnalyticsTool;
use App\Mcp\Tools\Analytics\ListAccountAnalyticsTool;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\Analytics\Reporting\AccountReport;

/**
 * The MCP surface over AccountReport.
 *
 * The tools hand back exactly what the REST resources emit, so what these tests
 * guard is the MCP-specific half: the argument contract, and the space and
 * account checks MCP has to make by hand because it has no route-model binding.
 */
beforeEach(function () {
    $this->space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Europe/Rome']))->create();
    $this->account = Account::factory()->threads()->for($this->space)->create([
        'display_name' => 'Alpha Threads',
        'analytics_fetched_at' => now(),
    ]);
});

function publishForAnalyticsTool(Account $account, array $analytics): Post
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
    publishForAnalyticsTool($this->account, ['views' => 100, 'likes' => 10]);

    Account::factory()->pinterest()->for($this->space)->create([
        'display_name' => 'Zzz Pinterest',
        'analytics_fetched_at' => null,
    ]);

    SocialMediaServer::actingAs($this->space->user)
        ->tool(ListAccountAnalyticsTool::class, ['space_id' => $this->space->id])
        ->assertOk()
        ->assertSee('"display_name":"Alpha Threads"')
        ->assertSee('"display_name":"Zzz Pinterest"')
        ->assertSee('"state":"'.CollectionState::Ok->value.'"')
        ->assertSee('"state":"'.CollectionState::NeverCollected->value.'"')
        ->assertSee('"headline_metric":"views"')
        ->assertSee('"posts_in_range":1')
        ->assertSee('"posts_in_range":0')
        ->assertDontSee('"contract"')
        ->assertDontSee('"series"');
});

it('serves the full report for one account', function () {
    publishForAnalyticsTool($this->account, ['views' => 100, 'likes' => 10, 'replies' => 2]);

    SocialMediaServer::actingAs($this->space->user)
        ->tool(GetAccountAnalyticsTool::class, [
            'space_id' => $this->space->id,
            'account_id' => $this->account->id,
        ])
        ->assertOk()
        ->assertSee('"contract":"'.AccountReport::CONTRACT.'"')
        ->assertSee('"display_name":"Alpha Threads"')
        ->assertSee('"timezone":"Europe\/Rome"')
        ->assertSee('"headline_metric":"views"')
        ->assertSee('"key":"views","label"')
        ->assertSee('"definition"')
        ->assertSee('"audience"');
});

it('honours the requested range in the space timezone', function () {
    $from = now()->subDays(29)->toDateString();
    $to = now()->toDateString();

    SocialMediaServer::actingAs($this->space->user)
        ->tool(GetAccountAnalyticsTool::class, [
            'space_id' => $this->space->id,
            'account_id' => $this->account->id,
            'from' => $from,
            'to' => $to,
        ])
        ->assertOk()
        ->assertSee('"from":"'.$from.'"')
        ->assertSee('"to":"'.$to.'"')
        ->assertSee('"days":30')
        ->assertSee('"timezone":"Europe\/Rome"');
});

it('errors when reading analytics for another user space', function () {
    $stranger = User::factory()->create();

    SocialMediaServer::actingAs($stranger)
        ->tool(ListAccountAnalyticsTool::class, ['space_id' => $this->space->id])
        ->assertHasErrors(['You do not have access to this space.']);

    SocialMediaServer::actingAs($stranger)
        ->tool(GetAccountAnalyticsTool::class, [
            'space_id' => $this->space->id,
            'account_id' => $this->account->id,
        ])
        ->assertHasErrors(['You do not have access to this space.']);
});

it('errors when the space is soft-deleted', function () {
    $this->space->delete();

    SocialMediaServer::actingAs($this->space->user)
        ->tool(ListAccountAnalyticsTool::class, ['space_id' => $this->space->id])
        ->assertHasErrors(['Space not found.']);

    SocialMediaServer::actingAs($this->space->user)
        ->tool(GetAccountAnalyticsTool::class, [
            'space_id' => $this->space->id,
            'account_id' => $this->account->id,
        ])
        ->assertHasErrors(['Space not found.']);
});

it('errors when the account belongs to another space', function () {
    $foreign = Account::factory()->threads()->create(['analytics_fetched_at' => now()]);

    SocialMediaServer::actingAs($this->space->user)
        ->tool(GetAccountAnalyticsTool::class, [
            'space_id' => $this->space->id,
            'account_id' => $foreign->id,
        ])
        ->assertHasErrors(['Account does not belong to this space.']);
});

it('errors when the account does not exist', function () {
    SocialMediaServer::actingAs($this->space->user)
        ->tool(GetAccountAnalyticsTool::class, [
            'space_id' => $this->space->id,
            'account_id' => 999999,
        ])
        ->assertHasErrors(['Account not found.']);
});

it('errors without a space id', function () {
    SocialMediaServer::actingAs($this->space->user)
        ->tool(ListAccountAnalyticsTool::class, [])
        ->assertHasErrors(['space id']);
});

it('errors without an account id', function () {
    SocialMediaServer::actingAs($this->space->user)
        ->tool(GetAccountAnalyticsTool::class, ['space_id' => $this->space->id])
        ->assertHasErrors(['account id']);
});

it('errors on a from argument that is not a date', function () {
    SocialMediaServer::actingAs($this->space->user)
        ->tool(ListAccountAnalyticsTool::class, [
            'space_id' => $this->space->id,
            'from' => 'yesterday-ish',
        ])
        ->assertHasErrors(['The from parameter must be a date, for example 2026-07-01.']);
});

it('lets a read-only member read analytics', function () {
    $member = User::factory()->create();
    $this->space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    publishForAnalyticsTool($this->account, ['views' => 40]);

    SocialMediaServer::actingAs($member)
        ->tool(ListAccountAnalyticsTool::class, ['space_id' => $this->space->id])
        ->assertOk()
        ->assertSee('"posts_in_range":1');

    SocialMediaServer::actingAs($member)
        ->tool(GetAccountAnalyticsTool::class, [
            'space_id' => $this->space->id,
            'account_id' => $this->account->id,
        ])
        ->assertOk()
        ->assertSee('"contract":"'.AccountReport::CONTRACT.'"');
});

it('serves an account whose platform has no driver rather than failing', function () {
    $account = Account::factory()->for($this->space)->create([
        'social' => 'myspace',
        'display_name' => 'Driverless',
    ]);

    SocialMediaServer::actingAs($this->space->user)
        ->tool(GetAccountAnalyticsTool::class, [
            'space_id' => $this->space->id,
            'account_id' => $account->id,
        ])
        ->assertOk()
        ->assertSee('"state":"'.CollectionState::Unsupported->value.'"')
        ->assertSee('"metrics":[]')
        ->assertSee('"series":null')
        ->assertSee('"supported":false');
});
