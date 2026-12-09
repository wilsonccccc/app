<?php

use App\Enums\WebhookEvent;
use App\Models\Space;
use App\Models\Webhook;
use App\Services\WebhookDispatcher;
use Illuminate\Support\Facades\Bus;
use Spatie\WebhookServer\CallWebhookJob;

it('dispatches webhook for matching event', function () {
    Bus::fake(CallWebhookJob::class);

    $space = Space::factory()->create();
    Webhook::factory()->for($space)->create([
        'events' => ['post.published'],
    ]);

    app(WebhookDispatcher::class)->dispatch(WebhookEvent::PostPublished, $space, ['post_id' => 1]);

    Bus::assertDispatched(CallWebhookJob::class);
});

it('skips inactive webhooks', function () {
    Bus::fake(CallWebhookJob::class);

    $space = Space::factory()->create();
    Webhook::factory()->inactive()->for($space)->create([
        'events' => ['post.published'],
    ]);

    app(WebhookDispatcher::class)->dispatch(WebhookEvent::PostPublished, $space, ['post_id' => 1]);

    Bus::assertNotDispatched(CallWebhookJob::class);
});

it('skips webhooks not subscribed to event', function () {
    Bus::fake(CallWebhookJob::class);

    $space = Space::factory()->create();
    Webhook::factory()->for($space)->create([
        'events' => ['post.failed'],
    ]);

    app(WebhookDispatcher::class)->dispatch(WebhookEvent::PostPublished, $space, ['post_id' => 1]);

    Bus::assertNotDispatched(CallWebhookJob::class);
});

it('dispatches to multiple matching webhooks', function () {
    Bus::fake(CallWebhookJob::class);

    $space = Space::factory()->create();
    Webhook::factory()->count(3)->for($space)->create([
        'events' => ['post.published'],
    ]);

    app(WebhookDispatcher::class)->dispatch(WebhookEvent::PostPublished, $space, ['post_id' => 1]);

    Bus::assertDispatchedTimes(CallWebhookJob::class, 3);
});
