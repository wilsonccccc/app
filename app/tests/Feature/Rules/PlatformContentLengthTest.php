<?php

use App\Http\Requests\Posts\CreatePostsRules;
use Illuminate\Support\Facades\Validator;

function validatePostsPayload(array $items): \Illuminate\Validation\Validator
{
    return Validator::make(
        ['space_id' => 1, 'items' => $items],
        CreatePostsRules::rules(),
        CreatePostsRules::messages(),
    );
}

it('passes when threads content is within 500 chars', function () {
    $v = validatePostsPayload([
        [
            'account_id' => 1,
            'social' => 'threads',
            'main' => ['content' => str_repeat('a', 500)],
        ],
    ]);

    expect($v->errors()->has('items.0.main.content'))->toBeFalse();
});

it('fails when threads content exceeds 500 chars', function () {
    $v = validatePostsPayload([
        [
            'account_id' => 1,
            'social' => 'threads',
            'main' => ['content' => str_repeat('a', 501)],
        ],
    ]);

    expect($v->errors()->first('items.0.main.content'))
        ->toBe('Content for threads cannot exceed 500 characters.');
});

it('fails when x content exceeds 280 chars', function () {
    $v = validatePostsPayload([
        [
            'account_id' => 1,
            'social' => 'x',
            'main' => ['content' => str_repeat('a', 281)],
        ],
    ]);

    expect($v->errors()->first('items.0.main.content'))
        ->toBe('Content for x cannot exceed 280 characters.');
});

it('uses x weighted character counting for emoji', function () {
    $content = <<<'TEXT'
Day 35/100: Building Zilfu in public

🚢 Shipped something: ✅
💬 Replied to every comment: ✅
🗣️ Talked to a user: ❌
✍️ Posted content: ✅
🚶 Took a walk: ✅
📱 Screen time under 8h: ❌

Honest note: Shipped early, spent the rest fixing what I shipped.

🎯 Road to 1000 followers
TEXT;

    expect(mb_strlen($content))->toBe(270);

    $v = validatePostsPayload([
        [
            'account_id' => 1,
            'social' => 'x',
            'main' => ['content' => $content],
        ],
    ]);

    expect($v->errors()->first('items.0.main.content'))
        ->toBe('Content for x cannot exceed 280 characters.');
});

it('treats a composed emoji as two x characters', function () {
    $v = validatePostsPayload([
        [
            'account_id' => 1,
            'social' => 'x',
            'main' => ['content' => str_repeat('a', 278).'🗣️'],
        ],
    ]);

    expect($v->errors()->has('items.0.main.content'))->toBeFalse();
});

it('passes when content is at exactly the limit', function () {
    $v = validatePostsPayload([
        [
            'account_id' => 1,
            'social' => 'threads',
            'main' => ['content' => str_repeat('a', 500)],
        ],
        [
            'account_id' => 2,
            'social' => 'x',
            'main' => ['content' => str_repeat('b', 280)],
        ],
    ]);

    expect($v->errors()->has('items.0.main.content'))->toBeFalse()
        ->and($v->errors()->has('items.1.main.content'))->toBeFalse();
});

it('applies the parent item social to children content', function () {
    $v = validatePostsPayload([
        [
            'account_id' => 1,
            'social' => 'x',
            'main' => ['content' => 'parent'],
            'children' => [
                ['content' => str_repeat('a', 281)],
            ],
        ],
    ]);

    expect($v->errors()->first('items.0.children.0.content'))
        ->toBe('Content for x cannot exceed 280 characters.');
});

it('rejects unknown social platforms via SupportedSocial', function () {
    $v = validatePostsPayload([
        [
            'account_id' => 1,
            'social' => 'mastodon',
            'main' => ['content' => 'short'],
        ],
    ]);

    expect($v->errors()->first('items.0.social'))->toBe('Unsupported social platform.')
        ->and($v->errors()->has('items.0.main.content'))->toBeFalse();
});

/**
 * YouTube's snippet.description caps at 5000 bytes; we count characters, which
 * is the same number until the description is multibyte and then slightly more
 * permissive than YouTube itself. A description over the ceiling is refused
 * here rather than by a 400 hours later.
 */
it('fails when youtube content exceeds 5000 chars', function () {
    $v = validatePostsPayload([
        [
            'account_id' => 1,
            'social' => 'youtube',
            'main' => ['content' => str_repeat('a', 5001), 'media' => [['url' => 'https://cdn.test/v.mp4', 'type' => 'video']]],
            'metadata' => ['title' => 'Launch day'],
        ],
    ]);

    expect($v->errors()->first('items.0.main.content'))
        ->toBe('Content for youtube cannot exceed 5000 characters.');
});

it('passes youtube content at exactly 5000 chars', function () {
    $v = validatePostsPayload([
        [
            'account_id' => 1,
            'social' => 'youtube',
            'main' => ['content' => str_repeat('a', 5000), 'media' => [['url' => 'https://cdn.test/v.mp4', 'type' => 'video']]],
            'metadata' => ['title' => 'Launch day'],
        ],
    ]);

    expect($v->errors()->has('items.0.main.content'))->toBeFalse();
});
