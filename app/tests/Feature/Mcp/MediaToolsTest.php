<?php

use App\Enums\MediaUploadSessionStatus;
use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Media\GetUploadTool;
use App\Mcp\Tools\Media\RequestUploadTool;
use App\Models\MediaUploadSession;
use App\Models\User;

it('creates a pending upload session and returns a token plus url', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(RequestUploadTool::class, [])
        ->assertOk()
        ->assertSee('"token":"');

    $session = MediaUploadSession::query()->first();

    expect($session)->not->toBeNull()
        ->and($session->user_id)->toBe($user->id)
        ->and($session->status)->toBe(MediaUploadSessionStatus::Pending)
        ->and($session->items)->toBe([]);
});

it('returns the items of a session for the owner', function () {
    $user = User::factory()->create();
    $session = MediaUploadSession::factory()->for($user)->completed()->create([
        'items' => [
            ['url' => 'https://s3.test/uploads/'.$user->id.'/a.jpg', 'type' => 'image'],
            ['url' => 'https://s3.test/uploads/'.$user->id.'/b.mp4', 'type' => 'video'],
        ],
    ]);

    SocialMediaServer::actingAs($user)
        ->tool(GetUploadTool::class, ['token' => $session->id])
        ->assertOk()
        ->assertSee('"status":"completed"')
        ->assertSee('"type":"image"')
        ->assertSee('"type":"video"');
});

it('errors when fetching a session that belongs to another user', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $session = MediaUploadSession::factory()->for($owner)->create();

    SocialMediaServer::actingAs($other)
        ->tool(GetUploadTool::class, ['token' => $session->id])
        ->assertHasErrors(['Upload session not found.']);
});

it('errors when fetching an unknown token', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(GetUploadTool::class, ['token' => '01HZZZZZZZZZZZZZZZZZZZZZZZ'])
        ->assertHasErrors(['Upload session not found.']);
});

it('errors when the token is missing', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(GetUploadTool::class, [])
        ->assertHasErrors(['token']);
});
