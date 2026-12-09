<?php

use App\Enums\OrganizationRole;
use App\Models\BioBlock;
use App\Models\BioPage;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $user = User::factory()->create();
    $this->space = Space::factory()->for($user)->create();
    $this->bioPage = BioPage::factory()->for($this->space)->create();
});

it('lists blocks for a bio page', function () {
    BioBlock::factory()->count(3)->for($this->bioPage)->create();

    $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/bio/blocks")
        ->assertSuccessful()
        ->assertJsonCount(3, 'data');
});

it('creates a link block', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'link',
            'content' => ['label' => 'My Site', 'url' => 'https://example.com'],
        ])
        ->assertCreated()
        ->assertJsonFragment(['type' => 'link']);

    $this->assertDatabaseHas('bio_blocks', [
        'bio_page_id' => $this->bioPage->id,
        'type' => 'link',
    ]);
});

it('lets creators manage bio blocks and keeps approvers out', function () {
    $creator = User::factory()->create();
    $approver = User::factory()->create();
    $this->space->members()->attach($creator->id, [
        'permissions' => OrganizationRole::Creator->permissionValues(),
        'joined_at' => now(),
    ]);
    $this->space->members()->attach($approver->id, [
        'permissions' => OrganizationRole::Approver->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($creator)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'text',
            'content' => ['text' => 'Creator block'],
        ])
        ->assertCreated();

    $this->actingAs($approver)
        ->getJson("/api/spaces/{$this->space->id}/bio/blocks")
        ->assertForbidden();
});

it('creates a header block', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'header',
            'content' => ['text' => 'About Me', 'size' => 'h2'],
        ])
        ->assertCreated();
});

it('creates a text block', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'text',
            'content' => ['text' => 'Hello world'],
        ])
        ->assertCreated();
});

it('creates an image block', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'image',
            'content' => [
                'path' => "bio-blocks/{$this->space->id}/abc-123.jpg",
                'alt' => 'My product',
                'link_url' => 'https://example.com',
            ],
        ])
        ->assertCreated()
        ->assertJsonFragment(['type' => 'image']);
});

it('rejects image paths outside the space prefix', function () {
    $otherSpaceId = $this->space->id + 1;

    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'image',
            'content' => ['path' => "bio-blocks/{$otherSpaceId}/abc-123.jpg"],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content.path']);
});

it('uploads a bio block image', function () {
    Storage::fake('s3');

    $response = $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/image", [
            'file' => \Illuminate\Http\UploadedFile::fake()->image('photo.jpg', 800, 600),
        ])
        ->assertSuccessful()
        ->assertJsonStructure(['path', 'url']);

    expect($response->json('path'))->toStartWith("bio-blocks/{$this->space->id}/");
    Storage::disk('s3')->assertExists($response->json('path'));
});

it('deletes the image file when an image block is deleted', function () {
    Storage::fake('s3');

    $path = "bio-blocks/{$this->space->id}/abc-123.jpg";
    Storage::disk('s3')->put($path, 'fake-image');

    $block = BioBlock::factory()->image($path)->for($this->bioPage)->create();

    $this->actingAs($this->space->user)
        ->deleteJson("/api/spaces/{$this->space->id}/bio/blocks/{$block->id}")
        ->assertNoContent();

    Storage::disk('s3')->assertMissing($path);
});

it('deletes the old image file when an image block image is replaced', function () {
    Storage::fake('s3');

    $oldPath = "bio-blocks/{$this->space->id}/old-image.jpg";
    $newPath = "bio-blocks/{$this->space->id}/new-image.jpg";
    Storage::disk('s3')->put($oldPath, 'old');
    Storage::disk('s3')->put($newPath, 'new');

    $block = BioBlock::factory()->image($oldPath)->for($this->bioPage)->create();

    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio/blocks/{$block->id}", [
            'content' => ['path' => $newPath, 'alt' => null, 'link_url' => null],
        ])
        ->assertSuccessful();

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);
});

it('creates an embed block for a supported provider', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'embed',
            'content' => ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
        ])
        ->assertCreated()
        ->assertJsonFragment(['type' => 'embed'])
        ->assertJsonPath('data.embed.provider', 'youtube')
        ->assertJsonPath('data.embed.src', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
});

