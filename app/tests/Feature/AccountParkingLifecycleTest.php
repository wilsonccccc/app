<?php

use App\Enums\Plan;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Laravel\Cashier\Events\WebhookHandled;
use Laravel\Cashier\Subscription;

/**
 * The two ends of parking: the Stripe lifecycle that throws the switch without
 * anyone watching, and the roster endpoint that lets the owner throw it back.
 *
 * Nothing here talks to Stripe. The listener in AppServiceProvider reads the
 * local subscription row — Cashier's own handler has already written it by the
 * time WebhookHandled dispatches — so the local row is the whole fixture, and
 * the event is dispatched straight into the listener with a hand-built payload.
 *
 * `parkingStates()` is the assertion shape throughout, because every branch
 * below is really about telling three states apart: switched on, parked by
 * enforcement, and switched off by the owner. Only the middle one may be
 * handed back on resubscribe, and that distinction is the entire reason
 * `quota_parked_at` exists.
 */
beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
    ]);
});

/**
 * A roster whose age order is unambiguous, since park() keeps the oldest N and
 * factory rows created in one breath share a timestamp to the second.
 *
 * @return Collection<int, Account> oldest first
 */
function parkingRoster(Space $space, int $count): Collection
{
    return collect(range(1, $count))->map(fn (int $n) => Account::factory()->for($space)->create([
        'created_at' => now()->subDays($count - $n),
    ]));
}

/**
 * @param  Collection<int, Account>  $roster
 * @return list<string>
 */
function parkingStates(Collection $roster): array
{
    return $roster->map(function (Account $account): string {
        $account = $account->fresh();

        return match (true) {
            $account->is_active => 'on',
            $account->quota_parked_at !== null => 'parked',
            default => 'off',
        };
    })->values()->all();
}

function parkingSubscribe(User $user, Plan $plan): Subscription
{
    return $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_parking_test',
        'stripe_status' => 'active',
        'stripe_price' => $plan->priceId(),
        'quantity' => 1,
    ]);
}

/**
 * The row as `handleCustomerSubscriptionDeleted` leaves it: it runs
 * skipTrial()->markAsCanceled() before WebhookHandled dispatches, so the cap
 * the listener reads is already Free's. Cashier stamps `ends_at` with the
 * current instant; a second back only keeps the assertion off the clock.
 */
function parkingLapse(Subscription $subscription): void
{
    $subscription->update([
        'stripe_status' => 'canceled',
        'ends_at' => now()->subSecond(),
    ]);
}

/** The payload Cashier hands its listeners, trimmed to the keys they read. */
function parkingWebhook(string $customer, string $type): void
{
    Event::dispatch(new WebhookHandled([
        'type' => $type,
        'data' => ['object' => ['id' => 'sub_parking_test', 'customer' => $customer]],
    ]));
}

/**
 * The bug this whole feature answers: the plan stops, and until now every
 * account it was paying for stayed switched on forever. Free covers two.
 */
it('parks everything the ended plan was paying for, keeping the oldest', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_lapsed']);
    $roster = parkingRoster(Space::factory()->for($user)->create(), 5);

    parkingLapse(parkingSubscribe($user, Plan::Business));

    parkingWebhook('cus_lapsed', 'customer.subscription.deleted');

    expect(parkingStates($roster))->toBe(['on', 'on', 'parked', 'parked', 'parked']);
});

/**
 * The round trip, and the "up to the new cap" half of it: a Scale customer
 * lapses to Free's two, then comes back on Pro, which covers ten of the twelve.
 * The two the smaller plan cannot pay for stay parked rather than riding back
 * in on the resubscribe.
 */
it('hands back only as many accounts as the new plan covers', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_returning']);
    $roster = parkingRoster(Space::factory()->for($user)->create(), 12);
    $subscription = parkingSubscribe($user, Plan::Scale);

    parkingLapse($subscription);
    parkingWebhook('cus_returning', 'customer.subscription.deleted');

    expect(parkingStates($roster))->toBe([...array_fill(0, 2, 'on'), ...array_fill(0, 10, 'parked')]);

    $subscription->update([
        'stripe_status' => 'active',
        'stripe_price' => Plan::Pro->priceId(),
        'ends_at' => null,
    ]);

    parkingWebhook('cus_returning', 'customer.subscription.updated');

    expect(parkingStates($roster))->toBe([...array_fill(0, 10, 'on'), ...array_fill(0, 2, 'parked')]);
});

