<?php

use App\Jobs\ProcessInboundComment;
use Illuminate\Support\Facades\Bus;

beforeEach(function () {
    config([
        'services.instagram.client_secret' => 'ig-secret',
        'services.instagram.webhook_verify_token' => 'verify-ig',
    ]);
});

function instagramCommentPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'object' => 'instagram',
        'entry' => [
            [
                'id' => 'ig-user-1',
                'time' => 1723226877,
                'changes' => [
                    [
                        'field' => 'comments',
                        'value' => [
                            'id' => 'ig-comment-1',
                            'text' => 'Nice post!',
                            'from' => ['id' => 'commenter-1', 'username' => 'commenter'],
                            'media' => ['id' => 'ig-media-1', 'media_product_type' => 'FEED'],
                        ],
                    ],
                ],
            ],
        ],
    ], $overrides);
}

function instagramSignature(array $payload): string
{
    return 'sha256='.hash_hmac('sha256', json_encode($payload), 'ig-secret');
}

it('echoes the challenge on a valid instagram verify handshake', function () {
    $this->get('/webhooks/instagram?'.http_build_query([
        'hub.mode' => 'subscribe',
        'hub.challenge' => '123456',
        'hub.verify_token' => 'verify-ig',
    ]))->assertOk()->assertSee('123456');
});

it('rejects an instagram verify handshake with the wrong token', function () {
    $this->get('/webhooks/instagram?'.http_build_query([
        'hub.mode' => 'subscribe',
        'hub.challenge' => '123456',
        'hub.verify_token' => 'wrong',
    ]))->assertForbidden();
});

it('does not expose webhook routes for platforms without a comment driver', function () {
    $this->get('/webhooks/x?'.http_build_query([
        'hub.mode' => 'subscribe',
        'hub.challenge' => '123456',
        'hub.verify_token' => 'verify-ig',
    ]))->assertNotFound();
});

it('dispatches a job for a signed instagram comment notification', function () {
    Bus::fake();

    $payload = instagramCommentPayload();

    $this->call('POST', '/webhooks/instagram', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => instagramSignature($payload),
    ], json_encode($payload))->assertOk();

    Bus::assertDispatched(ProcessInboundComment::class, function (ProcessInboundComment $job) {
        return $job->row['social'] === 'instagram'
            && $job->row['remote_comment_id'] === 'ig-comment-1'
            && $job->row['target_id'] === 'ig-media-1'
            && $job->row['remote_author_id'] === 'commenter-1'
            && $job->row['root_owner_id'] === 'ig-user-1'
            && $job->row['is_owned_by_me'] === false;
    });
});

it('flags a comment authored by the notified account as owned', function () {
    Bus::fake();

    $payload = instagramCommentPayload([
        'entry' => [['changes' => [['value' => ['from' => ['id' => 'ig-user-1', 'username' => 'me']]]]]],
    ]);

    $this->call('POST', '/webhooks/instagram', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => instagramSignature($payload),
    ], json_encode($payload))->assertOk();

    Bus::assertDispatched(ProcessInboundComment::class, fn (ProcessInboundComment $job) => $job->row['is_owned_by_me'] === true);
});

it('rejects an instagram notification with an invalid signature', function () {
    Bus::fake();

    $payload = instagramCommentPayload();

    $this->call('POST', '/webhooks/instagram', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256=deadbeef',
    ], json_encode($payload))->assertForbidden();

    Bus::assertNotDispatched(ProcessInboundComment::class);
});

it('ignores instagram payloads for non-comment fields', function () {
    Bus::fake();

    $payload = instagramCommentPayload([
        'entry' => [['changes' => [['field' => 'mentions']]]],
    ]);

    $this->call('POST', '/webhooks/instagram', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => instagramSignature($payload),
    ], json_encode($payload))->assertOk();

    Bus::assertNotDispatched(ProcessInboundComment::class);
});
