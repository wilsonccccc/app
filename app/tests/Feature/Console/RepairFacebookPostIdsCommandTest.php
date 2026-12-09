<?php

use App\Enums\ScheduledCommentStatus;
use App\Models\Account;
use App\Models\Post;
use App\Models\ScheduledComment;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->account = Account::factory()->facebook()->create();
});

function fbStoredPost(Account $account, string $platformId): Post
{
    return Post::factory()->published()->create([
        'account_id' => $account->id,
        'user_id' => $account->space->user_id,
        'metadata' => ['platform_id' => $platformId],
    ]);
}

it('rewrites a bare video id to the post that carries it', function () {
    $post = fbStoredPost($this->account, '778899');

    Http::fake([
        'graph.facebook.com/v22.0/778899*' => Http::response(['post_id' => 'page-1_post-3']),
    ]);

    $this->artisan('posts:repair-facebook-ids')->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('page-1_post-3');
});

it('restores the page prefix when the stored id is the post stripped of it', function () {
    $this->account->update(['sid' => '702546486271301']);
    $post = fbStoredPost($this->account, '122188635182903739');

    Http::fake([
        'graph.facebook.com/v22.0/702546486271301_122188635182903739*' => Http::response([
            'id' => '702546486271301_122188635182903739',
        ]),
        // The bare form is what Graph refuses, which is why the video lookup the
        // command used to lead with cannot repair one of these.
        'graph.facebook.com/v22.0/122188635182903739*' => Http::response([
            'error' => ['message' => '(#12) singular statuses API is deprecated for versions v2.4 and higher'],
        ], 400),
    ]);

    $this->artisan('posts:repair-facebook-ids')->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('702546486271301_122188635182903739')
        ->and($post->platform_unavailable_at)->toBeNull();
});

it('re-aims an armed follow-up comment at the repaired id', function () {
    $this->account->update(['sid' => 'page-9']);
    $post = fbStoredPost($this->account, '778800');

    $armed = ScheduledComment::factory()->create([
        'post_id' => $post->id,
        'account_id' => $this->account->id,
        'user_id' => $post->user_id,
        'status' => ScheduledCommentStatus::Scheduled,
        'reply_to_platform_id' => '778800',
    ]);

    $published = ScheduledComment::factory()->create([
        'post_id' => $post->id,
        'account_id' => $this->account->id,
        'user_id' => $post->user_id,
        'status' => ScheduledCommentStatus::Published,
        'reply_to_platform_id' => '778800',
    ]);

    Http::fake([
        'graph.facebook.com/v22.0/778800*' => Http::response(['post_id' => 'page-9_post-42']),
    ]);

    $this->artisan('posts:repair-facebook-ids')->assertSuccessful();

    // The comment snapshots the parent's id when it arms, so repairing only the
    // post would leave it firing at an id Graph refuses.
    expect($armed->refresh()->reply_to_platform_id)->toBe('page-9_post-42')
        ->and($published->refresh()->reply_to_platform_id)->toBe('778800');
});

it('qualifies a bare post id resolved from a video node', function () {
    $this->account->update(['sid' => 'page-9']);
    $post = fbStoredPost($this->account, '778800');

    Http::fake([
        'graph.facebook.com/v22.0/778800*' => Http::response(['post_id' => 'post-42']),
    ]);

    $this->artisan('posts:repair-facebook-ids')->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('page-9_post-42');
});

it('leaves posts already stored under a composite post id alone', function () {
    $post = fbStoredPost($this->account, 'page-1_post-3');

    Http::fake();

    $this->artisan('posts:repair-facebook-ids')->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('page-1_post-3');
    Http::assertNothingSent();
});

it('marks a video Meta reports no post for as unavailable', function () {
    $post = fbStoredPost($this->account, '112233');

    Http::fake([
        'graph.facebook.com/v22.0/112233*' => Http::response(['id' => '112233']),
    ]);

    $this->artisan('posts:repair-facebook-ids')->assertSuccessful();

    // Nothing addressable exists, so stop polling it every four hours forever.
    expect($post->refresh()->platform_unavailable_at)->not->toBeNull()
        ->and($post->metadata['platform_id'])->toBe('112233');
});

it('writes nothing on a dry run', function () {
    $post = fbStoredPost($this->account, '445566');

    Http::fake([
        'graph.facebook.com/v22.0/445566*' => Http::response(['post_id' => 'page-1_post-7']),
    ]);

    $this->artisan('posts:repair-facebook-ids', ['--dry-run' => true])->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('445566');
});

it('leaves a failed lookup untouched rather than guessing', function () {
    $post = fbStoredPost($this->account, '990011');

    Http::fake([
        'graph.facebook.com/v22.0/990011*' => Http::response(['error' => 'nope'], 400),
    ]);

    $this->artisan('posts:repair-facebook-ids')->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('990011')
        ->and($post->platform_unavailable_at)->toBeNull();
});

it('only touches the account it was given', function () {
    $other = Account::factory()->facebook()->create();

    $mine = fbStoredPost($this->account, '111');
    $theirs = fbStoredPost($other, '222');

    Http::fake([
        'graph.facebook.com/v22.0/111*' => Http::response(['post_id' => 'page-1_post-1']),
        'graph.facebook.com/v22.0/222*' => Http::response(['post_id' => 'page-2_post-2']),
    ]);

    $this->artisan('posts:repair-facebook-ids', ['--account' => $this->account->id])->assertSuccessful();

    expect($mine->refresh()->metadata['platform_id'])->toBe('page-1_post-1')
        ->and($theirs->refresh()->metadata['platform_id'])->toBe('222');
});

it('ignores posts on other socials', function () {
    $threads = Account::factory()->create(['social' => 'threads']);
    $post = fbStoredPost($threads, '333');

    Http::fake();

    $this->artisan('posts:repair-facebook-ids')->assertSuccessful();

    expect($post->refresh()->metadata['platform_id'])->toBe('333');
    Http::assertNothingSent();
});