/**
 * A first subscription arrives as `created` too, so the restore has to answer
 * that event as well as `updated` — a customer who lapsed and then signed up
 * again from scratch gets no `updated` at all.
 */
it('hands the accounts back when a fresh subscription is created', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_new']);
    $roster = parkingRoster(Space::factory()->for($user)->create(), 4);

    parkingLapse(parkingSubscribe($user, Plan::Pro));
    parkingWebhook('cus_new', 'customer.subscription.deleted');

    expect(parkingStates($roster))->toBe(['on', 'on', 'parked', 'parked']);

    $user->subscription('default')->update(['stripe_status' => 'active', 'ends_at' => null]);

    parkingWebhook('cus_new', 'customer.subscription.created');

    expect(parkingStates($roster))->toBe(['on', 'on', 'on', 'on']);
});

/**
 * `created` and `updated` fire for subscriptions Stripe has not made good on —
 * incomplete while a first payment is unresolved, unpaid once dunning gives up.
 * Restoring on one of those would hand straight back what the lapse took, so
 * the branch is gated on the plan rather than on the event.
 */
it('restores nothing for a subscription Stripe has not made good on', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_pending']);
    $roster = parkingRoster(Space::factory()->for($user)->create(), 5);
    $subscription = parkingSubscribe($user, Plan::Business);

    parkingLapse($subscription);
    parkingWebhook('cus_pending', 'customer.subscription.deleted');

    // The owner disconnects the two survivors, so even Free's cap now has room
    // and the subscription's state is the only thing left deciding whether the
    // parked three come back.
    $roster->take(2)->each->delete();
    $parked = $roster->skip(2);

    $subscription->update(['stripe_status' => 'incomplete', 'ends_at' => null]);
    parkingWebhook('cus_pending', 'customer.subscription.created');

    expect(parkingStates($parked))->toBe(['parked', 'parked', 'parked']);

    $subscription->update(['stripe_status' => 'active']);
    parkingWebhook('cus_pending', 'customer.subscription.updated');

    expect(parkingStates($parked))->toBe(['on', 'on', 'on']);
});

/**
 * Stripe redelivers, and `updated` fires again for every later change to the
 * same subscription. Both branches have to survive being run twice on a state
 * they already produced — the listener runs inline precisely so a failure
 * becomes a retry, and a retry that parked a second helping would eat the
 * accounts the first one kept.
 */
it('survives the redeliveries Stripe will make', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_retried']);
    $roster = parkingRoster(Space::factory()->for($user)->create(), 5);
    $subscription = parkingSubscribe($user, Plan::Pro);

    parkingLapse($subscription);
    parkingWebhook('cus_retried', 'customer.subscription.deleted');
    parkingWebhook('cus_retried', 'customer.subscription.deleted');

    expect(parkingStates($roster))->toBe(['on', 'on', 'parked', 'parked', 'parked']);

    $subscription->update(['stripe_status' => 'active', 'ends_at' => null]);
    parkingWebhook('cus_retried', 'customer.subscription.updated');
    parkingWebhook('cus_retried', 'customer.subscription.updated');

    expect(parkingStates($roster))->toBe(['on', 'on', 'on', 'on', 'on']);
});

/**
 * The reason the column exists rather than reading `is_active` alone. The owner
 * switched the first account off by hand while lapsed; resubscribing restores
 * everything enforcement took and leaves their own choice exactly where it is.
 */
it('leaves an account its owner switched off switched off', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_mixed']);
    $roster = parkingRoster(Space::factory()->for($user)->create(), 5);
    $subscription = parkingSubscribe($user, Plan::Business);

    parkingLapse($subscription);
    parkingWebhook('cus_mixed', 'customer.subscription.deleted');

    $roster[0]->update(['is_active' => false]);

    $subscription->update(['stripe_status' => 'active', 'ends_at' => null]);

    parkingWebhook('cus_mixed', 'customer.subscription.updated');

    expect(parkingStates($roster))->toBe(['off', 'on', 'on', 'on', 'on']);
});

/** Gifted owners are uncapped, so a lapse has no excess to define for them. */
it('leaves a gifted owner untouched when their subscription ends', function () {
    $user = User::factory()->gifted()->create(['stripe_id' => 'cus_gifted']);
    $roster = parkingRoster(Space::factory()->for($user)->create(), 5);

    parkingLapse(parkingSubscribe($user, Plan::Pro));

    parkingWebhook('cus_gifted', 'customer.subscription.deleted');

    expect(parkingStates($roster))->toBe(['on', 'on', 'on', 'on', 'on']);
});

