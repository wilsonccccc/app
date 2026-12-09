<?php

use App\Support\SentryFingerprint;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\ExceptionDataBag;

function fingerprintFor(?\Throwable $exception): array
{
    $event = Event::createEvent();
    $hint = $exception ? EventHint::fromArray(['exception' => $exception]) : null;

    return SentryFingerprint::beforeSend($event, $hint)->getFingerprint();
}

function sentValueOf(string $message): string
{
    $event = Event::createEvent();
    $event->setExceptions([new ExceptionDataBag(new RuntimeException($message))]);

    return SentryFingerprint::beforeSend($event, null)->getExceptions()[0]->getValue();
}

function requestExceptionWith(int $status, array $body): RequestException
{
    return new RequestException(new Response(new Psr7Response($status, [], json_encode($body))));
}

it('appends status and meta graph error code', function () {
    $e = requestExceptionWith(400, ['error' => ['message' => '(#10) permission', 'code' => 10]]);

    expect(fingerprintFor($e))->toBe(['{{ default }}', 'http-400', '10']);
});

it('appends linkedin string error code', function () {
    $e = requestExceptionWith(500, ['status' => 500, 'code' => 'GATEWAY_INTERNAL_ERROR', 'message' => 'RestException']);

    expect(fingerprintFor($e))->toBe(['{{ default }}', 'http-500', 'GATEWAY_INTERNAL_ERROR']);
});

it('appends oauth token endpoint error string', function () {
    $e = requestExceptionWith(400, ['error' => 'invalid_grant', 'error_description' => 'expired']);

    expect(fingerprintFor($e))->toBe(['{{ default }}', 'http-400', 'invalid_grant']);
});

it('appends only the status when no error code exists', function () {
    $e = requestExceptionWith(500, ['message' => 'boom']);

    expect(fingerprintFor($e))->toBe(['{{ default }}', 'http-500']);
});

it('leaves non request exceptions untouched', function () {
    expect(fingerprintFor(new RuntimeException('nope')))->toBe([])
        ->and(fingerprintFor(null))->toBe([]);
});

it('redacts a page token from a timed out request url', function () {
    $value = sentValueOf(
        'cURL error 28: Operation timed out for https://graph.facebook.com/v22.0/123456789012345_987654321098765'
        .'/comments?fields=id%2Cmessage&access_token=EAAFakePageToken0000000000000000000000000&filter=stream'
    );

    expect($value)->toContain('access_token=[redacted]')
        ->and($value)->not->toContain('EAAFakePageToken')
        ->and($value)->toContain('filter=stream')
        ->and($value)->toContain('123456789012345_987654321098765');
});

/** The OAuth exchange is a GET too, and leaks the app secret rather than a page token. */
it('redacts the app secret and the authorization code from an oauth exchange url', function () {
    $value = sentValueOf(
        'cURL error 28 for https://graph.facebook.com/v22.0/oauth/access_token'
        .'?client_id=123&client_secret=abcdef123456&redirect_uri=https%3A%2F%2Fzilfu.app&code=AQD9xTopSecret'
    );

    expect($value)->toContain('client_secret=[redacted]')
        ->and($value)->toContain('code=[redacted]')
        ->and($value)->not->toContain('abcdef123456')
        ->and($value)->not->toContain('AQD9xTopSecret')
        ->and($value)->toContain('client_id=123');
});

/**
 * The response body a RequestException carries is what the fingerprint is built
 * from, and it names codes too. JSON is not query syntax, so it must survive.
 */
it('leaves an error code in a response body alone', function () {
    $value = sentValueOf('HTTP request returned status code 400: {"error":{"code":10,"error_code":190}}');

    expect($value)->toBe('HTTP request returned status code 400: {"error":{"code":10,"error_code":190}}');
});

it('still fingerprints an event it redacted', function () {
    $event = Event::createEvent();
    $event->setExceptions([new ExceptionDataBag(new RuntimeException('boom access_token=secret123'))]);

    $sent = SentryFingerprint::beforeSend($event, EventHint::fromArray([
        'exception' => requestExceptionWith(400, ['error' => ['code' => 10]]),
    ]));

    expect($sent->getFingerprint())->toBe(['{{ default }}', 'http-400', '10'])
        ->and($sent->getExceptions()[0]->getValue())->toBe('boom access_token=[redacted]');
});

it('cuts client connect tokens out of the request url', function () {
    $event = Event::createEvent();
    $event->setRequest(['url' => 'https://zilfu.test/connect/AbC123secret/threads?x=1', 'method' => 'GET']);

    $request = SentryFingerprint::beforeSend($event, null)->getRequest();

    expect($request['url'])->toBe('https://zilfu.test/connect/[token]/threads?x=1');
});

it('cuts picker tokens out but keeps the connect result page readable', function () {
    expect(sentValueOf('GET /oauth/import/tok-abc failed'))->toBe('GET /oauth/import/[token] failed')
        ->and(sentValueOf('GET /connect/done failed'))->toBe('GET /connect/done failed');
});

it('redacts connect tokens on performance transactions too', function () {
    $event = Event::createTransaction();
    $event->setRequest(['url' => 'https://zilfu.test/oauth/import/secret-tok', 'method' => 'GET']);

    expect(SentryFingerprint::beforeSendTransaction($event, null)->getRequest()['url'])
        ->toBe('https://zilfu.test/oauth/import/[token]');
});
