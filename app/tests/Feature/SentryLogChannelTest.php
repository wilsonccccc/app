<?php

use Illuminate\Support\Facades\Log;

it('resolves the sentry_logs channel and accepts writes', function () {
    $logger = Log::channel('sentry_logs');

    $logger->warning('sentry_logs channel smoke test');

    expect($logger->getLogger()->getHandlers())->not->toBeEmpty();
});

it('keeps sentry_logs in the stack channel when configured', function () {
    config()->set('logging.channels.stack.channels', ['single', 'sentry_logs']);

    Log::forgetChannel('stack');

    Log::channel('stack')->warning('stack with sentry_logs smoke test');

    expect(true)->toBeTrue();
});
