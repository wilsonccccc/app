<?php

use App\Jobs\FetchPostAnalytics;
use App\Jobs\ImportRecentPosts;
use App\Jobs\PublishCommentReply;
use App\Jobs\SyncAccountComments;
use App\Models\Account;
use App\Models\CommentReply;
use Illuminate\Support\Facades\Queue;

it('sends bulk platform syncs to the sync queue', function () {
    Queue::fake();

    $account = Account::factory()->threads()->create();

    SyncAccountComments::dispatch($account);
    FetchPostAnalytics::dispatch($account);
    FetchPostAnalytics::dispatch($account, [1, 2]);
    ImportRecentPosts::dispatch($account);

    Queue::assertPushedOn('sync', SyncAccountComments::class);
    Queue::assertPushedOn('sync', ImportRecentPosts::class);
    Queue::assertPushed(FetchPostAnalytics::class, 2);
    Queue::assertNotPushed(FetchPostAnalytics::class, fn (FetchPostAnalytics $job): bool => $job->queue !== 'sync');
});

it('sends inbox replies to the publishing queue', function () {
    Queue::fake();

    PublishCommentReply::dispatch(CommentReply::factory()->create());

    Queue::assertPushedOn('publishing', PublishCommentReply::class);
});
