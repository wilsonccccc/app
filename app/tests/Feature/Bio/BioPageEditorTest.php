<?php

use App\Models\BioPage;
use App\Models\Space;
use App\Models\User;

beforeEach(function () {
    $user = User::factory()->create();
    $this->space = Space::factory()->for($user)->create();
});

it('creates a bio page for a space', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio", [
            'slug' => 'my-brand',
            'title' => 'My Brand',
            'description' => 'A short description',
            'theme' => 'minimal',
        ])
        ->assertCreated()
        ->assertJsonFragment(['slug' => 'my-brand', 'theme' => 'minimal']);

    $this->assertDatabaseHas('bio_pages', [
        'space_id' => $this->space->id,
        'slug' => 'my-brand',
    ]);
});

it('rejects duplicate slugs', function () {
    BioPage::factory()->create(['slug' => 'taken-slug']);

    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio", [
            'slug' => 'taken-slug',
            'theme' => 'minimal',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);
});

it('rejects invalid slug formats', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio", [
            'slug' => 'UPPERCASE',
            'theme' => 'minimal',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);
});

it('rejects slugs with special characters', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio", [
            'slug' => 'hello world!',
            'theme' => 'minimal',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);
});

it('rejects invalid themes', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio", [
            'slug' => 'valid-slug',
            'theme' => 'invalid-theme',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['theme']);
});

it('seeds settings from the theme preset on create', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio", [
            'slug' => 'preset-seed',
            'theme' => 'neon',
        ])
        ->assertCreated()
        ->assertJsonPath('data.settings.colors.bg', '#050a08')
        ->assertJsonPath('data.settings.font', 'space-mono');
});

it('copies the theme preset into settings when the theme changes', function () {
    BioPage::factory()->for($this->space)->create([
        'theme' => 'minimal',
        'settings' => [
            'colors' => ['bg' => '#123456', 'text' => '#ffffff', 'btn_bg' => '#654321', 'btn_text' => '#ffffff', 'btn_border' => null],
            'btn_radius' => 'pill',
            'font' => 'montserrat',
        ],
    ]);

    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio", ['theme' => 'classic'])
        ->assertSuccessful()
        ->assertJsonPath('data.settings.colors.bg', '#f8f7f4')
        ->assertJsonPath('data.settings.font', 'libre-baskerville')
        ->assertJsonPath('data.settings.btn_radius', 'sharp');
});

it('updates appearance settings', function () {
    BioPage::factory()->for($this->space)->create();

    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio", [
            'settings' => [
                'colors' => ['bg' => '#112233', 'text' => '#445566', 'btn_bg' => '#778899', 'btn_text' => '#aabbcc', 'btn_border' => '#ddeeff'],
                'btn_radius' => 'pill',
                'font' => 'oswald',
            ],
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.settings.colors.bg', '#112233')
        ->assertJsonPath('data.settings.colors.btn_border', '#ddeeff')
        ->assertJsonPath('data.settings.btn_radius', 'pill')
        ->assertJsonPath('data.settings.font', 'oswald');
});

it('rejects invalid setting colors', function () {
    BioPage::factory()->for($this->space)->create();

    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio", [
            'settings' => [
                'colors' => ['bg' => 'red', 'text' => '#445566', 'btn_bg' => '#778899', 'btn_text' => '#aabbcc', 'btn_border' => null],
                'btn_radius' => 'pill',
                'font' => 'oswald',
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['settings.colors.bg']);
});

it('rejects unknown fonts and button shapes', function () {
    BioPage::factory()->for($this->space)->create();

    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio", [
            'settings' => [
                'colors' => ['bg' => '#112233', 'text' => '#445566', 'btn_bg' => '#778899', 'btn_text' => '#aabbcc', 'btn_border' => null],
                'btn_radius' => 'oval',
                'font' => 'comic-sans',
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['settings.btn_radius', 'settings.font']);
});

it('updates bio page settings', function () {
    BioPage::factory()->for($this->space)->create(['slug' => 'original']);

    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio", [
            'slug' => 'updated',
            'title' => 'New Title',
            'theme' => 'bold',
        ])
        ->assertSuccessful()
        ->assertJsonFragment(['slug' => 'updated', 'theme' => 'bold']);
});

it('updates slug ignoring current page uniqueness', function () {
    BioPage::factory()->for($this->space)->create(['slug' => 'keep-same']);

    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio", [
            'slug' => 'keep-same',
        ])
        ->assertSuccessful();
});

it('toggles bio page enabled status', function () {
    BioPage::factory()->for($this->space)->disabled()->create();

    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio", [
            'is_enabled' => true,
        ])
        ->assertSuccessful()
        ->assertJsonFragment(['is_enabled' => true]);
});

it('prevents other users from updating bio page', function () {
    BioPage::factory()->for($this->space)->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->putJson("/api/spaces/{$this->space->id}/bio", [
            'title' => 'Hacked',
        ])
        ->assertForbidden();
});

it('shows the bio page', function () {
    BioPage::factory()->for($this->space)->create(['slug' => 'test']);

    $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/bio")
        ->assertSuccessful()
        ->assertJsonFragment(['slug' => 'test']);
});

it('returns empty when no bio page exists', function () {
    $response = $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/bio")
        ->assertSuccessful();

    expect($response->json('id'))->toBeNull();
});

it('returns 404 when updating without bio page', function () {
    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio", [
            'title' => 'Test',
        ])
        ->assertNotFound();
});

it('returns 404 when uploading avatar without bio page', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/avatar", [
            'file' => \Illuminate\Http\UploadedFile::fake()->image('avatar.jpg'),
        ])
        ->assertNotFound();
});
