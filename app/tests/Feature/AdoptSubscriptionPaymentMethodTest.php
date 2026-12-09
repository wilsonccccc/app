<?php

use App\Models\User;
use Illuminate\Support\Facades\Event;
use Laravel\Cashier\Events\WebhookHandled;
use Stripe\StripeClient;

beforeEach(function () {
    config(['stripe.prices.pro' => 'price_pro_test']);
});

/** Stripe answering the calls updateDefaultPaymentMethod() makes, recording the customer update. */
function fakeStripeCards(): object
{
    $customers = new class
    {
        public array $updates = [];

        public function retrieve(string $id, array $params = []): Stripe\Customer
        {
            return Stripe\Customer::constructFrom(['object' => 'customer', 'id' => $id, 'invoice_settings' => ['default_payment_method' => null]]);
        }

        public function update(string $id, array $params = []): Stripe\Customer
        {
            $this->updates[] = $params;

            return Stripe\Customer::constructFrom(['object' => 'customer', 'id' => $id]);
        }
    };

    $client = new stdClass;
    $client->customers = $customers;
    $client->paymentMethods = new class
    {
        public function retrieve(string $id, array $params = []): Stripe\PaymentMethod
        {
            return Stripe\PaymentMethod::constructFrom([
                'object' => 'payment_method', 'id' => $id, 'customer' => 'cus_card', 'type' => 'card',
                'card' => ['brand' => 'visa', 'last4' => '4242'],
            ]);
        }
    };
    $client->subscriptions = new class
    {
        public function retrieve(string $id, array $params = []): Stripe\Subscription
        {
            return Stripe\Subscription::constructFrom(['object' => 'subscription', 'id' => $id, 'default_payment_method' => 'pm_card']);
        }
    };

    app()->bind(StripeClient::class, fn () => $client);

    return $customers;
}

function cardPayer(array $attributes = []): User
{
    $user = User::factory()->withoutPlan()->create(['stripe_id' => 'cus_card', ...$attributes]);
    $user->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_'.$user->id, 'stripe_status' => 'trialing',
        'stripe_price' => 'price_pro_test', 'quantity' => 1, 'trial_ends_at' => now()->addDays(10),
    ]);

    return $user;
}

it('makes the card a Checkout subscription pays with the customer default', function () {
    $customers = fakeStripeCards();
    $user = cardPayer();

    Event::dispatch(new WebhookHandled(['type' => 'customer.subscription.updated', 'data' => ['object' => [
        'id' => 'sub_'.$user->id, 'customer' => 'cus_card', 'status' => 'trialing', 'default_payment_method' => 'pm_card',
    ]]]));

    expect($user->fresh()->hasDefaultPaymentMethod())->toBeTrue()
        ->and($user->fresh()->pm_last_four)->toBe('4242')
        ->and($customers->updates)->toBe([['invoice_settings' => ['default_payment_method' => 'pm_card']]]);
});

it('leaves a customer who already has a default card alone', function () {
    $customers = fakeStripeCards();
    $user = cardPayer(['pm_type' => 'mastercard', 'pm_last_four' => '5555']);

    Event::dispatch(new WebhookHandled(['type' => 'customer.subscription.updated', 'data' => ['object' => [
        'id' => 'sub_'.$user->id, 'customer' => 'cus_card', 'status' => 'trialing', 'default_payment_method' => 'pm_card',
    ]]]));

    expect($user->fresh()->pm_type)->toBe('mastercard')
        ->and($customers->updates)->toBe([]);
});
