<?php

use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\AccountParker;
use App\Services\AccountQuota;

/**
 * `accountsUsedFor()` counts a page of owners in one query for the backoffice,
 * joining `spaces` where `accountsUsed()` goes through the `hasManyThrough`.
 * These cover the two places that join could disagree with the relation: whose
 * accounts land in whose bucket, and what a soft-deleted space still costs.
 */
it('counts accounts per owner exactly as the single-owner reader does', function () {
    $quota = app(AccountQuota::class);

    $owner = User::factory()->create();
    $other = User::factory()->create();

    Account::factory()->count(2)->for(Space::factory()->for($owner))->create();
    Account::factory()->for(Space::factory()->for($owner))->create(['disconnected_at' => now()]);
    Account::factory()->for(Space::factory()->for($other))->create();

    $batched = $quota->accountsUsedFor([$owner->id, $other->id]);

    // A disconnected account still holds its slot, in both readers.
    expect($batched[$owner->id])->toBe($quota->accountsUsed($owner))
        ->and($batched[$owner->id])->toBe(3)
        ->and($batched[$other->id])->toBe($quota->accountsUsed($other))
        ->and($batched[$other->id])->toBe(1);
});

it('frees the slots of a soft-deleted space in both readers', function () {
    $quota = app(AccountQuota::class);

    $owner = User::factory()->create();
    Account::factory()->for(Space::factory()->for($owner))->create();

    $space = Space::factory()->for($owner)->create();
    Account::factory()->count(2)->for($space)->create();

    $space->delete();

    expect($quota->accountsUsed($owner))->toBe(1)
        ->and($quota->accountsUsedFor([$owner->id])[$owner->id])->toBe(1);
});

it('returns nothing for an empty set of owners', function () {
    expect(app(AccountQuota::class)->accountsUsedFor([]))->toBeEmpty();
});

/**
 * Parking brings a lapsed owner back inside their cap, and it must do that
 * without changing what they have used: a parked account still holds its slot,
 * exactly as a disconnected one does. Were it to free the slot, enforcement
 * would hand back a connect for every account it just switched off — the owner
 * could replace all three and the cap would mean nothing.
 */
it('still counts parked accounts against the cap', function () {
    $quota = app(AccountQuota::class);

    $owner = User::factory()->create();
    Account::factory()->count(5)->for(Space::factory()->for($owner))->create();

    // No subscription, so Free's cap of 2 keeps two and parks the other three.
    expect(app(AccountParker::class)->park($owner))->toBe(3);

    expect($quota->accountsUsed($owner))->toBe(5)
        ->and($quota->accountsUsedFor([$owner->id])[$owner->id])->toBe(5)
        ->and($quota->remainingConnectableAccounts($owner))->toBe(0)
        ->and($quota->canConnectAccount($owner))->toBeFalse()
        ->and($quota->requiresUpgradeToConnect($owner))->toBeTrue();
});
