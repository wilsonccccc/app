<?php

use App\Enums\OrganizationRole;
use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\Post;
use App\Models\Slot;
use App\Models\Space;
use App\Models\User;

it('lists slots for a space', function () {
    $space = Space::factory()->create();
    $records = Slot::factory()->count(3)->for($space)->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    Slot::factory()->for($otherSpace)->create();

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/slots")
        ->assertSuccessful();

    expect($response->json('data.*.id'))->toEqualCanonicalizing($records->modelKeys());
});

it('returns 403 for another user space', function () {
    $space = Space::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->getJson("/api/spaces/{$space->id}/slots")
        ->assertForbidden();
});

it('creates a slot', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/slots", [
            'days_of_week' => [1],
            'time' => '09:00',
        ])
        ->assertCreated()
        ->assertJsonFragment(['day_of_week' => 1, 'time' => '09:00']);

    $this->assertDatabaseHas('slots', [
        'space_id' => $space->id,
        'day_of_week' => 1,
        'time' => '09:00',
    ]);
});

it('creates slots for multiple days at once', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/slots", [
            'days_of_week' => [1, 3, 5],
            'time' => '09:00',
        ])
        ->assertCreated()
        ->assertJsonCount(3, 'data');

    foreach ([1, 3, 5] as $day) {
        $this->assertDatabaseHas('slots', [
            'space_id' => $space->id,
            'day_of_week' => $day,
            'time' => '09:00',
        ]);
    }
});

it('skips duplicate day+time per space', function () {
    $space = Space::factory()->create();
    Slot::factory()->for($space)->create(['day_of_week' => 1, 'time' => '09:00']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/slots", [
            'days_of_week' => [1, 2],
            'time' => '09:00',
        ])
        ->assertCreated()
        ->assertJsonCount(2, 'data');

    $this->assertDatabaseCount('slots', 2);
});

it('rejects invalid day', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/slots", [
            'days_of_week' => [8],
            'time' => '09:00',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['days_of_week.0']);
});

it('rejects invalid time format', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/slots", [
            'days_of_week' => [1],
            'time' => '9:00:00',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['time']);
});

it('deletes a slot', function () {
    $space = Space::factory()->create();
    $slot = Slot::factory()->for($space)->create();

    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}/slots/{$slot->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('slots', ['id' => $slot->id]);
});

it('lets managers manage posting times and keeps creators out', function () {
    $space = Space::factory()->create();
    $manager = User::factory()->create();
    $creator = User::factory()->create();
    $space->members()->attach($manager->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
    ]);
    $space->members()->attach($creator->id, [
        'permissions' => OrganizationRole::Creator->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($manager)
        ->postJson("/api/spaces/{$space->id}/slots", [
            'days_of_week' => [2],
            'time' => '10:30',
        ])
        ->assertCreated();

    $this->actingAs($manager)
        ->getJson("/api/spaces/{$space->id}/slots")
        ->assertSuccessful();

    $this->actingAs($creator)
        ->getJson("/api/spaces/{$space->id}/slots")
        ->assertForbidden();
});

it('cannot delete a slot through another managed space', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $otherSpace = Space::factory()->for($user)->create();
    $foreignSlot = Slot::factory()->for($otherSpace)->create();

    $this->actingAs($user)
        ->deleteJson("/api/spaces/{$space->id}/slots/{$foreignSlot->id}")
        ->assertNotFound();

    $this->assertDatabaseHas('slots', ['id' => $foreignSlot->id]);
});

it('returns available slots', function () {
    $space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'UTC']))->create();
    Account::factory()->for($space)->create();

    $now = now();
    $dayOfWeek = (int) $now->copy()->addDay()->format('N');
    Slot::factory()->for($space)->create([
        'day_of_week' => $dayOfWeek,
        'time' => '10:00',
    ]);

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/queue")
        ->assertSuccessful()
        ->assertJsonStructure(['data' => [['datetime', 'timestamp_ms', 'label']]]);
});

it('excludes occupied slots from available', function () {
    $space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'UTC']))->create();
    $account = Account::factory()->for($space)->create();

    $tomorrow = now()->addDay()->startOfDay()->setTime(10, 0);
    $dayOfWeek = (int) $tomorrow->format('N');

    Slot::factory()->for($space)->create([
        'day_of_week' => $dayOfWeek,
        'time' => '10:00',
    ]);

    Post::factory()->for($space->user)->for($account)->create([
        'status' => PostStatus::Scheduled,
        'scheduled_at' => $tomorrow,
    ]);

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/queue")
        ->assertSuccessful();

    $available = $response->json('data');
    $occupiedTimestamp = $tomorrow->getTimestampMs();
    $availableTimestamps = array_column($available, 'timestamp_ms');

    expect($availableTimestamps)->not->toContain($occupiedTimestamp);
});

it('returns slots for all days of the week without skipping any', function () {
    $this->travelTo(Carbon\Carbon::parse('2026-04-06 12:00:00', 'UTC')); // Monday noon

    $space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'UTC']))->create();
    Account::factory()->for($space)->create();

    foreach (range(1, 7) as $day) {
        Slot::factory()->for($space)->create([
            'day_of_week' => $day,
            'time' => '20:30',
        ]);
    }

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/queue")
        ->assertSuccessful();

    $available = $response->json('data');

    $days = collect($available)->map(
        fn ($item) => Carbon\Carbon::parse($item['datetime'])->setTimezone('UTC')->format('N')
    )->unique()->sort()->values();

    expect($days->count())->toBe(7);
});

it('projects far enough ahead to fill 9 slots for a single weekly slot', function () {
    $this->travelTo(Carbon\Carbon::parse('2026-04-06 12:00:00', 'UTC')); // Monday noon

    $space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'UTC']))->create();
    Account::factory()->for($space)->create();

    Slot::factory()->for($space)->create([
        'day_of_week' => 2, // Tuesday
        'time' => '10:00',
    ]);

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/queue")
        ->assertSuccessful()
        ->assertJsonCount(9, 'data');
});

it('returns empty when no slots defined', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/queue")
        ->assertSuccessful()
        ->assertJsonCount(0, 'data');
});
