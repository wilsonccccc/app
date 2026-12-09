<?php

namespace App\Services;

use App\Enums\WebhookEvent;
use App\Models\Space;
use Spatie\WebhookServer\WebhookCall;

class WebhookDispatcher
{
    public function dispatch(WebhookEvent $event, Space $space, array $payload): void
    {
        $webhooks = $space->webhooks()
            ->where('is_active', true)
            ->get()
            ->filter(fn ($webhook) => in_array($event->value, $webhook->events));

        foreach ($webhooks as $webhook) {
            WebhookCall::create()
                ->url($webhook->url)
                ->payload([
                    'event' => $event->value,
                    'timestamp' => now()->toIso8601String(),
                    'data' => $payload,
                ])
                ->useSecret($webhook->secret)
                ->dispatch();
        }
    }
}
