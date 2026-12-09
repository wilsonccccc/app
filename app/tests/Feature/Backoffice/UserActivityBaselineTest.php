<?php

use App\Models\User;
use Illuminate\Support\Carbon;

test('the rollout baseline lets existing users age into inactivity filters', function () {
    $this->travelTo(Carbon::parse('2026-09-27 12:00:00'));
    $legacy = User::factory()->create();
    $updatedAt = $legacy->updated_at;

    (require database_path('migrations/2026_09_27_134343_backfill_last_activity_at_for_existing_users.php'))->up();

    expect($legacy->fresh()->last_activity_at?->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($legacy->fresh()->updated_at)->toEqual($updatedAt);

    $this->travel(91)->days();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/backoffice/users?activity=inactive')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.id', $legacy->id)
        );
});

test('the rollout backfill preserves an existing activity stamp', function () {
    $lastActivity = now()->subDays(3);
    $user = User::factory()->create(['last_activity_at' => $lastActivity]);

    (require database_path('migrations/2026_09_27_134343_backfill_last_activity_at_for_existing_users.php'))->up();

    expect($user->fresh()->last_activity_at?->toDateTimeString())
        ->toBe($lastActivity->toDateTimeString());
});
