<?php

use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\PingTool;
use App\Models\User;

it('responds to the ping tool when authenticated', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(PingTool::class)
        ->assertOk()
        ->assertSee('pong');
});
