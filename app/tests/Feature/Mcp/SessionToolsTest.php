<?php

use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Session\GetSessionTool;
use App\Models\User;

it('returns the authenticated user id, name, and email', function () {
    $user = User::factory()->create([
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
    ]);

    SocialMediaServer::actingAs($user)
        ->tool(GetSessionTool::class, [])
        ->assertOk()
        ->assertSee('"id":'.$user->id)
        ->assertSee('"name":"Ada Lovelace"')
        ->assertSee('"email":"ada@example.test"');
});

it('scopes the session response to the acting user', function () {
    $user = User::factory()->create(['email' => 'first@example.test']);
    $other = User::factory()->create(['email' => 'second@example.test']);

    SocialMediaServer::actingAs($other)
        ->tool(GetSessionTool::class, [])
        ->assertOk()
        ->assertSee('"email":"second@example.test"');

    expect($user->email)->toBe('first@example.test');
});
