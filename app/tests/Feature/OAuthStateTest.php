<?php

use App\Services\OAuth\OAuthState;

it('encodes and decodes state', function () {
    $state = OAuthState::encode('threads', 42, 1);
    $decoded = OAuthState::decode($state);

    expect($decoded)->toBe([
        'social' => 'threads',
        'space_id' => 42,
        'user_id' => 1,
        'link_id' => null,
        'redirect_to' => null,
        'code_verifier' => null,
        'reconnect_sid' => null,
    ]);
});

it('preserves redirect_to', function () {
    $state = OAuthState::encode('threads', 42, 1, '/back-here');
    $decoded = OAuthState::decode($state);

    expect($decoded['redirect_to'])->toBe('/back-here');
});

it('round-trips a connect link state with no user', function () {
    $decoded = OAuthState::decode(OAuthState::encodeForLink('threads', 42, 9));

    expect($decoded['user_id'])->toBeNull()
        ->and($decoded['link_id'])->toBe(9)
        ->and($decoded['space_id'])->toBe(42)
        ->and($decoded['reconnect_sid'])->toBeNull();
});

it('rejects a state naming both a user and a link', function () {
    OAuthState::decode(Illuminate\Support\Facades\Crypt::encryptString(json_encode([
        'social' => 'threads', 'space_id' => 1, 'user_id' => 1, 'link_id' => 1,
    ])));
})->throws(InvalidArgumentException::class);

it('rejects a state naming no actor', function () {
    OAuthState::decode(Illuminate\Support\Facades\Crypt::encryptString(json_encode([
        'social' => 'threads', 'space_id' => 1,
    ])));
})->throws(InvalidArgumentException::class);

it('throws on tampered state', function () {
    OAuthState::decode('not-a-real-encrypted-payload');
})->throws(InvalidArgumentException::class);

it('round-trips a code verifier', function () {
    $state = OAuthState::encode('x', 7, 1, null, 'verifier-xyz');
    $decoded = OAuthState::decode($state);

    expect($decoded['code_verifier'])->toBe('verifier-xyz');
});

it('decodes a state carrying every field', function () {
    $state = OAuthState::encode('x', 7, 1, '/redirect-here', 'verifier-abc', 'sid-789');
    $decoded = OAuthState::decode($state);

    expect($decoded)->toBe([
        'social' => 'x',
        'space_id' => 7,
        'user_id' => 1,
        'link_id' => null,
        'redirect_to' => '/redirect-here',
        'code_verifier' => 'verifier-abc',
        'reconnect_sid' => 'sid-789',
    ]);
});

it('round-trips a reconnect sid', function () {
    $state = OAuthState::encode('threads', 42, 1, null, null, 'sid-123');
    $decoded = OAuthState::decode($state);

    expect($decoded['reconnect_sid'])->toBe('sid-123');
});

/**
 * X rejects a `state` longer than 500 characters with its own error page, so
 * the encoded payload has a hard budget the worst realistic flow must fit in:
 * a reconnect that also carries the longest redirect_to validation allows (64).
 */
it('keeps the encoded state inside the 500 character limit X enforces', function () {
    $state = OAuthState::encode('x', 999999, 999999, '/'.str_repeat('a', 63), null, '1234567890123456789');

    expect(strlen($state))->toBeLessThan(500);
});
