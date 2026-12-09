<?php

use App\Models\Account;
use App\Services\Comments\Drivers\FacebookCommentDriver;
use Illuminate\Support\Facades\Http;

function facebookAccount(): Account
{
    return Account::factory()->facebook()->create([
        'sid' => 'page-1',
        'handler' => 'My Page',
        'session' => json_encode(['access_token' => 'page-token']),
    ]);
}

it('flattens the stream cursor into normalized rows', function () {
    Http::fake([
        'graph.facebook.com/v22.0/page-1_post-1/comments*' => Http::response([
            'data' => [
                [
                    'id' => 'c-1',
                    'message' => 'Love it',
                    'from' => ['id' => 'fan-1', 'name' => 'Fan One'],
                    'created_time' => '2026-07-01T10:00:00+0000',
                    'permalink_url' => 'https://facebook.com/c/c-1',
                ],
                [
                    'id' => 'r-1',
                    'message' => 'Thanks!',
                    'from' => ['id' => 'page-1', 'name' => 'My Page'],
                    'created_time' => '2026-07-01T10:05:00+0000',
                    'parent' => ['id' => 'c-1'],
                    'permalink_url' => 'https://facebook.com/c/r-1',
                ],
            ],
        ]),
    ]);

    $rows = (new FacebookCommentDriver)->listComments(facebookAccount(), 'page-1_post-1');

    expect($rows)->toHaveCount(2);

    [$comment, $reply] = $rows;

    expect($comment['social'])->toBe('facebook')
        ->and($comment['remote_comment_id'])->toBe('c-1')
        ->and($comment['remote_parent_id'])->toBeNull()
        ->and($comment['remote_post_id'])->toBe('page-1_post-1')
        ->and($comment['remote_author_id'])->toBe('fan-1')
        ->and($comment['author_username'])->toBeNull()
        ->and($comment['author_name'])->toBe('Fan One')
        ->and($comment['permalink'])->toBe('https://facebook.com/c/c-1')
        ->and($comment['is_owned_by_me'])->toBeFalse()
        ->and($comment['root_owner_id'])->toBe('page-1');

    expect($reply['remote_comment_id'])->toBe('r-1')
        ->and($reply['remote_parent_id'])->toBe('c-1')
        ->and($reply['is_owned_by_me'])->toBeTrue();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/page-1_post-1/comments')
        && $request->data()['filter'] === 'stream'
    );
});

it('follows the stream pagination cursor to the end', function () {
    Http::fake([
        'graph.facebook.com/v22.0/page-1_post-1/comments?after=cursor-2*' => Http::response([
            'data' => [['id' => 'c-2', 'message' => 'Two', 'from' => ['id' => 'fan-2', 'name' => 'Fan Two']]],
        ]),
        'graph.facebook.com/v22.0/page-1_post-1/comments*' => Http::response([
            'data' => [['id' => 'c-1', 'message' => 'One', 'from' => ['id' => 'fan-1', 'name' => 'Fan']]],
            'paging' => ['next' => 'https://graph.facebook.com/v22.0/page-1_post-1/comments?after=cursor-2'],
        ]),
    ]);

    $rows = (new FacebookCommentDriver)->listComments(facebookAccount(), 'page-1_post-1');

    expect(array_column($rows, 'remote_comment_id'))->toBe(['c-1', 'c-2']);
});

it('fetches a single comment for the ancestry walk', function () {
    Http::fake([
        'graph.facebook.com/v22.0/c-9*' => Http::response([
            'id' => 'c-9',
            'message' => 'Parent turn',
            'from' => ['id' => 'fan-9', 'name' => 'Fan Nine'],
            'created_time' => '2026-07-01T09:00:00+0000',
            'parent' => ['id' => 'c-8'],
            'permalink_url' => 'https://facebook.com/c/c-9',
        ]),
    ]);

    $row = (new FacebookCommentDriver)->fetchComment(facebookAccount(), 'c-9');

    expect($row['remote_comment_id'])->toBe('c-9')
        ->and($row['remote_parent_id'])->toBe('c-8')
        ->and($row['remote_post_id'])->toBeNull()
        ->and($row['author_name'])->toBe('Fan Nine')
        ->and($row['is_owned_by_me'])->toBeFalse();
});

it('returns null for an unreadable comment', function () {
    Http::fake([
        'graph.facebook.com/v22.0/c-gone*' => Http::response(['error' => ['code' => 100]], 400),
    ]);

    expect((new FacebookCommentDriver)->fetchComment(facebookAccount(), 'c-gone'))->toBeNull();
});
