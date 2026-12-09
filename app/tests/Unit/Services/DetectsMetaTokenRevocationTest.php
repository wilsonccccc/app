<?php

use App\Services\Concerns\DetectsMetaTokenRevocation;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

function revocationDetector(): object
{
    return new class
    {
        use DetectsMetaTokenRevocation {
            isTokenRevoked as public;
        }
    };
}

function metaError(array $error, int $status = 400): RequestException
{
    return new RequestException(
        new Response(new Psr7Response($status, [], json_encode(['error' => $error])))
    );
}

it('detects an out-of-band meta revocation', function () {
    $e = metaError([
        'message' => 'Error validating access token: the session has been invalidated because the user changed their password.',
        'type' => 'OAuthException',
        'code' => 190,
        'error_subcode' => 460,
    ]);

    expect(revocationDetector()->isTokenRevoked($e))->toBeTrue();
});

it('detects a revoked token under the threads error type', function () {
    // Threads labels the same revocation "THApiException" where Graph says
    // "OAuthException".
    $e = metaError([
        'message' => 'Invalid OAuth 2.0 Access Token',
        'type' => 'THApiException',
        'code' => 190,
        'error_data' => [],
        'fbtrace_id' => 'AuH0PWm5tLnMcVzD6QpS8kR',
    ]);

    expect(revocationDetector()->isTokenRevoked($e))->toBeTrue();
});

it('ignores an auth-shaped body served with a 5xx', function () {
    $e = metaError([
        'message' => 'Invalid OAuth 2.0 Access Token',
        'type' => 'THApiException',
        'code' => 190,
        'error_data' => [],
        'fbtrace_id' => 'AuH0PWm5tLnMcVzD6QpS8kR',
    ], 500);

    expect(revocationDetector()->isTokenRevoked($e))->toBeFalse();
});

it('detects the threads authentication error shape', function (string $type) {
    $e = metaError([
        'message' => 'Authentication Error',
        'type' => $type,
        'code' => 100,
        'fbtrace_id' => 'A9Rt0z3DJ7Be_ERhGzR1gBT',
    ]);

    expect(revocationDetector()->isTokenRevoked($e))->toBeTrue();
})->with(['OAuthException', 'THApiException']);

it('ignores code 100 errors that are not authentication failures', function (string $message) {
    expect(revocationDetector()->isTokenRevoked(metaError(['message' => $message, 'type' => 'OAuthException', 'code' => 100])))->toBeFalse()
        ->and(revocationDetector()->isTokenRevoked(metaError(['message' => $message, 'type' => 'THApiException', 'code' => 100])))->toBeFalse();
})->with([
    '(#100) The value must be a valid insights metric',
    '(#100) Tried accessing nonexisting field (impressions) on node type (Post)',
]);

it('ignores other provider errors', function () {
    expect(revocationDetector()->isTokenRevoked(metaError(['message' => '(#10) permission', 'type' => 'OAuthException', 'code' => 10])))->toBeFalse()
        ->and(revocationDetector()->isTokenRevoked(metaError(['message' => 'Authentication Error', 'type' => 'GraphMethodException', 'code' => 100])))->toBeFalse()
        ->and(revocationDetector()->isTokenRevoked(metaError(['message' => 'nope', 'type' => 'GraphMethodException', 'code' => 190])))->toBeFalse()
        ->and(revocationDetector()->isTokenRevoked(new RuntimeException('boom')))->toBeFalse();
});
