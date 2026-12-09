<?php

use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Accounts\ListAccountsTool;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;

it('lists accounts for the owner space ordered by display name', function () {
    $space = Space::factory()->create();
    Account::factory()->for($space)->create(['display_name' => 'Charlie', 'handler' => 'charlie']);
    Account::factory()->for($space)->create(['display_name' => 'Alice', 'handler' => 'alice']);
    Account::factory()->for($space)->create(['display_name' => 'Bob', 'handler' => 'bob']);

    SocialMediaServer::actingAs($space->user)
        ->tool(ListAccountsTool::class, ['space_id' => $space->id])
        ->assertOk()
        ->assertSee('"display_name":"Alice","handler":"alice"')
        ->assertSee('"display_name":"Bob","handler":"bob"')
        ->assertSee('"display_name":"Charlie","handler":"charlie"');
});

it('returns an empty data array when the space has no accounts', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(ListAccountsTool::class, ['space_id' => $space->id])
        ->assertOk()
        ->assertSee('"data":[]');
});

it('only returns accounts for the requested space', function () {
    $space = Space::factory()->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    Account::factory()->for($space)->create(['display_name' => 'In Space']);
    Account::factory()->for($otherSpace)->create(['display_name' => 'Out Of Space']);

    SocialMediaServer::actingAs($space->user)
        ->tool(ListAccountsTool::class, ['space_id' => $space->id])
        ->assertOk()
        ->assertSee('"display_name":"In Space"')
        ->assertDontSee('Out Of Space');
});

it('errors when listing accounts for another user space', function () {
    $space = Space::factory()->create();
    $otherUser = User::factory()->create();

    SocialMediaServer::actingAs($otherUser)
        ->tool(ListAccountsTool::class, ['space_id' => $space->id])
        ->assertHasErrors(['You do not have access to this space.']);
});

it('errors when listing accounts for a missing space', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(ListAccountsTool::class, ['space_id' => 999999])
        ->assertHasErrors(['Space not found.']);
});

it('errors when listing accounts for a soft-deleted space', function () {
    $space = Space::factory()->create();
    $space->delete();

    SocialMediaServer::actingAs($space->user)
        ->tool(ListAccountsTool::class, ['space_id' => $space->id])
        ->assertHasErrors(['Space not found.']);
});

it('errors when listing accounts without a space id', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(ListAccountsTool::class, [])
        ->assertHasErrors(['space id']);
});
