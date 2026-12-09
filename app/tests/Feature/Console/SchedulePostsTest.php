<?php

use App\Jobs\PublishPost;
use App\Models\Account;
use App\Models\Post;
use Illuminate\Support\Facades\Queue;

it('dispatches a publish job for each due scheduled post', function () {
    Queue::fake();

    $account = Account::factory()->threads()->create();

    Post::factory()->create([
        'account_id' => $account->id,
        'cluster_id' => 'cluster-1',
        'scheduled_at' => now()->subMinute(),
    ]);

    Post::factory()->create([
        'account_id' => $account->id,
        'cluster_id' => 'cluster-2',
        'scheduled_at' => now()->subHour(),
    ]);

    $this->artisan('posts:schedule')
        ->expectsOutputToContain('Dispatched 2 post(s)')
        ->assertSuccessful();

    Queue::assertPushed(PublishPost::class, 2);
    Queue::assertPushedOn('publishing', PublishPost::class);
    Queue::assertNotPushed(PublishPost::class, fn (PublishPost $job): bool => $job->queue !== 'publishing');
});

it('skips posts scheduled in the future', function () {
    Queue::fake();

    $account = Account::factory()->threads()->create();

    Post::factory()->create([
        'account_id' => $account->id,
        'scheduled_at' => now()->addHour(),
    ]);

    $this->artisan('posts:schedule')
        ->expectsOutputToContain('Dispatched 0 post(s)')
        ->assertSuccessful();

    Queue::assertNotPushed(PublishPost::class);
});

it('skips draft posts', function () {
    Queue::fake();

    $account = Account::factory()->threads()->create();

    Post::factory()->draft()->create([
        'account_id' => $account->id,
    ]);

    $this->artisan('posts:schedule')
        ->expectsOutputToContain('Dispatched 0 post(s)')
        ->assertSuccessful();

    Queue::assertNotPushed(PublishPost::class);
});

it('dispatches one job per due root post sharing a cluster', function () {
    Queue::fake();

    $account = Account::factory()->threads()->create();
    $clusterId = 'shared-cluster';

    Post::factory()->count(3)->create([
        'account_id' => $account->id,
        'cluster_id' => $clusterId,
        'scheduled_at' => now()->subMinute(),
    ]);

    $this->artisan('posts:schedule')
        ->expectsOutputToContain('Dispatched 3 post(s)')
        ->assertSuccessful();

    Queue::assertPushed(PublishPost::class, 3);
});

it('ignores child posts when finding due posts', function () {
    Queue::fake();

    $account = Account::factory()->threads()->create();

    $parent = Post::factory()->create([
        'account_id' => $account->id,
        'scheduled_at' => now()->addHour(),
    ]);

    Post::factory()->create([
        'account_id' => $account->id,
        'cluster_id' => $parent->cluster_id,
        'parent_id' => $parent->id,
        'user_id' => $parent->user_id,
        'scheduled_at' => now()->subMinute(),
    ]);

    $this->artisan('posts:schedule')
        ->expectsOutputToContain('Dispatched 0 post(s)')
        ->assertSuccessful();

    Queue::assertNotPushed(PublishPost::class);
});

it('does not queue a second publish job for a post whose job is still pending', function () {
    Queue::fake();

    $account = Account::factory()->threads()->create();

    Post::factory()->create([
        'account_id' => $account->id,
        'scheduled_at' => now()->subMinute(),
    ]);

    $this->artisan('posts:schedule')->assertSuccessful();
    $this->artisan('posts:schedule')->assertSuccessful();

    Queue::assertPushed(PublishPost::class, 1);
});
