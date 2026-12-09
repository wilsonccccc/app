<?php

use App\Http\Requests\Posts\CreatePostsRules;
use Illuminate\Support\Facades\Validator;

function validateComposerComment(array $socials, string $content): \Illuminate\Validation\Validator
{
    $items = array_map(fn (string $social, int $index): array => [
        'account_id' => $index + 1,
        'social' => $social,
        'main' => ['content' => 'Main post'],
    ], $socials, array_keys($socials));

    return Validator::make(
        [
            'space_id' => 1,
            'items' => $items,
            'comment' => ['content' => $content, 'delay_minutes' => 45],
        ],
        CreatePostsRules::rules(),
        CreatePostsRules::messages(),
    );
}

it('caps a threads-only comment at 500 characters', function () {
    expect(validateComposerComment(['threads'], str_repeat('a', 500))->errors()->has('comment.content'))
        ->toBeFalse();

    expect(validateComposerComment(['threads'], str_repeat('a', 501))->errors()->first('comment.content'))
        ->toBe('A follow-up comment cannot exceed 500 characters.');
});

it('allows 2200 characters on an instagram-only comment', function () {
    expect(validateComposerComment(['instagram'], str_repeat('a', 2200))->errors()->has('comment.content'))
        ->toBeFalse();

    expect(validateComposerComment(['instagram'], str_repeat('a', 2201))->errors()->first('comment.content'))
        ->toBe('A follow-up comment cannot exceed 2200 characters.');
});

it('allows 8000 characters on a facebook-only comment', function () {
    expect(validateComposerComment(['facebook'], str_repeat('a', 8000))->errors()->has('comment.content'))
        ->toBeFalse();
});

it('falls back to the tightest limit across a mixed selection', function () {
    expect(validateComposerComment(['instagram', 'threads'], str_repeat('a', 501))->errors()->first('comment.content'))
        ->toBe('A follow-up comment cannot exceed 500 characters.');
});

it('ignores socials that cannot take a follow-up comment', function () {
    expect(validateComposerComment(['instagram', 'tiktok'], str_repeat('a', 2200))->errors()->has('comment.content'))
        ->toBeFalse();
});

it('falls back to 500 when no selected social takes a comment', function () {
    expect(validateComposerComment(['tiktok'], str_repeat('a', 501))->errors()->first('comment.content'))
        ->toBe('A follow-up comment cannot exceed 500 characters.');
});
