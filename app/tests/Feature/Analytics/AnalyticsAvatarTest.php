<?php

use App\Models\Account;
use App\Models\Space;
use Illuminate\Support\Facades\Storage;

it('streams an account avatar from the current space', function () {
    Storage::fake('s3');
    Storage::disk('s3')->put('images/account-avatar.jpg', 'avatar-bytes');

    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create([
        'avatar' => 'images/account-avatar.jpg',
    ]);

    $response = $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get(route('analytics.avatar', ['account' => $account->id]));

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    expect($response->headers->get('Cache-Control'))
        ->toContain('private')
        ->toContain('max-age=3600')
        ->and($response->streamedContent())->toBe('avatar-bytes');
});

it('does not expose an avatar from another space', function () {
    Storage::fake('s3');
    Storage::disk('s3')->put('images/private-avatar.jpg', 'private-avatar');

    $space = Space::factory()->create();
    $otherSpace = Space::factory()->create();
    $account = Account::factory()->threads()->for($otherSpace)->create([
        'avatar' => 'images/private-avatar.jpg',
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get(route('analytics.avatar', ['account' => $account->id]))
        ->assertNotFound();
});

it('returns not found when the account has no stored avatar', function () {
    Storage::fake('s3');

    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create([
        'avatar' => null,
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get(route('analytics.avatar', ['account' => $account->id]))
        ->assertNotFound();
});
