<?php

use App\Models\Account;
use App\Services\Comments\Drivers\InstagramCommentDriver;
use Illuminate\Support\Facades\Http;

function instagramAccount(): Account
{
    return Account::factory()->instagram()->create([
        'sid' => 'ig-user-1',
        'handler' => 'me',
        'session' => json_encode(['access_token' => 'ig-token']),
    ]);
}

it('flattens top-level comments and nested replies into normalized rows', function () {
    Http::fake([
        'graph.instagram.com/v22.0/ig-media-1/comments*' => Http::response([
            'data' => [
                [
                    'id' => 'c-1',
                    'text' => 'Love it',
                    'username' => 'fan',
                    'from' => ['id' => 'fan-1', 'username' => 'fan'],
                    'timestamp' => '2026-07-01T10:00:00+0000',
                    'replies' => [
                        'data' => [
                            [
                                'id' => 'r-1',
                                'text' => 'Thanks!',
                                'username' => 'me',
                                'from' => ['id' => 'ig-user-1', 'username' => 'me'],
                                'timestamp' => '2026-07-01T10:05:00+0000',
                                'parent_id' => 'c-1',
                            ],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    $rows = (new InstagramCommentDriver)->listComments(instagramAccount(), 'ig-media-1');

    expect($rows)->toHaveCount(2);

    [$comment, $reply] = $rows;

    expect($comment['social'])->toBe('instagram')
        ->and($comment['remote_comment_id'])->toBe('c-1')
        ->and($comment['remote_parent_id'])->toBeNull()
        ->and($comment['remote_post_id'])->toBe('ig-media-1')
        ->and($comment['remote_author_id'])->toBe('fan-1')
        ->and($comment['author_username'])->toBe('fan')
        ->and($comment['is_owned_by_me'])->toBeFalse()
        ->and($comment['root_owner_id'])->toBe('ig-user-1');

    expect($reply['remote_comment_id'])->toBe('r-1')
        ->and($reply['remote_parent_id'])->toBe('c-1')
        ->and($reply['is_owned_by_me'])->toBeTrue();
});

it('follows both the top-level and nested reply cursors so tombstoning sees the full set', function () {
    Http::fake([
        'graph.instagram.com/v22.0/ig-media-1/comments*' => Http::response([
            'data' => [
                [
                    'id' => 'c-1',
                    'text' => 'First',
                    'from' => ['id' => 'fan-1', 'username' => 'fan'],
                    'timestamp' => '2026-07-01T10:00:00+0000',
                    'replies' => [
                        'data' => [],
                        'paging' => ['next' => 'https://graph.instagram.com/replies-page-2'],
                    ],
                ],
            ],
            'paging' => ['next' => 'https://graph.instagram.com/comments-page-2'],
        ]),
        'graph.instagram.com/replies-page-2' => Http::response([
            'data' => [
                [
                    'id' => 'r-2',
                    'text' => 'Deep reply',
                    'from' => ['id' => 'fan-2', 'username' => 'fan2'],
                    'timestamp' => '2026-07-01T11:00:00+0000',
                    'parent_id' => 'c-1',
                ],
            ],
        ]),
        'graph.instagram.com/comments-page-2' => Http::response([
            'data' => [
                [
                    'id' => 'c-2',
                    'text' => 'Second',
                    'from' => ['id' => 'fan-3', 'username' => 'fan3'],
                    'timestamp' => '2026-07-01T12:00:00+0000',
                ],
            ],
        ]),
    ]);

    $rows = (new InstagramCommentDriver)->listComments(instagramAccount(), 'ig-media-1');

    expect(collect($rows)->pluck('remote_comment_id')->all())->toBe(['c-1', 'r-2', 'c-2']);
});

it('preserves the query string baked into a paging next link', function () {
    Http::fake([
        'graph.instagram.com/v22.0/ig-media-1/comments?after=cursor-2*' => Http::response([
            'data' => [
                [
                    'id' => 'c-2',
                    'text' => 'Second',
                    'from' => ['id' => 'fan-2', 'username' => 'fan2'],
                    'timestamp' => '2026-07-01T11:00:00+0000',
                ],
            ],
        ]),
        'graph.instagram.com/v22.0/ig-media-1/comments*' => Http::response([
            'data' => [
                [
                    'id' => 'c-1',
                    'text' => 'First',
                    'from' => ['id' => 'fan-1', 'username' => 'fan'],
                    'timestamp' => '2026-07-01T10:00:00+0000',
                ],
            ],
            'paging' => ['next' => 'https://graph.instagram.com/v22.0/ig-media-1/comments?after=cursor-2&access_token=ig-token'],
        ]),
    ]);

    $rows = (new InstagramCommentDriver)->listComments(instagramAccount(), 'ig-media-1');

    expect(collect($rows)->pluck('remote_comment_id')->all())->toBe(['c-1', 'c-2']);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'after=cursor-2')
        && str_contains($request->url(), 'access_token=ig-token')
    );
});

it('normalizes instagram webhook payloads into comment rows', function () {
    $rows = (new InstagramCommentDriver)->parseWebhookPayload([
        'object' => 'instagram',
        'entry' => [
            [
                'id' => 'ig-user-1',
                'time' => 1723226877000,
                'changes' => [
                    [
                        'field' => 'comments',
                        'value' => [
                            'id' => 'ig-comment-1',
                            'text' => 'Nice post!',
                            'parent_id' => 'ig-parent-1',
                            'from' => ['id' => 'commenter-1', 'username' => 'commenter'],
                            'media' => ['id' => 'ig-media-1', 'media_product_type' => 'REELS'],
                        ],
                    ],
                    ['field' => 'mentions', 'value' => ['id' => 'ignored']],
                ],
            ],
        ],
    ]);

    expect($rows)->toHaveCount(1);

    $row = $rows[0];

    expect($row['social'])->toBe('instagram')
        ->and($row['remote_comment_id'])->toBe('ig-comment-1')
        ->and($row['remote_parent_id'])->toBe('ig-parent-1')
        ->and($row['remote_post_id'])->toBe('ig-media-1')
        ->and($row['target_id'])->toBe('ig-media-1')
        ->and($row['remote_author_id'])->toBe('commenter-1')
        ->and($row['is_owned_by_me'])->toBeFalse()
        ->and($row['root_owner_id'])->toBe('ig-user-1')
        ->and($row['remote_created_at'])->not->toBeNull()
        ->and($row['metadata'])->toBe(['media_product_type' => 'REELS']);
});

it('fetches a single comment anchored to its media', function () {
    Http::fake([
        'graph.instagram.com/v22.0/ig-comment-1*' => Http::response([
            'id' => 'ig-comment-1',
            'text' => 'Hello',
            'from' => ['id' => 'fan-1', 'username' => 'fan'],
            'timestamp' => '2026-07-01T10:00:00+0000',
            'parent_id' => 'ig-parent-1',
            'media' => ['id' => 'ig-media-1'],
        ]),
    ]);

    $row = (new InstagramCommentDriver)->fetchComment(instagramAccount(), 'ig-comment-1');

    expect($row['remote_comment_id'])->toBe('ig-comment-1')
        ->and($row['remote_post_id'])->toBe('ig-media-1')
        ->and($row['remote_parent_id'])->toBe('ig-parent-1');
});

it('returns null for an unreadable comment', function () {
    Http::fake([
        'graph.instagram.com/v22.0/gone-1*' => Http::response(['error' => ['code' => 100]], 400),
    ]);

    expect((new InstagramCommentDriver)->fetchComment(instagramAccount(), 'gone-1'))->toBeNull();
});
