<?php

use App\Models\Space;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

function tourUser(bool $onboarded = true, ?array $metadata = null): User
{
    $user = User::factory()->when(! $onboarded, fn ($factory) => $factory->unonboarded())->create([
        'metadata' => $metadata,
    ]);

    Space::factory()->for($user)->create(['organization_id' => $user->currentOrganization()->id]);

    return $user;
}

it('owes the tour to a new user', function () {
    $this->actingAs(tourUser())
        ->get('/posts')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('product_tour', true));
});

it('does not owe the tour once it has been closed', function () {
    $this->actingAs(tourUser(metadata: ['tour_seen_at' => now()->toISOString()]))
        ->get('/posts')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('product_tour', false));
});

it('does not owe the tour to a user who has not onboarded', function () {
    expect(tourUser(onboarded: false)->needsProductTour())->toBeFalse();
});

it('stamps the tour as seen and records how far it got', function (bool $completed, string $event) {
    $user = tourUser(metadata: ['other_flag' => 'kept']);

    $this->actingAs($user)
        ->from('/analytics')
        ->post('/tour/seen', ['completed' => $completed, 'step' => 3, 'steps' => 6])
        ->assertRedirect('/analytics');

    $user->refresh();

    expect($user->metadata['tour_seen_at'])->toBeString()
        ->and($user->metadata['other_flag'])->toBe('kept')
        ->and($user->needsProductTour())->toBeFalse();

    $events = session('ph_events', []);

    expect($events)->toHaveCount(1)
        ->and($events[0]['name'])->toBe($event)
        ->and($events[0]['properties'])->toBe(['step' => 3, 'steps' => 6]);
})->with([
    'finished' => [true, 'product_tour_completed'],
    'skipped' => [false, 'product_tour_skipped'],
]);

it('keeps the first stamp and stays quiet when closed twice', function () {
    $seen = now()->subDay()->toISOString();
    $user = tourUser(metadata: ['tour_seen_at' => $seen]);

    $this->actingAs($user)
        ->from('/posts')
        ->post('/tour/seen', ['completed' => true, 'step' => 6, 'steps' => 6]);

    expect($user->refresh()->metadata['tour_seen_at'])->toBe($seen)
        ->and(session('ph_events', []))->toBeEmpty();
});

it('rejects a close without its progress', function () {
    $user = tourUser();

    $this->actingAs($user)
        ->from('/posts')
        ->post('/tour/seen', [])
        ->assertSessionHasErrors(['completed', 'step', 'steps']);

    expect($user->refresh()->needsProductTour())->toBeTrue();
});

it('marks existing users as having seen the tour when it ships', function () {
    $existing = tourUser(metadata: ['guide_seen_at' => '2026-08-23T00:00:00.000000Z']);
    $notOnboarded = tourUser(onboarded: false);

    $migration = require database_path('migrations/2026_11_27_120000_mark_product_tour_seen_for_existing_users.php');
    $migration->up();

    expect($existing->refresh()->needsProductTour())->toBeFalse()
        ->and($existing->metadata['guide_seen_at'])->toBe('2026-08-23T00:00:00.000000Z')
        ->and($notOnboarded->refresh()->metadata['tour_seen_at'] ?? null)->toBeNull();
});