it('rejects embed urls from unsupported providers', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'embed',
            'content' => ['url' => 'https://example.com/video/123'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content.url']);
});

it('creates a social icons block', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'social_icons',
            'content' => ['links' => [['platform' => 'threads', 'url' => 'https://threads.net/@test', 'account_id' => null]]],
        ])
        ->assertCreated();
});

it('accepts an email social link as a mailto url', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'social_icons',
            'content' => ['links' => [['platform' => 'email', 'url' => 'mailto:hi@example.com', 'account_id' => null]]],
        ])
        ->assertCreated();
});

it('rejects a social link that is neither a url nor a mailto', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'social_icons',
            'content' => ['links' => [['platform' => 'email', 'url' => 'mailto:not-an-email', 'account_id' => null]]],
        ])
        ->assertJsonValidationErrors(['content.links.0.url']);
});

it('auto-increments sort order', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'link',
            'content' => ['label' => 'First', 'url' => 'https://a.com'],
        ]);

    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'link',
            'content' => ['label' => 'Second', 'url' => 'https://b.com'],
        ]);

    $blocks = $this->bioPage->blocks()->orderBy('sort_order')->get();
    expect($blocks[0]->sort_order)->toBe(0);
    expect($blocks[1]->sort_order)->toBe(1);
});

it('updates block content', function () {
    $block = BioBlock::factory()->link()->for($this->bioPage)->create();

    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio/blocks/{$block->id}", [
            'content' => ['label' => 'Updated', 'url' => 'https://new.com'],
        ])
        ->assertSuccessful();

    expect($block->fresh()->content['label'])->toBe('Updated');
});

it('toggles block visibility', function () {
    $block = BioBlock::factory()->for($this->bioPage)->create(['is_visible' => true]);

    $this->actingAs($this->space->user)
        ->putJson("/api/spaces/{$this->space->id}/bio/blocks/{$block->id}", [
            'is_visible' => false,
        ])
        ->assertSuccessful();

    expect($block->fresh()->is_visible)->toBeFalse();
});

it('deletes a block', function () {
    $block = BioBlock::factory()->for($this->bioPage)->create();

    $this->actingAs($this->space->user)
        ->deleteJson("/api/spaces/{$this->space->id}/bio/blocks/{$block->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('bio_blocks', ['id' => $block->id]);
});

it('returns blocks in sort order', function () {
    BioBlock::factory()->for($this->bioPage)->create(['sort_order' => 2, 'content' => ['label' => 'C', 'url' => 'https://c.com']]);
    BioBlock::factory()->for($this->bioPage)->create(['sort_order' => 0, 'content' => ['label' => 'A', 'url' => 'https://a.com']]);
    BioBlock::factory()->for($this->bioPage)->create(['sort_order' => 1, 'content' => ['label' => 'B', 'url' => 'https://b.com']]);

    $response = $this->actingAs($this->space->user)
        ->getJson("/api/spaces/{$this->space->id}/bio/blocks")
        ->assertSuccessful();

    $data = $response->json('data');
    expect($data[0]['sort_order'])->toBe(0);
    expect($data[1]['sort_order'])->toBe(1);
    expect($data[2]['sort_order'])->toBe(2);
});

it('rejects invalid block type', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'invalid',
            'content' => [],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['type']);
});

it('returns 404 when creating block without bio page', function () {
    $space = Space::factory()->for($this->space->user)->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/bio/blocks", [
            'type' => 'link',
            'content' => ['label' => 'Test', 'url' => 'https://example.com'],
        ])
        ->assertNotFound();
});

it('rejects link block with missing url', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'link',
            'content' => ['label' => 'My Site'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content.url']);
});

it('rejects link block with invalid url', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'link',
            'content' => ['label' => 'Evil', 'url' => 'javascript:alert(1)'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content.url']);
});

it('rejects header block with invalid size', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks", [
            'type' => 'header',
            'content' => ['text' => 'Title', 'size' => 'h6'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['content.size']);
});
