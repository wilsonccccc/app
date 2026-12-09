<?php

use App\Models\User;

function runBackfillPrimaryApiKeys(): void
{
    (require base_path('database/migrations/2026_08_21_170000_backfill_primary_api_keys.php'))->up();
}

/**
 * The settings screen reads the key rather than minting it, so every account
 * that predates the key has to be given one here — otherwise it lands on the
 * no-key state and has to reveal its way out.
 */
it('mints a key for every account that has none', function () {
    // createQuietly: no model events, so nothing has provisioned a key.
    $without = User::factory()->count(3)->createQuietly();

    expect($without->every(fn (User $user) => $user->primaryApiToken() === null))->toBeTrue();

    runBackfillPrimaryApiKeys();

    foreach ($without as $user) {
        expect($user->refresh()->primaryApiToken())->not->toBeNull();
    }
});

it('leaves an account that already has a key alone', function () {
    $user = User::factory()->create();
    $existing = $user->primaryApiToken();

    runBackfillPrimaryApiKeys();

    expect($user->refresh()->primaryApiToken()->id)->toBe($existing->id)
        ->and($user->tokens()->where('is_primary', true)->count())->toBe(1);
});

/** Re-running a data migration must not mint a second key for anyone. */
it('is safe to run twice', function () {
    $user = User::factory()->createQuietly();

    runBackfillPrimaryApiKeys();
    runBackfillPrimaryApiKeys();

    expect($user->refresh()->tokens()->where('is_primary', true)->count())->toBe(1);
});

it('leaves hand-made tokens untouched', function () {
    $user = User::factory()->createQuietly();
    $user->createToken('CI');

    runBackfillPrimaryApiKeys();

    expect($user->refresh()->tokens()->where('is_primary', false)->count())->toBe(1)
        ->and($user->tokens()->where('is_primary', true)->count())->toBe(1);
});
