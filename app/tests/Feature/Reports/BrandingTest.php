<?php

use App\Models\Organization;
use App\Models\Space;
use App\Models\User;
use App\Support\Branding;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;

it('falls back to the organization name when nothing is branded', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Social']);
    $space = Space::factory()->for($organization)->create();

    $branding = $space->effectiveBranding();

    expect($branding->name)->toBe('Acme Social');
    expect($branding->logo)->toBeNull();
    expect($branding->accent)->toBe(Branding::DEFAULT_ACCENT);
    expect($branding->hideZilfu)->toBeFalse();
});

it('wears the organization brand in every space it owns', function () {
    $organization = Organization::factory()->create([
        'name' => 'Acme Social',
        'branding' => ['logo' => 'logos/acme.png', 'accent' => '#ff0000', 'hide_zilfu' => true],
    ]);

    $first = Space::factory()->for($organization)->create();
    $second = Space::factory()->for($organization)->create();

    expect($first->effectiveBranding()->logo)->toBe('logos/acme.png');
    expect($second->effectiveBranding()->accent)->toBe('#ff0000');
    expect($second->effectiveBranding()->hideZilfu)->toBeTrue();
});

/**
 * The name is a column and the brand is a jsonb blob, but one form posts both
 * — the split is storage, not something the page should make the reader think
 * about.
 */
it('saves the name and the brand in one request', function () {
    $user = User::factory()->create();
    Space::factory()->for($user)->for($user->currentOrganization())->create();

    $this->actingAs($user)
        ->put('/settings/organization', [
            'name' => 'Acme Social',
            'accent' => '#123456',
            'footer' => 'Hi',
            'hide_zilfu' => true,
        ])
        ->assertRedirect();

    $organization = $user->currentOrganization()->fresh();

    expect($organization->name)->toBe('Acme Social');
    expect($organization->branding['accent'])->toBe('#123456');
    expect($organization->branding['footer'])->toBe('Hi');
    expect($organization->branding['hide_zilfu'])->toBeTrue();
    /* The name stays in its column; a copy in the blob would be a second
       authority on what the organization is called. */
    expect($organization->branding)->not->toHaveKey('name');
});

it('keeps a logo the form did not post', function () {
    $user = User::factory()->create();
    $user->currentOrganization()->update(['branding' => ['logo' => 'logos/acme.png']]);

    $this->actingAs($user)
        ->put('/settings/organization', ['name' => 'Acme Social', 'accent' => '#123456'])
        ->assertRedirect();

    expect($user->currentOrganization()->fresh()->branding['logo'])->toBe('logos/acme.png');
});

/**
 * PNG, because the shared ImageOptimizer encodes to JPEG and JPEG has no alpha
 * channel — running a logo through it composites the transparent background
 * onto black and leaves a rectangle in the corner of every client report.
 *
 * The aspect ratio is kept: the square boxes that display it crop with
 * `object-fit: cover`, so cropping here as well would discard pixels twice.
 */
it('stores the logo as a png, bounded but not cropped', function () {
    Storage::fake('s3');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/settings/organization/logo', [
            'file' => UploadedFile::fake()->image('wordmark.png', 900, 300),
        ])
        ->assertRedirect();

    $path = $user->currentOrganization()->fresh()->branding['logo'];

    expect($path)->toEndWith('.png');

    $image = Image::read(Storage::disk('s3')->get($path));

    expect($image->width())->toBe(512);
    expect($image->height())->toBe(171);
});

it('refuses to blank the organization name', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put('/settings/organization', ['name' => ''])
        ->assertSessionHasErrors('name');
});

it('rejects an accent that is not a hex colour', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put('/settings/organization', ['name' => 'Acme', 'accent' => 'blue'])
        ->assertSessionHasErrors('accent');
});

/**
 * The switcher used to print the owner's plan here, which is owner-only, so a
 * member read a workspace name over a blank line. Whose workspace it is is not
 * billing information, so it goes to everyone in the space.
 */
it('shares the organization name with members, not just the owner', function () {
    $owner = User::factory()->create();
    $organization = $owner->currentOrganization();
    $organization->update(['name' => 'Harbour & Co']);

    $space = Space::factory()->for($owner)->for($organization)->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    foreach ([$owner, $member] as $viewer) {
        $this->actingAs($viewer)
            ->withCookie('space_id', (string) $space->id)
            ->get('/analytics')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('organization.name', 'Harbour & Co'));
    }
});

/**
 * A page prop shadows a shared one. The brand page used to return an
 * {id, name} object under `organization`, which is the key the sidebar's
 * switcher reads as a plain string — so opening this page fed an object into a
 * `<span>` and the whole app went to the error boundary.
 */
it('does not shadow the shared organization prop with an object', function () {
    $user = User::factory()->create();
    $user->currentOrganization()->update(['name' => 'Harbour & Co']);
    Space::factory()->for($user)->for($user->currentOrganization())->create();

    $this->actingAs($user)
        ->get('/settings/organization')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/organization')
            ->where('organization.name', 'Harbour & Co')
            ->where('branding.name', 'Harbour & Co')
        );
});
