<?php

use App\Enums\Plan;
use App\Mail\Billing\SubscriptionCancelledForNonPayment;
use App\Models\User;
use App\Services\SubscriptionLapse;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Events\WebhookHandled;
use Laravel\Cashier\Subscription;

/**
 * The owner hears about a non-payment cancellation however it happened —
 * dunning exhausting its retries, or a person cancelling a past-due
 * subscription by hand — and hears nothing when they left on their own.
 *
 * Like AccountParkingLifecycleTest, nothing here talks to Stripe: the row is
 * left as Cashier's deleted handler leaves it and the event is dispatched
 * straight into the listener.
 */
beforeEach(function () {
    config(['stripe.prices.pro' => 'price_pro_test']);
    Mail::fake();
});

function cancelledSubscription(User $user, string $price = 'price_pro_test'): Subscription
{
    return $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_cancelled_test',
        'stripe_status' => 'canceled',
        'stripe_price' => $price,
        'quantity' => 1,
        'ends_at' => now()->subSecond(),
    ]);
}

/** @param  array<string, mixed>  $object */
function subscriptionDeleted(string $customer, array $object): void
{
    Event::dispatch(new WebhookHandled([
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['id' => 'sub_cancelled_test', 'customer' => $customer, ...$object]],
    ]));
}

it('mails the owner when dunning cancels after the last retry', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_dunned']);
    cancelledSubscription($user);

    subscriptionDeleted('cus_dunned', ['cancellation_details' => ['reason' => 'payment_failed']]);

    Mail::assertQueued(SubscriptionCancelledForNonPayment::class, fn ($mail) => $mail->hasTo($user->email)
        && $mail->plan === Plan::Pro);
});

it('mails the owner when a past-due subscription is cancelled by hand', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_manual']);
    cancelledSubscription($user);

    $this->partialMock(SubscriptionLapse::class, fn ($mock) => $mock
        ->shouldAllowMockingProtectedMethods()
        ->shouldReceive('invoiceStatus')->with('in_unpaid')->once()->andReturn('open'));

    subscriptionDeleted('cus_manual', [
        'cancellation_details' => ['reason' => 'cancellation_requested'],
        'latest_invoice' => 'in_unpaid',
    ]);

    Mail::assertQueued(SubscriptionCancelledForNonPayment::class, fn ($mail) => $mail->hasTo($user->email));
});

it('stays quiet when a paid-up customer cancelled and their period ran out', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_leaver']);
    cancelledSubscription($user);

    subscriptionDeleted('cus_leaver', [
        'cancellation_details' => ['reason' => 'cancellation_requested'],
        'latest_invoice' => ['id' => 'in_paid', 'status' => 'paid'],
    ]);

    Mail::assertNothingQueued();
});

it('mails once however many times Stripe delivers the event', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_redelivered']);
    cancelledSubscription($user);

    foreach (range(1, 3) as $_) {
        subscriptionDeleted('cus_redelivered', ['cancellation_details' => ['reason' => 'payment_failed']]);
    }

    Mail::assertQueuedCount(1);
});

it('does not tell a gifted owner they lost access they still have', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_gifted']);
    $user->forceFill(['is_gifted' => true])->save();
    cancelledSubscription($user);

    subscriptionDeleted('cus_gifted', ['cancellation_details' => ['reason' => 'payment_failed']]);

    Mail::assertNothingQueued();
});

it('leaves the plan name out when the price is not one we sell', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_retired_price']);
    cancelledSubscription($user, 'price_retired');

    subscriptionDeleted('cus_retired_price', ['cancellation_details' => ['reason' => 'payment_failed']]);

    Mail::assertQueued(SubscriptionCancelledForNonPayment::class, fn ($mail) => $mail->plan === null);
});

it('renders the mail with the plan and a way back', function () {
    $user = User::factory()->create();

    $rendered = (new SubscriptionCancelledForNonPayment($user, Plan::Pro))->render();

    expect($rendered)
        ->toContain('Pro')
        ->toContain("We weren't able to collect payment")
        ->toContain(route('paywall'));
});
