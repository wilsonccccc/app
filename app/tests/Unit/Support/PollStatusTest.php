<?php

use App\Support\PollStatus;

it('resolves immediately on first attempt', function () {
    $result = PollStatus::request(fn () => ['status' => 'done'])
        ->onResolve(fn () => 'success')
        ->onFail(fn () => throw new RuntimeException('fail'))
        ->start();

    expect($result)->toBeNull();
});

it('returns onSuccess value on first attempt', function () {
    $result = PollStatus::request(fn () => ['value' => 42])
        ->onResolve(fn () => 'success')
        ->onFail(fn () => throw new RuntimeException('fail'))
        ->onSuccess(fn (array $r) => $r['value'])
        ->start();

    expect($result)->toBe(42);
});

it('succeeds after retries', function () {
    $counter = 0;

    $result = PollStatus::request(function () use (&$counter) {
        $counter++;

        return ['attempt' => $counter];
    })
        ->onResolve(fn (array $r) => $r['attempt'] >= 3 ? 'success' : null)
        ->onFail(fn () => throw new RuntimeException('fail'))
        ->onSuccess(fn (array $r) => $r['attempt'])
        ->every(0)
        ->start();

    expect($result)->toBe(3);
});

it('throws on failure with correct message', function () {
    PollStatus::request(fn () => ['error' => 'bad input'])
        ->onResolve(fn () => 'failed')
        ->onFail(fn (array $r) => throw new RuntimeException("Request failed: {$r['error']}"))
        ->every(0)
        ->start();
})->throws(RuntimeException::class, 'Request failed: bad input');

it('throws on timeout after max attempts', function () {
    $counter = 0;

    PollStatus::request(function () use (&$counter) {
        $counter++;

        return [];
    })
        ->onResolve(fn () => null)
        ->onFail(fn () => throw new RuntimeException('fail'))
        ->attempts(5)
        ->every(0)
        ->timeout(fn () => throw new RuntimeException('Polling timed out'))
        ->start();
})->throws(RuntimeException::class, 'Polling timed out');

it('uses default timeout message when none provided', function () {
    PollStatus::request(fn () => [])
        ->onResolve(fn () => null)
        ->onFail(fn () => throw new RuntimeException('fail'))
        ->attempts(1)
        ->every(0)
        ->start();
})->throws(RuntimeException::class, 'Poll timed out');