/**
 * Stripe keeps delivering for customers we cannot resolve — a customer created
 * outside the app, or one whose user was deleted here while the Stripe side
 * lived on. A fatal raised inside the webhook reads to Stripe as a failed
 * delivery and comes back on a retry schedule for days, so reaching the
 * expectation at all is most of what this asserts; the bystander's roster
 * proves the delivery did not land on somebody else either.
 */
it('shrugs off a delivery that resolves to no user', function (string $customer) {
    $bystander = User::factory()->create(['stripe_id' => 'cus_bystander']);
    $roster = parkingRoster(Space::factory()->for($bystander)->create(), 3);

    User::factory()->create(['stripe_id' => 'cus_deleted'])->delete();

    parkingWebhook($customer, 'customer.subscription.deleted');
    parkingWebhook($customer, 'customer.subscription.created');
    parkingWebhook($customer, 'customer.subscription.updated');

    expect(parkingStates($roster))->toBe(['on', 'on', 'on']);
})->with([
    'unknown customer' => 'cus_never_seen',
    'deleted user' => 'cus_deleted',
]);

/**
 * The roster's own switch. Switching one off by hand must not leave the stamp
 * behind, or the next resubscribe would quietly switch it back on.
 */
it('lets the owner switch an account off without marking it parked', function () {
    $account = Account::factory()->create();

    $this->actingAs($account->space->user)
        ->patchJson("/spaces/{$account->space_id}/accounts/{$account->id}", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.quota_parked_at', null);

    expect($account->fresh()->is_active)->toBeFalse()
        ->and($account->fresh()->quota_parked_at)->toBeNull();
});

/**
 * Switching a parked account back on is not "unparking" it for later — it stops
 * being parked at all, so nothing may restore it on the owner's behalf next
 * time a plan changes.
 */
it('clears the park stamp when the owner switches a parked account back on', function () {
    $account = Account::factory()->create();
    $account->forceFill(['is_active' => false, 'quota_parked_at' => now()])->save();

    $this->actingAs($account->space->user)
        ->patchJson("/spaces/{$account->space_id}/accounts/{$account->id}", ['is_active' => true])
        ->assertOk()
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.quota_parked_at', null);

    expect($account->fresh()->is_active)->toBeTrue()
        ->and($account->fresh()->quota_parked_at)->toBeNull();
});

/**
 * Rearranging within the cap is the promise; exceeding it is not. Without this
 * the owner could simply switch every parked account back on and the lapse
 * would have enforced nothing.
 */
it('refuses to switch on more accounts than the plan covers', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $roster = parkingRoster($space, 3);

    $roster[2]->forceFill(['is_active' => false, 'quota_parked_at' => now()])->save();

    $this->actingAs($user)
        ->patchJson("/spaces/{$space->id}/accounts/{$roster[2]->id}", ['is_active' => true])
        ->assertStatus(422)
        ->assertJsonPath('message', fn (string $message) => str_contains($message, '2 active accounts'));

    expect(parkingStates($roster))->toBe(['on', 'on', 'parked']);
});

/**
 * The authorization case. The toggle is a second write on the same row
 * `destroy` deletes, so it has to answer an outsider the same way — asserted
 * side by side here so the two can never drift apart.
 */
it('refuses a toggle from outside the workspace', function () {
    $account = Account::factory()->create();
    $outsider = User::factory()->create();
    $url = "/spaces/{$account->space_id}/accounts/{$account->id}";

    $this->actingAs($outsider)->patchJson($url, ['is_active' => false])->assertForbidden();
    $this->actingAs($outsider)->deleteJson($url)->assertForbidden();

    expect($account->fresh()->is_active)->toBeTrue();
});

/** No cap, so nothing to refuse — five is already past Free's two. */
it('lets a gifted owner switch on as many accounts as they like', function () {
    $user = User::factory()->gifted()->create();
    $space = Space::factory()->for($user)->create();
    $roster = parkingRoster($space, 5);

    Account::query()->whereIn('id', $roster->pluck('id'))
        ->update(['is_active' => false, 'quota_parked_at' => now()]);

    foreach ($roster as $account) {
        $this->actingAs($user)
            ->patchJson("/spaces/{$space->id}/accounts/{$account->id}", ['is_active' => true])
            ->assertOk();
    }

    expect(parkingStates($roster))->toBe(['on', 'on', 'on', 'on', 'on']);
});
