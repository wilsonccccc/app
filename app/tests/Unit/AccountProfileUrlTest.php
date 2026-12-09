<?php

use App\Models\Account;

uses(Tests\TestCase::class);

it('builds the profile url from the username on handle-based platforms', function (string $social, string $handler, string $expected) {
    $account = new Account(['social' => $social, 'handler' => $handler]);

    expect($account->profile_url)->toBe($expected);
})->with([
    ['threads', 'acmekitchen', 'https://www.threads.net/@acmekitchen'],
    ['instagram', 'acmekitchen', 'https://www.instagram.com/acmekitchen/'],
    ['tiktok', 'acmekitchen', 'https://www.tiktok.com/@acmekitchen'],
    ['pinterest', 'acmekitchen', 'https://www.pinterest.com/acmekitchen/'],
    ['youtube', 'acmekitchen', 'https://www.youtube.com/@acmekitchen'],
    ['x', 'acmekitchen', 'https://x.com/acmekitchen'],
]);

/**
 * A channel that never claimed a handle has no customUrl, so the driver stores
 * its id under both keys — which is how the two are told apart. Guessing from
 * the string's shape instead ("starts with UC, 24 characters") sent a real
 * handle of that shape to a /channel/ URL that 404s, and YouTube handles allow
 * exactly those characters at exactly that length.
 */
it('addresses a youtube channel by id only when the handler is the channel id', function () {
    $unclaimed = new Account([
        'social' => 'youtube',
        'sid' => 'UCabcdefghijklmnopqrstuv',
        'handler' => 'UCabcdefghijklmnopqrstuv',
    ]);

    $handleThatLooksLikeAnId = new Account([
        'social' => 'youtube',
        'sid' => 'UCabcdefghijklmnopqrstuv',
        'handler' => 'UCookingWithMomAndDad12',
    ]);

    expect($unclaimed->profile_url)->toBe('https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv')
        ->and($handleThatLooksLikeAnId->profile_url)->toBe('https://www.youtube.com/@UCookingWithMomAndDad12');
});

it('strips a leading @ from the stored username', function () {
    $account = new Account(['social' => 'x', 'handler' => '@acmekitchen']);

    expect($account->profile_url)->toBe('https://x.com/acmekitchen');
});

it('addresses a facebook page by its page id, since the handler holds a display name', function () {
    $account = new Account(['social' => 'facebook', 'handler' => 'Acme Studio', 'sid' => '102938475']);

    expect($account->profile_url)->toBe('https://www.facebook.com/102938475');
});

it('addresses a linkedin organization by its urn id', function () {
    $account = new Account([
        'social' => 'linkedin',
        'handler' => 'Acme Kitchen',
        'sid' => 'urn:li:organization:4820193',
    ]);

    expect($account->profile_url)->toBe('https://www.linkedin.com/company/4820193/');
});

it('has no profile url for a linkedin personal profile', function () {
    $account = new Account([
        'social' => 'linkedin',
        'handler' => 'Ada Lovelace',
        'sid' => 'urn:li:person:AbC123',
    ]);

    expect($account->profile_url)->toBeNull();
});

it('has no profile url when the handler is not a usable handle', function (?string $handler) {
    $account = new Account(['social' => 'tiktok', 'handler' => $handler]);

    expect($account->profile_url)->toBeNull();
})->with([
    'a tiktok display-name fallback' => ['Acme Kitchen'],
    'an empty handler' => [''],
    'a missing handler' => [null],
]);
