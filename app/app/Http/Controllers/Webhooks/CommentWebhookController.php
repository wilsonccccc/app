<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\InboundWebhookEventKind;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessInboundComment;
use App\Models\InboundWebhookEvent;
use App\Services\Comments\CommentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Inbound Meta comment webhooks, one route per platform ({social} is
 * constrained to comment-capable platforms at the route level). Every hit is
 * recorded as an InboundWebhookEvent so webhook health is observable in the
 * backoffice.
 */
class CommentWebhookController extends Controller
{
    /**
     * Meta's subscription verification handshake. Query keys arrive with dots
     * converted to underscores (hub.mode -> hub_mode).
     */
    public function verify(Request $request, string $social): Response
    {
        $token = config("services.{$social}.webhook_verify_token");

        $verified = $request->query('hub_mode') === 'subscribe'
            && is_string($token) && $token !== ''
            && hash_equals($token, (string) $request->query('hub_verify_token'));

        InboundWebhookEvent::record($social, InboundWebhookEventKind::Verification, [
            'verified' => $verified,
            'hub_mode' => $request->query('hub_mode'),
        ]);

        abort_unless($verified, 403);

        return response((string) $request->query('hub_challenge'), 200)
            ->header('Content-Type', 'text/plain');
    }

    /**
     * Inbound comment notifications. Verify the signature over the raw body,
     * then hand each normalized row to a queued job — the controller does no DB
     * work beyond telemetry so it can return 200 immediately and mapping misses
     * stay retryable.
     */
    public function handle(Request $request, CommentManager $manager, string $social): JsonResponse
    {
        $driver = $manager->driver($social);

        if (! $driver->verifyWebhookSignature($request->getContent(), $request->header('X-Hub-Signature-256'))) {
            InboundWebhookEvent::record($social, InboundWebhookEventKind::InvalidSignature, [
                'raw' => Str::limit($request->getContent(), 10000),
            ]);

            abort(403);
        }

        $rows = $driver->parseWebhookPayload($request->json()->all());

        InboundWebhookEvent::record($social, InboundWebhookEventKind::Received, $request->json()->all(), count($rows));

        foreach ($rows as $row) {
            ProcessInboundComment::dispatch($row);
        }

        return response()->json(['received' => true]);
    }
}
