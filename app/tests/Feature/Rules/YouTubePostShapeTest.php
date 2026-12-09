<?php

use App\Rules\YouTubePostShape;
use Illuminate\Support\Facades\Validator;

/**
 * Registered here rather than pulled from CreatePostsRules: the rule's
 * registration on `items.*.social` is a shared-file edit this change does not
 * own, so the tests pin the rule's own behaviour against the real payload
 * shape — content and media nested under `main`, metadata beside it.
 */
function validateYouTubeShape(array $items): Illuminate\Validation\Validator
{
    return Validator::make(
        ['space_id' => 1, 'items' => $items],
        ['items.*.social' => ['required', 'string', new YouTubePostShape]],
    );
}

function youTubeItem(array $overrides = []): array
{
    return array_replace_recursive([
        'account_id' => 1,
        'social' => 'youtube',
        'main' => [
            'content' => 'A description',
            'media' => [['url' => 'https://cdn.example.com/clip.mp4', 'type' => 'video']],
        ],
        'metadata' => ['title' => 'My video'],
    ], $overrides);
}

it('passes a youtube item with a video and a title', function () {
    expect(validateYouTubeShape([youTubeItem()])->errors()->has('items.0.social'))->toBeFalse();
});

it('fails a youtube item with no video', function () {
    $item = youTubeItem();
    $item['main']['media'] = [['url' => 'https://cdn.example.com/cover.jpg', 'type' => 'image']];

    expect(validateYouTubeShape([$item])->errors()->get('items.0.social'))
        ->toContain('A YouTube post needs a video.');
});

it('fails a youtube item carrying a second video', function () {
    $item = youTubeItem();
    $item['main']['media'] = [
        ['url' => 'https://cdn.example.com/clip.mp4', 'type' => 'video'],
        ['url' => 'https://cdn.example.com/outtake.mp4', 'type' => 'video'],
    ];

    expect(validateYouTubeShape([$item])->errors()->get('items.0.social'))
        ->toContain('A YouTube post takes one video and nothing else. Remove the other attachments, or take the YouTube account off this post.');
});

/**
 * The composer sends one media list to every item, so a post going to YouTube
 * and Instagram at once carries whatever Instagram wanted. The video would
 * publish and the image would vanish without a word.
 */
it('fails a youtube item carrying a video and an image', function () {
    $item = youTubeItem();
    $item['main']['media'] = [
        ['url' => 'https://cdn.example.com/clip.mp4', 'type' => 'video'],
        ['url' => 'https://cdn.example.com/cover.jpg', 'type' => 'image'],
    ];

    expect(validateYouTubeShape([$item])->errors()->get('items.0.social'))
        ->toContain('A YouTube post takes one video and nothing else. Remove the other attachments, or take the YouTube account off this post.');
});

it('says the post needs a video rather than complaining about the count when none is a video', function () {
    $item = youTubeItem();
    $item['main']['media'] = [
        ['url' => 'https://cdn.example.com/cover.jpg', 'type' => 'image'],
        ['url' => 'https://cdn.example.com/second.jpg', 'type' => 'image'],
    ];

    expect(validateYouTubeShape([$item])->errors()->get('items.0.social'))
        ->toContain('A YouTube post needs a video.')
        ->not->toContain('A YouTube post takes one video and nothing else. Remove the other attachments, or take the YouTube account off this post.');
});

it('fails a youtube item with no media key at all', function () {
    $item = youTubeItem();
    unset($item['main']['media']);

    expect(validateYouTubeShape([$item])->errors()->get('items.0.social'))
        ->toContain('A YouTube post needs a video.');
});

it('fails a youtube item whose metadata bag is missing entirely', function () {
    $item = youTubeItem();
    unset($item['metadata']);

    expect(validateYouTubeShape([$item])->errors()->get('items.0.social'))
        ->toContain('A YouTube post needs a video title.');
});

it('fails a blank title', function () {
    $item = youTubeItem();
    $item['metadata']['title'] = '   ';

    expect(validateYouTubeShape([$item])->errors()->get('items.0.social'))
        ->toContain('A YouTube post needs a video title.');
});

it('fails a title containing an angle bracket', function () {
    $item = youTubeItem();
    $item['metadata']['title'] = 'Best <b>video</b> ever';

    expect(validateYouTubeShape([$item])->errors()->get('items.0.social'))
        ->toContain('A YouTube title cannot contain < or >.');
});

it('fails a description containing an angle bracket', function () {
    $item = youTubeItem();
    $item['main']['content'] = 'Read more -> here';

    expect(validateYouTubeShape([$item])->errors()->get('items.0.social'))
        ->toContain('A YouTube description cannot contain < or >.');
});

it('resolves the right item when several are posted at once', function () {
    $errors = validateYouTubeShape([
        youTubeItem(),
        youTubeItem(['metadata' => ['title' => '']]),
    ])->errors();

    expect($errors->has('items.0.social'))->toBeFalse()
        ->and($errors->get('items.1.social'))->toContain('A YouTube post needs a video title.');
});

it('stays inert for every other platform', function () {
    $items = array_map(fn (string $social) => [
        'account_id' => 1,
        'social' => $social,
        'main' => ['content' => 'No video, no title, angle brackets <here>'],
    ], ['threads', 'x', 'instagram', 'linkedin', 'tiktok', 'facebook', 'pinterest']);

    $errors = validateYouTubeShape($items)->errors();

    foreach (array_keys($items) as $index) {
        expect($errors->has("items.{$index}.social"))->toBeFalse();
    }
});

/**
 * A child would publish as nothing at all: the driver ignores $replyToId and a
 * child carries neither a video nor a title, so PublishPost publishes the
 * parent and throws on the child — and its retry, finding the parent already
 * Published, returns at the status guard and ends the job green with the child
 * left sitting in Processing.
 */
it('fails a youtube item carrying a thread', function () {
    $item = youTubeItem();
    $item['children'] = [['content' => 'Part two']];

    expect(validateYouTubeShape([$item])->errors()->get('items.0.social'))
        ->toContain('A YouTube post cannot be a thread. Remove the extra parts, or take the YouTube account off this post.');
});

it('passes a youtube item whose children key is empty or absent', function () {
    $errors = validateYouTubeShape([
        youTubeItem(['children' => []]),
        youTubeItem(['children' => null]),
    ])->errors();

    expect($errors->has('items.0.social'))->toBeFalse()
        ->and($errors->has('items.1.social'))->toBeFalse();
});

it('leaves a thread alone on a platform that can publish one', function () {
    $errors = validateYouTubeShape([[
        'account_id' => 1,
        'social' => 'threads',
        'main' => ['content' => 'Part one'],
        'children' => [['content' => 'Part two']],
    ]])->errors();

    expect($errors->has('items.0.social'))->toBeFalse();
});
