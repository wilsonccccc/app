<?php

use App\Models\Space;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Inertia\Testing\AssertableInertia;

function devToolsUser(): User
{
    $user = User::factory()->create([
        'metadata' => ['tour_seen_at' => now()->toISOString(), 'other_flag' => 'kept'],
    ]);

    Space::factory()->for($user)->create(['organization_id' => $user->currentOrganization()->id]);

    return $user;
}

it('owes the tour again when reset locally', function () {
    app()->detectEnvironment(fn () => 'local');
    $user = devToolsUser();

    // Laravel only waives CSRF under the testing environment, which this left.
    $this->withoutMiddleware(ValidateCsrfToken::class)
        ->actingAs($user)
        ->from('/analytics')
        ->post('/dev/product-tour/reset')
        ->assertRedirect('/analytics');

    $user->refresh();

    expect($user->needsProductTour())->toBeTrue()
        ->and($user->metadata['other_flag'])->toBe('kept');
});

it('offers the dev tools locally', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->actingAs(devToolsUser())
        ->get('/posts')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('dev_tools', true));
});

it('has no dev tools anywhere but local', function () {
    $user = devToolsUser();

    $this->actingAs($user)
        ->get('/posts')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('dev_tools', false));

    $this->actingAs($user)
        ->post('/dev/product-tour/reset')
        ->assertNotFound();

    expect($user->refresh()->needsProductTour())->toBeFalse();
});
