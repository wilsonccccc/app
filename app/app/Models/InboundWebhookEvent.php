<?php

namespace App\Models;

use App\Enums\InboundWebhookEventKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Telemetry for the inbound Meta comment webhooks (and their reconciliation
 * poll). One row per webhook hit / handshake / poll-caught miss, so a dead
 * webhook subscription is observable instead of being silently masked by the
 * hourly sync. Rows are pruned after 30 days.
 */
class InboundWebhookEvent extends Model
{
    /** @use HasFactory<\Database\Factories\InboundWebhookEventFactory> */
    use HasFactory;

    use MassPrunable;

    public const null UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => InboundWebhookEventKind::class,
            'payload' => 'array',
        ];
    }

    /**
     * Best-effort insert: telemetry must never break webhook ingestion, so
     * failures are reported and swallowed.
     *
     * @param  array<string, mixed>|null  $payload
     */
    public static function record(string $platform, InboundWebhookEventKind $kind, ?array $payload = null, int $eventsCount = 0): void
    {
        rescue(fn () => self::query()->create([
            'platform' => $platform,
            'kind' => $kind,
            'events_count' => $eventsCount,
            'payload' => $payload,
        ]));
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(30));
    }
}
