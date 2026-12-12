<?php

use App\Models\Account;
use App\Models\InboxComment;
use App\Services\Comments\CommentAncestryResolver;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->account = Account::factory()->threads()->create(['handler' => 'me']);

    $this->lead = InboxComment::factory()->for($this->account)->create([
        'remote_comment_id' => 'rc-1',
        'remote_parent_id' => 'media-1',
        'remote_post_id' => 'media-1',
        'remote_created_at' => now()->subHours(3),
    ]);
});

function fragment(Account $account, string $parentId): InboxComment
{
    return InboxComment::factory()->for($account)->create([
        'remote_comment_id' => 'rc-2',
        'remote_parent_id' => $parentId,
        'remote_post_id' => 'media-1',
        'remote_created_at' => now(),
    ]);
}

it('backfills a missing own reply and stitches the conversation back together', function () {
    Http::fake([
        'graph.threads.net/v1.0/ours-1*' => Http::response([
            'id' => 'ours-1',
            'text' => 'Our reply sent outside the inbox',
            'username' => 'me',
            'timestamp' => now()->subHour()->toIso8601String(),
            'replied_to' => ['id' => 'rc-1'],
            'root_post' => ['id' => 'media-1'],
            'is_reply_owned_by_me' => true,
        ]),
    ]);

    $fragment = fragment($this->account, 'ours-1');

    $healed = app(CommentAncestryResolver::class)->resolve($fragment);

    $backfilled = InboxComment::where('remote_comment_id', 'ours-1')->sole();

    expect($healed)->toBeTrue()
        ->and($backfilled->is_owned_by_me)->toBeTrue()
        ->and($backfilled->thread_root_remote_id)->toBe('rc-1')
        ->and($fragment->fresh()->thread_root_remote_id)->toBe('rc-1');
});

it('walks multiple missing levels topmost-first', function () {
    Http::fake([
        'graph.threads.net/v1.0/ours-2*' => Http::response([
            'id' => 'ours-2',
            'username' => 'me',
            'timestamp' => now()->subHour()->toIso8601String(),
            'replied_to' => ['id' => 'their-1'],
            'root_post' => ['id' => 'media-1'],
            'is_reply_owned_by_me' => true,
        ]),
        'graph.threads.net/v1.0/their-1*' => Http::response([
            'id' => 'their-1',
            'username' => 'fan',
            'timestamp' => now()->subHours(2)->toIso8601String(),
            'replied_to' => ['id' => 'rc-1'],
            'root_post' => ['id' => 'media-1'],
            'is_reply_owned_by_me' => false,
        ]),
    ]);

    $fragment = fragment($this->account, 'ours-2');

    app(CommentAncestryResolver::class)->resolve($fragment);

    expect(InboxComment::where('thread_root_remote_id', 'rc-1')->count())->toBe(4)
        ->and($fragment->fresh()->thread_root_remote_id)->toBe('rc-1');
});

it('gives up cleanly when the parent is unreadable', function () {
    Http::fake([
        'graph.threads.net/v1.0/*' => Http::response(['error' => ['message' => 'nope']], 403),
    ]);

    $fragment = fragment($this->account, 'someone-elses-1');

    expect(app(CommentAncestryResolver::class)->resolve($fragment))->toBeFalse()
        ->and($fragment->fresh()->thread_root_remote_id)->toBe('rc-2')
        ->and(InboxComment::count())->toBe(2);
});

it('stops at a root post instead of ingesting it as a comment', function () {
    Http::fake([
        'graph.threads.net/v1.0/native-post-1*' => Http::response([
            'id' => 'native-post-1',
            'username' => 'me',
            'timestamp' => now()->subDay()->toIso8601String(),
        ]),
    ]);

    $fragment = fragment($this->account, 'native-post-1');

    expect(app(CommentAncestryResolver::class)->resolve($fragment))->toBeFalse()
        ->and(InboxComment::where('remote_comment_id', 'native-post-1')->exists())->toBeFalse();
});

it('leaves the conversation alone while its social is disabled', function () {
    disableSocial('threads');

    Http::fake();

    $fragment = fragment($this->account, 'ours-1');

    expect(app(CommentAncestryResolver::class)->resolve($fragment))->toBeFalse();

    Http::assertNothingSent();
});
