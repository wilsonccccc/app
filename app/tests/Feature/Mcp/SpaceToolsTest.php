<?php

use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Spaces\ListSpacesTool;
use App\Models\Space;
use App\Models\User;

it('lists the acting user spaces ordered by name', function () {
    $user = User::factory()->create();
    Space::factory()->for($user)->create(['name' => 'Zeta']);
    Space::factory()->for($user)->create(['name' => 'Alpha']);
    Space::factory()->for($user)->create(['name' => 'Mu']);

    SocialMediaServer::actingAs($user)
        ->tool(ListSpacesTool::class, [])
        ->assertOk()
        ->assertSee('"name":"Alpha"')
        ->assertSee('"name":"Mu"')
        ->assertSee('"name":"Zeta"');
});

it('excludes spaces owned by other users', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    Space::factory()->for($user)->create(['name' => 'Mine']);
    Space::factory()->for($other)->create(['name' => 'Not Mine']);

    SocialMediaServer::actingAs($user)
        ->tool(ListSpacesTool::class, [])
        ->assertOk()
        ->assertSee('"name":"Mine"')
        ->assertDontSee('Not Mine');
});

it('excludes soft-deleted spaces', function () {
    $user = User::factory()->create();
    Space::factory()->for($user)->create(['name' => 'Keep']);
    $trashed = Space::factory()->for($user)->create(['name' => 'Trash']);
    $trashed->delete();

    SocialMediaServer::actingAs($user)
        ->tool(ListSpacesTool::class, [])
        ->assertOk()
        ->assertSee('"name":"Keep"')
        ->assertDontSee('Trash');
});

it('returns an empty data array when the user has no spaces', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(ListSpacesTool::class, [])
        ->assertOk()
        ->assertSee('{"data":[]}');
});

it('includes timezone in the space payload', function () {
    $user = User::factory()->create();
    $user->currentOrganization()->update(['timezone' => 'Europe/Lisbon']);
    Space::factory()->for($user)->create(['name' => 'TZ']);

    SocialMediaServer::actingAs($user)
        ->tool(ListSpacesTool::class, [])
        ->assertOk()
        ->assertSee('"timezone":"Europe\/Lisbon"');
});
