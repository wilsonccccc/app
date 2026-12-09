<?php

use App\Models\BioBlock;
use App\Models\BioPage;
use App\Models\Space;
use App\Models\User;

beforeEach(function () {
    $user = User::factory()->create();
    $this->space = Space::factory()->for($user)->create();
    $this->bioPage = BioPage::factory()->for($this->space)->create();
});

it('writes sort_order to match the given block order', function () {
    $blockA = BioBlock::factory()->link('A', 'https://a.com')->for($this->bioPage)->create(['sort_order' => 0]);
    $blockB = BioBlock::factory()->link('B', 'https://b.com')->for($this->bioPage)->create(['sort_order' => 1]);
    $blockC = BioBlock::factory()->link('C', 'https://c.com')->for($this->bioPage)->create(['sort_order' => 2]);

    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks/reorder", [
            'blocks' => [$blockC->id, $blockA->id, $blockB->id],
        ])
        ->assertSuccessful();

    expect($blockC->fresh()->sort_order)->toBe(0);
    expect($blockA->fresh()->sort_order)->toBe(1);
    expect($blockB->fresh()->sort_order)->toBe(2);
});

it('ignores ids that belong to another bio page', function () {
    $otherPage = BioPage::factory()->for(Space::factory()->for(User::factory())->create())->create();
    $foreign = BioBlock::factory()->link('X', 'https://x.com')->for($otherPage)->create(['sort_order' => 5]);

    $blockA = BioBlock::factory()->link('A', 'https://a.com')->for($this->bioPage)->create(['sort_order' => 0]);
    $blockB = BioBlock::factory()->link('B', 'https://b.com')->for($this->bioPage)->create(['sort_order' => 1]);

    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks/reorder", [
            'blocks' => [$blockB->id, $foreign->id, $blockA->id],
        ])
        ->assertSuccessful();

    expect($blockB->fresh()->sort_order)->toBe(0);
    expect($blockA->fresh()->sort_order)->toBe(2);
    expect($foreign->fresh()->sort_order)->toBe(5);
});

it('leaves blocks omitted from the list untouched', function () {
    $social = BioBlock::factory()->socialIcons()->for($this->bioPage)->create(['sort_order' => 0]);
    $blockA = BioBlock::factory()->link('A', 'https://a.com')->for($this->bioPage)->create(['sort_order' => 1]);
    $blockB = BioBlock::factory()->link('B', 'https://b.com')->for($this->bioPage)->create(['sort_order' => 2]);

    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks/reorder", [
            'blocks' => [$blockB->id, $blockA->id],
        ])
        ->assertSuccessful();

    expect($blockB->fresh()->sort_order)->toBe(0);
    expect($blockA->fresh()->sort_order)->toBe(1);
    expect($social->fresh()->sort_order)->toBe(0);
});

it('rejects a missing blocks list', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks/reorder", [])
        ->assertUnprocessable();
});

it('rejects a non-array blocks payload', function () {
    $this->actingAs($this->space->user)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks/reorder", [
            'blocks' => 'nope',
        ])
        ->assertUnprocessable();
});

it('forbids reordering for non-members', function () {
    $stranger = User::factory()->create();
    $block = BioBlock::factory()->link('A', 'https://a.com')->for($this->bioPage)->create();

    $this->actingAs($stranger)
        ->postJson("/api/spaces/{$this->space->id}/bio/blocks/reorder", [
            'blocks' => [$block->id],
        ])
        ->assertForbidden();
});
