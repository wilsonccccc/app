<?php

use App\Enums\Plan;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\AccountParker;
use Illuminate\Support\Collection;

beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
    ]);
});

/**
 * Connect `$count` accounts to one owner and hand them back oldest first, so
 * `$accounts[0]` is always the row the parker is meant to hold on to longest.
 *
 * They are inserted newest first, which makes id order the exact reverse of age
 * order: "oldest first" then has to be read off `created_at`, and an
 * implementation that merely took them in the order they were stored could not
 * pass. The rows are also split across two spaces on purpose — the parker reads
 * ownership through `User::accounts()`, the `hasManyThrough` AccountQuota counts
 * by, so nothing here may pass only because every account shares one space.
 *
 * Named apart from PlanBillingTest's `distinctAccounts()` because Pest declares
 * test helpers at global scope: two files sharing a name collide the moment the
 * suite runs both, and borrowing that one would leave this file unable to run
 * alone.
 *
 * @return Collection<int, Account>
 */
function parkerAccounts(User $owner, int $count): Collection
{
    $spaces = Space::factory()->count(2)->for($owner)->create();

    return collect(range(1, $count))
        ->map(fn (int $n) => Account::factory()
            ->for($spaces[$n % 2])
            ->create(['created_at' => now()->subDays($n)]))
        ->reverse()
        ->values();
}

/**
 * Put the owner on `$plan`. Named apart from PlanBillingTest's
 * `fakeSubscribe()` for the same global-scope reason as above.
 *
 * The refresh is load-bearing: Cashier answers `onPaidPlan()` off the
 * `subscriptions` relation and caches it the first time anything asks, and
 * park() asks. Without dropping that cache the plan just bought is invisible to
 * the unpark() that follows, and every restore here would size itself to Free.
 */
function parkerSubscription(User $owner, Plan $plan): void
{
    $owner->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_test_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => $plan->priceId(),
        'quantity' => 1,
    ]);

    $owner->refresh();
}

/**
 * The ids of an owner's switched-on accounts, oldest first — the shape that
 * says both how many survived and which ones, in one assertion.
 *
 * @return array<int, int>
 */
function parkerActiveIds(User $owner): array
{
    return $owner->accounts()
        ->where('accounts.is_active', true)
        ->orderBy('accounts.created_at')
        ->orderBy('accounts.id')
        ->pluck('accounts.id')
        ->all();
}

it('keeps the oldest accounts the plan covers and parks the rest', function () {
    $owner = User::factory()->create(); // No subscription: Free's cap of 2.
    $accounts = parkerAccounts($owner, 5);

    expect(app(AccountParker::class)->park($owner))->toBe(3);

    // Not "three fewer are on" but "these exact two are": keeping the oldest is
    // the promise, and a count alone would pass on any three it picked.
    expect(parkerActiveIds($owner))->toBe($accounts->take(2)->pluck('id')->all());
});

/**
 * Both writes matter and they mean different things. `is_active = false` is
 * what actually removes the account from the composer and the bio page;
 * `quota_parked_at` is what says enforcement did it rather than the owner, and
 * it is the only thing unpark() will ever act on.
 */
it('stamps the accounts it parks and leaves the ones it keeps unmarked', function () {
    $owner = User::factory()->create();
    $accounts = parkerAccounts($owner, 5);

    app(AccountParker::class)->park($owner);

    foreach ($accounts->take(2) as $account) {
        $kept = $account->fresh();

        expect($kept->is_active)->toBeTrue()
            ->and($kept->quota_parked_at)->toBeNull();
    }

    foreach ($accounts->skip(2) as $account) {
        $parked = $account->fresh();

        expect($parked->is_active)->toBeFalse()
            ->and($parked->quota_parked_at)->not->toBeNull();
    }
});

/**
 * The trigger is a Stripe webhook, and Stripe redelivers. A second run has to
 * be free — and not just in its return value: re-stamping the rows it parked
 * the first time would move the date that says when the lapse took them.
 */
it('parks nothing on a second run', function () {
    $owner = User::factory()->create();
    parkerAccounts($owner, 5);
    $parker = app(AccountParker::class);

    expect($parker->park($owner))->toBe(3);

    $stamps = Account::query()
        ->whereNotNull('quota_parked_at')
        ->pluck('quota_parked_at', 'id')
        ->map(fn ($at) => $at->toIso8601String());

    $this->travel(1)->days();

    expect($parker->park($owner))->toBe(0)
        ->and(Account::query()->whereNotNull('quota_parked_at')->count())->toBe(3)
        ->and(Account::query()
            ->whereNotNull('quota_parked_at')
            ->pluck('quota_parked_at', 'id')
            ->map(fn ($at) => $at->toIso8601String())
            ->all())->toEqual($stamps->all());
});

