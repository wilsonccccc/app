<?php

use App\Rules\SupportedSocial;
use Illuminate\Support\Facades\Validator;

function validateSocial(mixed $value): \Illuminate\Validation\Validator
{
    return Validator::make(['social' => $value], ['social' => [new SupportedSocial]]);
}

it('passes for each known platform', function (string $social) {
    expect(validateSocial($social)->errors()->has('social'))->toBeFalse();
})->with(['threads', 'x', 'instagram', 'linkedin', 'tiktok', 'facebook', 'pinterest', 'youtube']);

it('fails for unknown platforms', function () {
    expect(validateSocial('mastodon')->errors()->first('social'))
        ->toBe('Unsupported social platform.');
});

it('no-ops on non-string values so the string rule owns type errors', function () {
    expect(validateSocial(42)->errors()->has('social'))->toBeFalse();
});
