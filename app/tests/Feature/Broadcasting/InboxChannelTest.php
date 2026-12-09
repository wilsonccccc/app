<?php

use App\Models\Space;
use App\Models\User;

function inboxAuthPayload(Space $space): array
{
    return [
        'channel_name' => "private-spaces.{$space->id}.inbox",
        'socket_id' => '123.456',
    ];
}

it('does not expose broadcast authorization to a space owner', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->post('/broadcasting/auth', inboxAuthPayload($space))
        ->assertNotFound();
});

it('does not expose broadcast authorization to a space member', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    $this->actingAs($member)
        ->post('/broadcasting/auth', inboxAuthPayload($space))
        ->assertNotFound();
});

it('does not expose broadcast authorization to an outsider', function () {
    $outsider = User::factory()->create();
    $space = Space::factory()->create();

    $this->actingAs($outsider)
        ->post('/broadcasting/auth', inboxAuthPayload($space))
        ->assertNotFound();
});

it('does not expose broadcast authorization to guests', function () {
    $space = Space::factory()->create();

    $this->post('/broadcasting/auth', inboxAuthPayload($space))
        ->assertNotFound();
});
