<?php

use App\Models\Slot;
use App\Models\Space;

it('creates slot via web', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->post("/spaces/{$space->id}/slots", [
            'days_of_week' => [3],
            'time' => '14:00',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('slots', [
        'space_id' => $space->id,
        'day_of_week' => 3,
        'time' => '14:00',
    ]);
});

it('deletes slot via web', function () {
    $space = Space::factory()->create();
    $slot = Slot::factory()->for($space)->create();

    $this->actingAs($space->user)
        ->delete("/spaces/{$space->id}/slots/{$slot->id}")
        ->assertRedirect();

    $this->assertDatabaseMissing('slots', ['id' => $slot->id]);
});
