<?php

use App\Jobs\ProcessInboundComment;
use Illuminate\Support\Facades\Bus;

beforeEach(function () {
    config([
        'services.facebook.client_secret' => 'fb-secret',
        'services.facebook.webhook_verify_token' => 'verify-fb',
    ]);
});

function facebookCommentPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'object' => 'page',
        'entry' => [
            [
                'id' => 'page-1',
                'time' => 1723226877,
                'changes' => [
                    [
                        'field' => 'feed',
                        'value' => [
                            'item' => 'comment',
                            'verb' => 'add',
                            'comment_id' => 'fb-comment-1',
                            'post_id' => 'page-1_post-1',
                            'parent_id' => 'page-1_post-1',
                            'from' => ['id' => 'commenter-1', 'name' => 'Commenter One'],
                            'message' => 'Nice post!',
                            'created_time' => 1723226870,
                        ],
                    ],
                ],
            ],
        ],
    ], $overrides);
}

function facebookSignature(array $payload): string
{
    return 'sha256='.hash_hmac('sha256', json_encode($payload), 'fb-secret');
}

it('echoes the challenge on a valid facebook verify handshake', function () {
    $this->get('/webhooks/facebook?'.http_build_query([
        'hub.mode' => 'subscribe',
        'hub.challenge' => '123456',
        'hub.verify_token' => 'verify-fb',
    ]))->assertOk()->assertSee('123456');
});

it('rejects a facebook verify handshake with the wrong token', function () {
    $this->get('/webhooks/facebook?'.http_build_query([
        'hub.mode' => 'subscribe',
        'hub.challenge' => '123456',
        'hub.verify_token' => 'wrong',
    ]))->assertForbidden();
});

it('dispatches a job for a signed facebook comment notification', function () {
    Bus::fake();

    $payload = facebookCommentPayload();

    $this->call('POST', '/webhooks/facebook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => facebookSignature($payload),
    ], json_encode($payload))->assertOk();

    Bus::assertDispatched(ProcessInboundComment::class, function (ProcessInboundComment $job) {
        return $job->row['social'] === 'facebook'
            && $job->row['remote_comment_id'] === 'fb-comment-1'
            && $job->row['target_id'] === 'page-1_post-1'
            && $job->row['remote_parent_id'] === null
            && $job->row['remote_author_id'] === 'commenter-1'
            && $job->row['author_name'] === 'Commenter One'
            && $job->row['root_owner_id'] === 'page-1'
            && $job->row['is_owned_by_me'] === false;
    });
});

it('keeps the parent id of a nested reply', function () {
    Bus::fake();

    $payload = facebookCommentPayload([
        'entry' => [['changes' => [['value' => [
            'comment_id' => 'fb-reply-1',
            'parent_id' => 'fb-comment-1',
        ]]]]],
    ]);

    $this->call('POST', '/webhooks/facebook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => facebookSignature($payload),
    ], json_encode($payload))->assertOk();

    Bus::assertDispatched(ProcessInboundComment::class, fn (ProcessInboundComment $job) => $job->row['remote_comment_id'] === 'fb-reply-1'
        && $job->row['remote_parent_id'] === 'fb-comment-1'
        && $job->row['target_id'] === 'page-1_post-1'
    );
});

it('flags a comment authored by the notified page as owned', function () {
    Bus::fake();

    $payload = facebookCommentPayload([
        'entry' => [['changes' => [['value' => ['from' => ['id' => 'page-1', 'name' => 'My Page']]]]]],
    ]);

    $this->call('POST', '/webhooks/facebook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => facebookSignature($payload),
    ], json_encode($payload))->assertOk();

    Bus::assertDispatched(ProcessInboundComment::class, fn (ProcessInboundComment $job) => $job->row['is_owned_by_me'] === true);
});

it('rejects a facebook notification with an invalid signature', function () {
    Bus::fake();

    $payload = facebookCommentPayload();

    $this->call('POST', '/webhooks/facebook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256=deadbeef',
    ], json_encode($payload))->assertForbidden();

    Bus::assertNotDispatched(ProcessInboundComment::class);
});

it('ignores feed events that are not comments', function () {
    Bus::fake();

    $payload = facebookCommentPayload([
        'entry' => [['changes' => [['value' => ['item' => 'reaction']]]]],
    ]);

    $this->call('POST', '/webhooks/facebook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => facebookSignature($payload),
    ], json_encode($payload))->assertOk();

    Bus::assertNotDispatched(ProcessInboundComment::class);
});

it('ignores comment removals so reconciliation can tombstone them', function () {
    Bus::fake();

    $payload = facebookCommentPayload([
        'entry' => [['changes' => [['value' => ['verb' => 'remove']]]]],
    ]);

    $this->call('POST', '/webhooks/facebook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => facebookSignature($payload),
    ], json_encode($payload))->assertOk();

    Bus::assertNotDispatched(ProcessInboundComment::class);
});
