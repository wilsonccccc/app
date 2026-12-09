<?php

use App\Enums\InboundWebhookEventKind;
use App\Jobs\ProcessInboundComment;
use App\Models\InboundWebhookEvent;
use Illuminate\Support\Facades\Bus;

beforeEach(function () {
    config([
        'services.threads.client_secret' => 'test-secret',
        'services.threads.webhook_verify_token' => 'verify-me',
    ]);
});

function threadsReplyPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'app_id' => '123',
        'topic' => 'moderate',
        'target_id' => 'media-1',
        'time' => 1723226877,
        'subscription_id' => 'sub-1',
        'values' => [
            'value' => [
                'id' => 'reply-1',
                'username' => 'commenter',
                'text' => 'Nice post!',
                'media_type' => 'TEXT_POST',
                'permalink' => 'https://www.threads.net/@commenter/post/1',
                'replied_to' => ['id' => 'media-1'],
                'root_post' => ['id' => 'media-1', 'owner_id' => 'owner-1', 'username' => 'me'],
                'shortcode' => 'abc',
                'timestamp' => '2026-06-27T10:33:16+0000',
            ],
            'field' => 'replies',
        ],
    ], $overrides);
}

function signature(array $payload): string
{
    return 'sha256='.hash_hmac('sha256', json_encode($payload), 'test-secret');
}

it('echoes the challenge on a valid verify handshake', function () {
    $this->get('/webhooks/threads?'.http_build_query([
        'hub.mode' => 'subscribe',
        'hub.challenge' => '987654',
        'hub.verify_token' => 'verify-me',
    ]))->assertOk()->assertSee('987654');
});

it('rejects a verify handshake with the wrong token', function () {
    $this->get('/webhooks/threads?'.http_build_query([
        'hub.mode' => 'subscribe',
        'hub.challenge' => '987654',
        'hub.verify_token' => 'wrong',
    ]))->assertForbidden();
});

it('dispatches a job for a signed reply notification', function () {
    Bus::fake();

    $payload = threadsReplyPayload();

    $this->call('POST', '/webhooks/threads', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => signature($payload),
    ], json_encode($payload))->assertOk();

    Bus::assertDispatched(ProcessInboundComment::class, function (ProcessInboundComment $job) {
        return $job->row['remote_comment_id'] === 'reply-1'
            && $job->row['target_id'] === 'media-1';
    });
});

it('rejects a notification with an invalid signature', function () {
    Bus::fake();

    $payload = threadsReplyPayload();

    $this->call('POST', '/webhooks/threads', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256=deadbeef',
    ], json_encode($payload))->assertForbidden();

    Bus::assertNotDispatched(ProcessInboundComment::class);
});

it('records a received telemetry event for a signed notification', function () {
    Bus::fake();

    $payload = threadsReplyPayload();

    $this->call('POST', '/webhooks/threads', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => signature($payload),
    ], json_encode($payload))->assertOk();

    $event = InboundWebhookEvent::sole();

    expect($event->platform)->toBe('threads')
        ->and($event->kind)->toBe(InboundWebhookEventKind::Received)
        ->and($event->events_count)->toBe(1)
        ->and($event->payload['values']['value']['id'])->toBe('reply-1');
});

it('records an invalid signature telemetry event on a rejected notification', function () {
    Bus::fake();

    $this->call('POST', '/webhooks/threads', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256=deadbeef',
    ], json_encode(threadsReplyPayload()))->assertForbidden();

    $event = InboundWebhookEvent::sole();

    expect($event->kind)->toBe(InboundWebhookEventKind::InvalidSignature)
        ->and($event->payload['raw'])->toContain('reply-1');
});

it('records a verification telemetry event for the handshake', function () {
    $this->get('/webhooks/threads?'.http_build_query([
        'hub.mode' => 'subscribe',
        'hub.challenge' => '987654',
        'hub.verify_token' => 'verify-me',
    ]))->assertOk();

    $event = InboundWebhookEvent::sole();

    expect($event->kind)->toBe(InboundWebhookEventKind::Verification)
        ->and($event->payload['verified'])->toBeTrue();
});

it('ignores payloads for non-reply fields', function () {
    Bus::fake();

    $payload = threadsReplyPayload(['values' => ['field' => 'mentions']]);

    $this->call('POST', '/webhooks/threads', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => signature($payload),
    ], json_encode($payload))->assertOk();

    Bus::assertNotDispatched(ProcessInboundComment::class);
});
