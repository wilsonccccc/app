<?php

use App\Mcp\Servers\SocialMediaServer;
use App\Mcp\Tools\Slots\CreateSlotsTool;
use App\Mcp\Tools\Slots\DeleteSlotTool;
use App\Mcp\Tools\Slots\ListSlotsTool;
use App\Models\Slot;
use App\Models\Space;
use App\Models\User;

it('lists slots for the owner space ordered by day and time', function () {
    $space = Space::factory()->create();
    Slot::factory()->for($space)->create(['day_of_week' => 3, 'time' => '12:00']);
    Slot::factory()->for($space)->create(['day_of_week' => 1, 'time' => '09:00']);
    Slot::factory()->for($space)->create(['day_of_week' => 1, 'time' => '08:00']);

    SocialMediaServer::actingAs($space->user)
        ->tool(ListSlotsTool::class, ['space_id' => $space->id])
        ->assertOk()
        ->assertSee('"day_of_week":1,"time":"08:00"')
        ->assertSee('"day_of_week":1,"time":"09:00"')
        ->assertSee('"day_of_week":3,"time":"12:00"');
});

it('errors when listing slots for another user space', function () {
    $space = Space::factory()->create();
    $otherUser = User::factory()->create();

    SocialMediaServer::actingAs($otherUser)
        ->tool(ListSlotsTool::class, ['space_id' => $space->id])
        ->assertHasErrors(['You do not have access to this space.']);
});

it('errors when listing slots for a missing space', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(ListSlotsTool::class, ['space_id' => 999999])
        ->assertHasErrors(['Space not found.']);
});

it('errors when listing slots for a soft-deleted space', function () {
    $space = Space::factory()->create();
    $space->delete();

    SocialMediaServer::actingAs($space->user)
        ->tool(ListSlotsTool::class, ['space_id' => $space->id])
        ->assertHasErrors(['Space not found.']);
});

it('errors when listing slots without a space id', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(ListSlotsTool::class, [])
        ->assertHasErrors(['space id']);
});

it('creates a slot for a single day', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(CreateSlotsTool::class, [
            'space_id' => $space->id,
            'days_of_week' => [1],
            'time' => '09:00',
        ])
        ->assertOk()
        ->assertSee('"day_of_week":1,"time":"09:00"');

    $this->assertDatabaseHas('slots', [
        'space_id' => $space->id,
        'day_of_week' => 1,
        'time' => '09:00',
    ]);
});

it('creates slots for multiple days at once', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(CreateSlotsTool::class, [
            'space_id' => $space->id,
            'days_of_week' => [1, 3, 5],
            'time' => '09:00',
        ])
        ->assertOk()
        ->assertSee('"day_of_week":1,"time":"09:00"')
        ->assertSee('"day_of_week":3,"time":"09:00"')
        ->assertSee('"day_of_week":5,"time":"09:00"');

    foreach ([1, 3, 5] as $day) {
        $this->assertDatabaseHas('slots', [
            'space_id' => $space->id,
            'day_of_week' => $day,
            'time' => '09:00',
        ]);
    }
});

it('silently dedupes existing day and time pairs when creating slots', function () {
    $space = Space::factory()->create();
    Slot::factory()->for($space)->create(['day_of_week' => 1, 'time' => '09:00']);

    SocialMediaServer::actingAs($space->user)
        ->tool(CreateSlotsTool::class, [
            'space_id' => $space->id,
            'days_of_week' => [1, 2],
            'time' => '09:00',
        ])
        ->assertOk()
        ->assertSee('"day_of_week":1,"time":"09:00"')
        ->assertSee('"day_of_week":2,"time":"09:00"');

    $this->assertDatabaseCount('slots', 2);
});

it('rejects day_of_week outside 1-7 when creating slots', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(CreateSlotsTool::class, [
            'space_id' => $space->id,
            'days_of_week' => [8],
            'time' => '09:00',
        ])
        ->assertHasErrors(['between 1 and 7']);
});

it('rejects malformed time when creating slots', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(CreateSlotsTool::class, [
            'space_id' => $space->id,
            'days_of_week' => [1],
            'time' => '9:00:00',
        ])
        ->assertHasErrors(['time']);
});

it('rejects out-of-range time when creating slots', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(CreateSlotsTool::class, [
            'space_id' => $space->id,
            'days_of_week' => [1],
            'time' => '25:00',
        ])
        ->assertHasErrors(['time']);
});

it('errors when creating slots for another user space', function () {
    $space = Space::factory()->create();
    $otherUser = User::factory()->create();

    SocialMediaServer::actingAs($otherUser)
        ->tool(CreateSlotsTool::class, [
            'space_id' => $space->id,
            'days_of_week' => [1],
            'time' => '09:00',
        ])
        ->assertHasErrors(['You do not have access to this space.']);

    $this->assertDatabaseCount('slots', 0);
});

it('errors when creating slots without a space id', function () {
    $user = User::factory()->create();

    SocialMediaServer::actingAs($user)
        ->tool(CreateSlotsTool::class, [
            'days_of_week' => [1],
            'time' => '09:00',
        ])
        ->assertHasErrors(['space id']);
});

it('deletes a slot owned by the space', function () {
    $space = Space::factory()->create();
    $slot = Slot::factory()->for($space)->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(DeleteSlotTool::class, [
            'space_id' => $space->id,
            'slot_id' => $slot->id,
        ])
        ->assertOk()
        ->assertSee('Slot deleted.');

    $this->assertDatabaseMissing('slots', ['id' => $slot->id]);
});

it('errors when deleting a slot that belongs to a different space', function () {
    $space = Space::factory()->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    $foreignSlot = Slot::factory()->for($otherSpace)->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(DeleteSlotTool::class, [
            'space_id' => $space->id,
            'slot_id' => $foreignSlot->id,
        ])
        ->assertHasErrors(['Slot not found in this space.']);

    $this->assertDatabaseHas('slots', ['id' => $foreignSlot->id]);
});

it('errors when deleting a slot in another user space', function () {
    $space = Space::factory()->create();
    $slot = Slot::factory()->for($space)->create();
    $otherUser = User::factory()->create();

    SocialMediaServer::actingAs($otherUser)
        ->tool(DeleteSlotTool::class, [
            'space_id' => $space->id,
            'slot_id' => $slot->id,
        ])
        ->assertHasErrors(['You do not have access to this space.']);

    $this->assertDatabaseHas('slots', ['id' => $slot->id]);
});

it('errors when deleting a slot id that does not exist in the space', function () {
    $space = Space::factory()->create();

    SocialMediaServer::actingAs($space->user)
        ->tool(DeleteSlotTool::class, [
            'space_id' => $space->id,
            'slot_id' => 999999,
        ])
        ->assertHasErrors(['Slot not found in this space.']);
});