it('leaves a gifted owner alone, having no cap to enforce', function () {
    $owner = User::factory()->gifted()->create();
    parkerAccounts($owner, 6);

    expect(app(AccountParker::class)->park($owner))->toBe(0)
        ->and($owner->accounts()->where('accounts.is_active', false)->count())->toBe(0);
});

it('parks nothing while the owner is inside the cap', function () {
    $owner = User::factory()->create();
    parkerSubscription($owner, Plan::Pro);
    parkerAccounts($owner, 10); // Exactly Pro's 10 — the boundary, not under it.

    expect(app(AccountParker::class)->park($owner))->toBe(0)
        ->and($owner->accounts()->where('accounts.is_active', false)->count())->toBe(0);
});

it('hands back what the lapse took when a plan covers it again', function () {
    $owner = User::factory()->create();
    $accounts = parkerAccounts($owner, 5);
    $parker = app(AccountParker::class);

    $parker->park($owner);
    parkerSubscription($owner, Plan::Pro);

    expect($parker->unpark($owner))->toBe(3);

    // Nothing is left half-restored: an account that is on again must also be
    // unstamped, or the next lapse-and-return would double-count it as parked.
    foreach ($accounts as $account) {
        $restored = $account->fresh();

        expect($restored->is_active)->toBeTrue()
            ->and($restored->quota_parked_at)->toBeNull();
    }
});

/**
 * The reason `quota_parked_at` exists at all. The roster lets the owner switch
 * an account off by hand, which writes the same `is_active = false` and no
 * stamp — and a resubscribe that quietly switched it back on would overrule a
 * decision the owner made deliberately.
 */
it('never restores an account the owner switched off themselves', function () {
    $owner = User::factory()->create();
    $accounts = parkerAccounts($owner, 6);
    $parker = app(AccountParker::class);

    // The roster toggle: off, unstamped.
    $byHand = $accounts->first();
    $byHand->update(['is_active' => false]);

    // Free's 2 come out of the five still switched on, so three get parked.
    expect($parker->park($owner))->toBe(3);

    parkerSubscription($owner, Plan::Scale);

    // Scale has room for all six, and still only the three it parked come back.
    expect($parker->unpark($owner))->toBe(3)
        ->and(parkerActiveIds($owner))->toBe($accounts->skip(1)->pluck('id')->all());

    $untouched = $byHand->fresh();

    expect($untouched->is_active)->toBeFalse()
        ->and($untouched->quota_parked_at)->toBeNull();
});

it('restores only as far as the new plan reaches', function () {
    $owner = User::factory()->create();
    $accounts = parkerAccounts($owner, 42);
    $parker = app(AccountParker::class);

    // Free's cap of 2 keeps two and parks the other forty.
    expect($parker->park($owner))->toBe(40);

    parkerSubscription($owner, Plan::Pro);

    /**
     * Pro is ten slots in total, not ten more, and two are already switched on
     * — so eight of the forty come back and thirty-two stay parked. Coming back
     * to a smaller plan than the one that lapsed returns part of what it took.
     * The ids pin the order too: the eight restored are the eight oldest.
     */
    expect($parker->unpark($owner))->toBe(8)
        ->and(parkerActiveIds($owner))->toBe($accounts->take(10)->pluck('id')->all())
        ->and($owner->accounts()->whereNotNull('accounts.quota_parked_at')->count())->toBe(32);
});

/**
 * Enforcement runs off one owner's subscription event, so a park that reached
 * past them would switch off accounts of customers who are paying.
 */
it('touches only the accounts of the owner it was given', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    parkerAccounts($owner, 4);
    $theirs = parkerAccounts($other, 4);
    $parker = app(AccountParker::class);

    expect($parker->park($owner))->toBe(2)
        ->and(parkerActiveIds($other))->toBe($theirs->pluck('id')->all());

    // And the same boundary on the way back: $other lapsed too, and $owner
    // resubscribing must not spend their slots restoring someone else's rows.
    $parker->park($other);
    parkerSubscription($owner, Plan::Pro);

    expect($parker->unpark($owner))->toBe(2)
        ->and(parkerActiveIds($other))->toBe($theirs->take(2)->pluck('id')->all());
});
