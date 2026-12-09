<?php

namespace App\Http\Controllers\Backoffice;

use App\Enums\InboundWebhookEventKind;
use App\Http\Controllers\Controller;
use App\Models\InboundWebhookEvent;
use Illuminate\Support\Carbon;
use Inertia\Response;

class WebhookHealthController extends Controller
{
    private const PLATFORMS = ['threads', 'instagram', 'facebook'];

    public function index(): Response
    {
        return inertia('backoffice/webhooks', [
            'platforms' => collect(self::PLATFORMS)
                ->map(fn (string $platform) => $this->platformHealth($platform))
                ->values(),
            'events' => InboundWebhookEvent::query()
                ->latest('id')
                ->limit(50)
                ->get()
                ->map(fn (InboundWebhookEvent $event) => [
                    'id' => $event->id,
                    'platform' => $event->platform,
                    'kind' => $event->kind->value,
                    'events_count' => $event->events_count,
                    'payload' => $event->payload,
                    'created_at' => $event->created_at?->toIso8601String(),
                ]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function platformHealth(string $platform): array
    {
        $query = fn () => InboundWebhookEvent::query()->where('platform', $platform);

        $lastReceivedAt = $query()
            ->where('kind', InboundWebhookEventKind::Received)
            ->max('created_at');
        $lastReceivedAt = $lastReceivedAt ? Carbon::parse($lastReceivedAt) : null;

        $lastVerificationAt = $query()
            ->where('kind', InboundWebhookEventKind::Verification)
            ->max('created_at');

        $received24h = $query()
            ->where('kind', InboundWebhookEventKind::Received)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        $received7d = $query()
            ->where('kind', InboundWebhookEventKind::Received)
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        $invalidSignature24h = $query()
            ->where('kind', InboundWebhookEventKind::InvalidSignature)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        $syncCaught7d = (int) $query()
            ->where('kind', InboundWebhookEventKind::SyncCaught)
            ->where('created_at', '>=', now()->subDays(7))
            ->sum('events_count');

        return [
            'platform' => $platform,
            'status' => $this->status($lastReceivedAt, $syncCaught7d),
            'last_received_at' => $lastReceivedAt?->toIso8601String(),
            'last_verification_at' => $lastVerificationAt ? Carbon::parse($lastVerificationAt)->toIso8601String() : null,
            'received_24h' => $received24h,
            'received_7d' => $received7d,
            'invalid_signature_24h' => $invalidSignature24h,
            'sync_caught_7d' => $syncCaught7d,
        ];
    }

    /**
     * `sync_caught` is proof of a missed delivery, so it always wins. Silence
     * alone is only suspicious with age — no webhook traffic ever recorded is
     * `unknown` rather than dead (fresh table, or a platform with no activity).
     */
    private function status(?Carbon $lastReceivedAt, int $syncCaught7d): string
    {
        return match (true) {
            $syncCaught7d > 0 => 'dead',
            $lastReceivedAt === null => 'unknown',
            $lastReceivedAt->lt(now()->subHours(72)) => 'dead',
            $lastReceivedAt->lt(now()->subHours(24)) => 'warn',
            default => 'ok',
        };
    }
}
