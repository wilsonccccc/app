<?php

use App\Enums\InboundWebhookEventKind;
use App\Models\InboundWebhookEvent;
use App\Models\User;

test('admin sees per-platform webhook health and recent events', function () {
    $admin = User::factory()->admin()->create();

    InboundWebhookEvent::factory()->create([
        'platform' => 'threads',
        'kind' => InboundWebhookEventKind::Received,
        'events_count' => 2,
        'created_at' => now()->subMinutes(10),
    ]);
    InboundWebhookEvent::factory()->create([
        'platform' => 'instagram',
        'kind' => InboundWebhookEventKind::SyncCaught,
        'events_count' => 3,
        'created_at' => now()->subHour(),
    ]);

    $this->actingAs($admin)
        ->get('/backoffice/webhooks')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('backoffice/webhooks')
            ->has('platforms', 3)
            ->where('platforms.0.platform', 'threads')
            ->where('platforms.0.status', 'ok')
            ->where('platforms.0.received_24h', 1)
            ->where('platforms.1.platform', 'instagram')
            ->where('platforms.1.status', 'dead')
            ->where('platforms.1.sync_caught_7d', 3)
            ->where('platforms.2.platform', 'facebook')
            ->where('platforms.2.status', 'unknown')
            ->has('events', 2));
});

test('a stale platform is flagged before it goes dead', function () {
    $admin = User::factory()->admin()->create();

    InboundWebhookEvent::factory()->create([
        'platform' => 'threads',
        'kind' => InboundWebhookEventKind::Received,
        'created_at' => now()->subHours(30),
    ]);

    $this->actingAs($admin)
        ->get('/backoffice/webhooks')
        ->assertInertia(fn ($page) => $page->where('platforms.0.status', 'warn'));
});

test('non-admin cannot access webhook health', function () {
    $this->actingAs(User::factory()->create())
        ->get('/backoffice/webhooks')
        ->assertForbidden();
});

test('events older than thirty days are prunable', function () {
    $old = InboundWebhookEvent::factory()->create(['created_at' => now()->subDays(31)]);
    $recent = InboundWebhookEvent::factory()->create(['created_at' => now()->subDays(29)]);

    $this->artisan('model:prune', ['--model' => InboundWebhookEvent::class]);

    expect(InboundWebhookEvent::find($old->id))->toBeNull()
        ->and(InboundWebhookEvent::find($recent->id))->not->toBeNull();
});
