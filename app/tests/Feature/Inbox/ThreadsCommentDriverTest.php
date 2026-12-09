<?php

use App\Models\Account;
use App\Services\Comments\Drivers\ThreadsCommentDriver;
use Illuminate\Support\Facades\Http;

function threadsCommentAccount(): Account
{
    return Account::factory()->threads()->create([
        'sid' => 'th-user-1',
        'handler' => 'me',
        'session' => json_encode(['access_token' => 'th-token']),
    ]);
}

it('preserves the query string baked into a paging next link', function () {
    Http::fake([
        'graph.threads.net/v1.0/th-media-1/conversation?after=cursor-2*' => Http::response([
            'data' => [
                ['id' => 'r-2', 'text' => 'Second', 'username' => 'fan2', 'timestamp' => '2026-07-01T11:00:00+0000'],
            ],
        ]),
        'graph.threads.net/v1.0/th-media-1/conversation*' => Http::response([
            'data' => [
                ['id' => 'r-1', 'text' => 'First', 'username' => 'fan', 'timestamp' => '2026-07-01T10:00:00+0000'],
            ],
            'paging' => ['next' => 'https://graph.threads.net/v1.0/th-media-1/conversation?after=cursor-2&access_token=th-token'],
        ]),
    ]);

    $rows = (new ThreadsCommentDriver)->listComments(threadsCommentAccount(), 'th-media-1');

    expect(collect($rows)->pluck('remote_comment_id')->all())->toBe(['r-1', 'r-2']);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'after=cursor-2')
        && str_contains($request->url(), 'access_token=th-token')
    );
});

it('drains paging cursors after the concurrent first-page request', function () {
    Http::fake([
        'graph.threads.net/v1.0/th-media-2/conversation?after=cursor-2*' => Http::response([
            'data' => [
                ['id' => 'r-2', 'text' => 'Second', 'username' => 'fan2', 'timestamp' => '2026-07-01T11:00:00+0000'],
            ],
        ]),
        'graph.threads.net/v1.0/th-media-1/conversation*' => Http::response(['data' => []]),
        'graph.threads.net/v1.0/th-media-2/conversation*' => Http::response([
            'data' => [
                ['id' => 'r-1', 'text' => 'First', 'username' => 'fan', 'timestamp' => '2026-07-01T10:00:00+0000'],
            ],
            'paging' => ['next' => 'https://graph.threads.net/v1.0/th-media-2/conversation?after=cursor-2&access_token=th-token'],
        ]),
    ]);

    $results = (new ThreadsCommentDriver)->listCommentsBatch(threadsCommentAccount(), [
        'first' => 'th-media-1',
        'second' => 'th-media-2',
    ]);

    expect($results['first'])->toBe([])
        ->and(collect($results['second'])->pluck('remote_comment_id')->all())->toBe(['r-1', 'r-2']);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'after=cursor-2')
        && str_contains($request->url(), 'access_token=th-token')
    );
});
