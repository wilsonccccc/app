<?php

use App\Models\Account;
use App\Models\Space;

it('returns 404 because the activate route was removed', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->facebook()->create(['space_id' => $space->id]);

    $this->actingAs($space->user)
        ->patchJson("/spaces/{$space->id}/accounts/{$account->id}/activate")
        ->assertNotFound();
});
