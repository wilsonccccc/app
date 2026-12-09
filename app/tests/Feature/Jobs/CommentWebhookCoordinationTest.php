<?php

use App\Jobs\SubscribeFacebookWebhooks;
use App\Jobs\SubscribeInstagramWebhooks;
use App\Models\Account;
use App\Services\Comments\UnsubscribeCommentWebhooks;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Support\Facades\Http;

it('discards a serialized subscription job when its account was deleted before restoration', function (string $social, string $jobClass) {
    Http::fake();
    $account = Account::factory()->{$social}()->create();
    $data = ['commandName' => $jobClass, 'command' => serialize(new $jobClass($account))];
    $account->delete();

    $queueJob = Mockery::mock(Job::class);
    $queueJob->shouldReceive('resolveQueuedJobClass')->once()->andReturn($jobClass);
    $queueJob->shouldReceive('delete')->once();
    $queueJob->shouldNotReceive('fail');
    $queueJob->shouldNotReceive('release');

    app(CallQueuedHandler::class)->call($queueJob, $data);

    Http::assertNothingSent();
})->with([
    ['facebook', SubscribeFacebookWebhooks::class],
    ['instagram', SubscribeInstagramWebhooks::class],
]);

it('subscribes a reconnect only after an in-flight unsubscribe finishes', function (string $social, string $jobClass) {
    $old = Account::factory()->{$social}()->create();
    $old->delete();
    $reconnectJob = null;
    $methods = [];

    Http::fake(function ($request) use ($old, $social, $jobClass, &$reconnectJob, &$methods) {
        $methods[] = $request->method();
        if ($request->method() === 'DELETE') {
            $replacement = Account::factory()->{$social}()->create(['sid' => $old->sid]);
            $reconnectJob = (new $jobClass($replacement))->withFakeQueueInteractions();
            $reconnectJob->handle();
            $reconnectJob->assertReleased(10);
        }

        return Http::response(['success' => true]);
    });

    app(UnsubscribeCommentWebhooks::class)->handle($old);
    expect($methods)->toBe(['DELETE']);

    $reconnectJob->handle();

    expect($methods)->toBe(['DELETE', 'POST']);
})->with([
    ['facebook', SubscribeFacebookWebhooks::class],
    ['instagram', SubscribeInstagramWebhooks::class],
]);

it('skips cleanup when a subscription is already in flight', function (string $social, string $jobClass) {
    $account = Account::factory()->{$social}()->create();
    $methods = [];
    Http::fake(function ($request) use ($account, &$methods) {
        $methods[] = $request->method();
        if ($request->method() === 'POST') {
            $account->delete();
            app(UnsubscribeCommentWebhooks::class)->handle($account);
        }

        return Http::response(['success' => true]);
    });

    (new $jobClass($account))->handle();

    expect($methods)->toBe(['POST']);
})->with([
    ['facebook', SubscribeFacebookWebhooks::class],
    ['instagram', SubscribeInstagramWebhooks::class],
]);

it('does not resubscribe a deleted or disconnected account from a stale job', function (string $social, string $jobClass, string $state) {
    Http::fake();
    $account = Account::factory()->{$social}()->create();
    $job = new $jobClass($account);
    $fresh = $account->fresh();
    if ($state === 'deleted') {
        $fresh->delete();
    } else {
        $fresh->update(['disconnected_at' => now()]);
    }

    $job->handle();

    Http::assertNothingSent();
})->with([
    ['facebook', SubscribeFacebookWebhooks::class],
    ['instagram', SubscribeInstagramWebhooks::class],
])->with(['deleted', 'disconnected']);

it('releases the subscription lock after a network failure', function (string $social, string $jobClass) {
    $account = Account::factory()->{$social}()->create();
    Http::fake(['*' => Http::failedConnection()]);

    expect(fn () => (new $jobClass($account))->handle())
        ->toThrow(Illuminate\Http\Client\ConnectionException::class);

    Http::fake(['*' => Http::response(['success' => true])]);
    $account->delete();
    app(UnsubscribeCommentWebhooks::class)->handle($account);

    Http::assertSent(fn ($request) => $request->method() === 'DELETE');
})->with([
    ['facebook', SubscribeFacebookWebhooks::class],
    ['instagram', SubscribeInstagramWebhooks::class],
]);
