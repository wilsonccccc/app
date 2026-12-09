<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use Illuminate\Support\Facades\Storage;

/**
 * A YouTube post that cannot exist is refused at request time rather than hours
 * later at publish time. The driver still refuses the same two things as a
 * backstop, but a RuntimeException thrown inside PublishPost escapes the job's
 * own handling: it burns all three attempts and three Sentry events on a
 * verdict that cannot change, and leaves the person who wrote the post looking
 * at a failed row instead of a form error.
 */
beforeEach(function () {
    Storage::fake('s3');

    $this->space = Space::factory()->create();
    $this->account = Account::factory()->for($this->space)->youtube()->create();

    $path = "uploads/{$this->space->user->id}/clip.mp4";
    Storage::disk('s3')->put($path, fakeMp4(1080, 1920, seconds: 30));
    $this->videoUrl = Storage::disk('s3')->url($path);

    $cover = "uploads/{$this->space->user->id}/cover.jpg";
    Storage::disk('s3')->put($cover, fakeJpeg(1080, 1080));
    $this->imageUrl = Storage::disk('s3')->url($cover);
});

function youtubePayload(array $item = []): array
{
    return [
        'at' => now()->addHour()->getTimestampMs(),
        'is_draft' => false,
        'space_id' => test()->space->id,
        'items' => [
            array_replace_recursive([
                'account_id' => test()->account->id,
                'social' => 'youtube',
                'main' => [
                    'content' => 'Behind the scenes of the winter menu.',
                    'media' => [['url' => test()->videoUrl, 'type' => 'video']],
                ],
                'metadata' => ['title' => 'Winter menu, start to finish'],
            ], $item),
        ],
    ];
}

function postYouTube(array $payload): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->space->user)
        ->withCookie('space_id', (string) test()->space->id)
        ->post('/spaces/'.test()->space->id.'/posts', $payload);
}

function youtubePostOnTheCalendar(): Post
{
    return Post::factory()
        ->for(test()->space->user)
        ->for(test()->account)
        ->create([
            'status' => App\Enums\PostStatus::Scheduled,
            'scheduled_at' => now()->addHour(),
            'metadata' => ['title' => 'Winter menu'],
        ]);
}

function putYouTubePost(Post $post, array $payload): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->space->user)
        ->withCookie('space_id', (string) test()->space->id)
        ->put('/spaces/'.test()->space->id.'/posts/'.$post->id, $payload);
}

it('accepts a youtube post carrying a video and a title', function () {
    postYouTube(youtubePayload())->assertRedirect()->assertSessionHasNoErrors();

    expect($this->account->posts()->count())->toBe(1);
});

/**
 * The body is the video description on YouTube, and an empty one is ordinary —
 * a Short is usually posted with a title and nothing else. `required` refused
 * it with "Write something to post.", which names neither YouTube nor the
 * description; the driver has always handled an absent one, and
 * `snippet.description` is optional on `videos.insert`.
 */
it('accepts a youtube post with a title and no description', function () {
    $payload = youtubePayload();
    $payload['items'][0]['main']['content'] = '';

    postYouTube($payload)->assertRedirect()->assertSessionHasNoErrors();

    expect($this->account->posts()->count())->toBe(1)
        ->and($this->account->posts()->first()->content)->toBe('');
});

/** Absent, not merely blank: the API and MCP shapes can omit the key outright. */
it('accepts a youtube post that omits the description key', function () {
    $payload = youtubePayload();
    unset($payload['items'][0]['main']['content']);

    postYouTube($payload)->assertRedirect()->assertSessionHasNoErrors();

    expect($this->account->posts()->count())->toBe(1);
});

/** Every other network still has to say something. */
it('still refuses an empty body on a network that is not youtube', function () {
    $threads = Account::factory()->for($this->space)->create(['social' => 'threads']);

    postYouTube([
        'at' => now()->addHour()->getTimestampMs(),
        'is_draft' => false,
        'space_id' => $this->space->id,
        'items' => [[
            'account_id' => $threads->id,
            'social' => 'threads',
            'main' => ['content' => ''],
        ]],
    ])->assertSessionHasErrors(['items.0.main.content' => 'Write something to post.']);
});

it('rejects a youtube post with no video', function () {
    $payload = youtubePayload();
    $payload['items'][0]['main']['media'] = [];

    postYouTube($payload)
        ->assertSessionHasErrors(['items.0.social' => 'A YouTube post needs a video.']);

    expect($this->account->posts()->count())->toBe(0);
});

it('rejects a youtube post whose only attachment is an image', function () {
    $payload = youtubePayload();
    $payload['items'][0]['main']['media'] = [['url' => $this->imageUrl, 'type' => 'image']];

    postYouTube($payload)
        ->assertSessionHasErrors(['items.0.social' => 'A YouTube post needs a video.']);
});

it('rejects a youtube post with no title', function () {
    $payload = youtubePayload();
    unset($payload['items'][0]['metadata']);

    postYouTube($payload)
        ->assertSessionHasErrors(['items.0.social' => 'A YouTube post needs a video title.']);

    expect($this->account->posts()->count())->toBe(0);
});

it('rejects a youtube post whose title is only whitespace', function () {
    postYouTube(youtubePayload(['metadata' => ['title' => '   ']]))
        ->assertSessionHasErrors(['items.0.social' => 'A YouTube post needs a video title.']);
});

it('rejects the characters youtube forbids in a title and a description', function () {
    postYouTube(youtubePayload(['metadata' => ['title' => 'Menu <2027>']]))
        ->assertSessionHasErrors(['items.0.social' => 'A YouTube title cannot contain < or >.']);

    postYouTube(youtubePayload(['main' => ['content' => 'Read more <here>']]))
        ->assertSessionHasErrors(['items.0.social' => 'A YouTube description cannot contain < or >.']);
});

/**
 * The angle-bracket refusal belongs to YouTube alone. It used to ride the
 * `metadata.title` rule PostFieldRules shares with Pinterest, which quietly
 * refused a perfectly ordinary pin title on a platform that has been GA for
 * months.
 */
it('leaves an angle bracket in a pinterest pin title alone', function () {
    $pinterest = Account::factory()->for($this->space)->create(['social' => 'pinterest']);

    postYouTube([
        'at' => now()->addHour()->getTimestampMs(),
        'is_draft' => false,
        'space_id' => $this->space->id,
        'items' => [[
            'account_id' => $pinterest->id,
            'social' => 'pinterest',
            'main' => ['content' => 'Before and after', 'media' => [['url' => $this->imageUrl, 'type' => 'image']]],
            'metadata' => ['title' => 'Before > After', 'board_id' => '123'],
        ]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($pinterest->posts()->sole()->metadata['title'])->toBe('Before > After');
});

/**
 * The driver uploads one video and has nowhere to put anything else, so a
 * second attachment would be dropped on the way out with nothing said about it
 * — including the image the composer accepts because another network on the
 * same post takes both.
 */
it('rejects a youtube post carrying more than the one video', function () {
    $second = "uploads/{$this->space->user->id}/second.mp4";
    Storage::disk('s3')->put($second, fakeMp4(1080, 1920, seconds: 20));

    $payload = youtubePayload();
    $payload['items'][0]['main']['media'] = [
        ['url' => $this->videoUrl, 'type' => 'video'],
        ['url' => Storage::disk('s3')->url($second), 'type' => 'video'],
    ];

    postYouTube($payload)->assertSessionHasErrors([
        'items.0.social' => 'A YouTube post takes one video and nothing else. Remove the other attachments, or take the YouTube account off this post.',
    ]);

    expect($this->account->posts()->count())->toBe(0);
});

it('rejects a youtube post carrying a video and a cover image', function () {
    $payload = youtubePayload();
    $payload['items'][0]['main']['media'] = [
        ['url' => $this->videoUrl, 'type' => 'video'],
        ['url' => $this->imageUrl, 'type' => 'image'],
    ];

    postYouTube($payload)->assertSessionHasErrors('items.0.social');

    expect($this->account->posts()->count())->toBe(0);
});

it('refuses a privacy status youtube does not name', function () {
    postYouTube(youtubePayload(['metadata' => ['privacy_status' => 'PUBLIC_TO_EVERYONE']]))
        ->assertSessionHasErrors('items.0.metadata.privacy_status');
});

it('stores the youtube metadata the driver reads', function () {
    postYouTube(youtubePayload(['metadata' => [
        'privacy_status' => 'unlisted',
        'made_for_kids' => true,
        'category_id' => '26',
    ]]))->assertRedirect();

    expect($this->account->posts()->sole()->metadata)
        ->toMatchArray([
            'title' => 'Winter menu, start to finish',
            'privacy_status' => 'unlisted',
            'made_for_kids' => true,
            'category_id' => '26',
        ]);
});

/**
 * The rule hangs off `items.*.social` so it fires even when the metadata bag is
 * absent entirely — which means it also sees every other platform's items. This
 * is the regression that matters: it must stay inert for all seven.
 */
it('leaves a post on another platform untouched', function () {
    $threads = Account::factory()->for($this->space)->threads()->create();

    postYouTube([
        'at' => now()->addHour()->getTimestampMs(),
        'is_draft' => false,
        'space_id' => $this->space->id,
        'items' => [
            ['account_id' => $threads->id, 'social' => 'threads', 'main' => ['content' => 'No video, no title.']],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($threads->posts()->count())->toBe(1);
});

/**
 * The update payload is flat — no `items`, no `social` — so YouTubePostShape
 * cannot fire on it and a rule written for the create path would silently
 * no-op. UpdatePostRequest derives the platform from the route instead, and
 * arms the title requirement for the one shape that can blank a stored title:
 * a request that carries a `metadata` bag, which the controller writes whole.
 */
it('refuses to save a youtube post whose title was blanked on the update path', function () {
    $post = youtubePostOnTheCalendar();

    putYouTubePost($post, ['metadata' => ['privacy_status' => 'unlisted']])
        ->assertSessionHasErrors('metadata.title');

    putYouTubePost($post, ['metadata' => ['title' => '', 'privacy_status' => 'unlisted']])
        ->assertSessionHasErrors('metadata.title');

    expect($post->fresh()->metadata['title'])->toBe('Winter menu');

    putYouTubePost($post, ['metadata' => ['title' => 'Winter menu, take two']])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->metadata['title'])->toBe('Winter menu, take two');
});

/**
 * Every base rule on the update path is `sometimes` and the controller writes
 * only the keys the request carried, so a partial update must stay legal. An
 * unconditional `required` on the title fires on the *absent* metadata key too,
 * which took down calendar drag-to-reschedule — a bare `{at}` — for the one
 * platform, permanently, with a rolled-back move and a "Couldn't move the post"
 * toast.
 */
it('reschedules a youtube post from an at-only payload', function () {
    $post = youtubePostOnTheCalendar();
    $moved = now()->addDays(3)->startOfMinute();

    putYouTubePost($post, ['at' => $moved->getTimestampMs()])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->scheduled_at->getTimestampMs())->toBe($moved->getTimestampMs())
        ->and($post->fresh()->metadata['title'])->toBe('Winter menu');
});

it('accepts a content-only update of a youtube post, leaving the stored title alone', function () {
    $post = youtubePostOnTheCalendar();

    putYouTubePost($post, ['content' => 'A new description.'])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->content)->toBe('A new description.')
        ->and($post->fresh()->metadata['title'])->toBe('Winter menu');
});

it('still refuses the characters youtube forbids on the update path', function () {
    $post = youtubePostOnTheCalendar();

    putYouTubePost($post, ['content' => 'Read more <here>'])
        ->assertSessionHasErrors('content');

    putYouTubePost($post, ['metadata' => ['title' => 'Menu <2027>']])
        ->assertSessionHasErrors('metadata.title');
});

/**
 * The same one-video shape on the update path, which the flat payload can
 * express perfectly well — and has to, or the edit dialog becomes the way to
 * put a post into the state the create path refuses.
 */
it('refuses a second attachment on the update path, and takes the swap', function () {
    $post = youtubePostOnTheCalendar();

    putYouTubePost($post, ['media' => [
        ['url' => $this->videoUrl, 'type' => 'video'],
        ['url' => $this->imageUrl, 'type' => 'image'],
    ]])->assertSessionHasErrors(['media' => 'A YouTube post takes one video and nothing else.']);

    putYouTubePost($post, ['media' => [['url' => $this->imageUrl, 'type' => 'image']]])
        ->assertSessionHasErrors(['media.0.type' => 'YouTube publishes video only.']);

    putYouTubePost($post, ['media' => [['url' => $this->videoUrl, 'type' => 'video']]])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->media)->toHaveCount(1);
});

it('leaves the update path alone for every other platform', function () {
    $threads = Account::factory()->for($this->space)->threads()->create();

    $post = Post::factory()
        ->for($this->space->user)
        ->for($threads)
        ->create(['status' => App\Enums\PostStatus::Scheduled]);

    $this->actingAs($this->space->user)
        ->withCookie('space_id', (string) $this->space->id)
        ->put("/spaces/{$this->space->id}/posts/{$post->id}", ['content' => 'No title needed here.'])
        ->assertSessionHasNoErrors();
});

/**
 * `media.*.type` is the one YouTube-worded message whose rule exists on the
 * base rule set too — every other one is only registered on the YouTube branch
 * — so it has to be branched by hand or a Pinterest post carrying a GIF is
 * refused in YouTube's name.
 */
it('does not name youtube in a media refusal on another platform', function () {
    $threads = Account::factory()->for($this->space)->threads()->create();

    $post = Post::factory()
        ->for($this->space->user)
        ->for($threads)
        ->create(['status' => App\Enums\PostStatus::Scheduled]);

    $this->actingAs($this->space->user)
        ->withCookie('space_id', (string) $this->space->id)
        ->put("/spaces/{$this->space->id}/posts/{$post->id}", [
            'media' => [['url' => $this->imageUrl, 'type' => 'gif']],
        ])
        ->assertSessionHasErrors(['media.0.type' => 'An attachment must be an image or a video.']);
});

/**
 * The update path used to cap every platform at a flat 5000 characters, so a
 * 280-character X post could be edited to 3000 and only refused by X, hours
 * later, as a publish failure with no cause the writer could act on.
 */
it('applies the platform content ceiling on the update path', function () {
    $x = Account::factory()->for($this->space)->create(['social' => 'x']);

    $post = Post::factory()
        ->for($this->space->user)
        ->for($x)
        ->create(['status' => App\Enums\PostStatus::Scheduled]);

    $put = fn (string $content) => $this->actingAs($this->space->user)
        ->withCookie('space_id', (string) $this->space->id)
        ->put("/spaces/{$this->space->id}/posts/{$post->id}", ['content' => $content]);

    $put(str_repeat('a', 281))
        ->assertSessionHasErrors(['content' => 'Content for x cannot exceed 280 characters.']);

    $put(str_repeat('a', 280))->assertSessionHasNoErrors();
});

/**
 * The banner in the edit dialog prints whatever the server sends, so the
 * wording is part of the contract. Stock rules would name the payload key
 * ("The metadata.title field is required.") rather than the thing the writer
 * has to fix.
 */
it('words the update refusals for a person rather than naming the payload key', function () {
    $post = youtubePostOnTheCalendar();

    putYouTubePost($post, ['metadata' => ['privacy_status' => 'unlisted']])
        ->assertSessionHasErrors(['metadata.title' => 'A YouTube post needs a video title.']);

    putYouTubePost($post, ['metadata' => ['title' => str_repeat('a', 101)]])
        ->assertSessionHasErrors([
            'metadata.title' => 'A title cannot be longer than 100 characters.',
        ]);

    putYouTubePost($post, ['metadata' => ['title' => 'Winter <menu>']])
        ->assertSessionHasErrors(['metadata.title' => 'A YouTube title cannot contain < or >.']);

    putYouTubePost($post, ['content' => 'a <b> tag', 'metadata' => ['title' => 'Winter menu']])
        ->assertSessionHasErrors(['content' => 'A YouTube description cannot contain < or >.']);
});

/**
 * The global video ceiling is X's 140 seconds. Shorts run to three minutes, so
 * a YouTube post has to be judged by YouTube's number or it is refused on
 * another network's behalf.
 */
it('accepts a shorts-length video on a youtube post and still refuses it on x', function () {
    $path = "uploads/{$this->space->user->id}/long-short.mp4";
    Storage::disk('s3')->put($path, fakeMp4(1080, 1920, seconds: 170));
    $url = Storage::disk('s3')->url($path);

    postYouTube(youtubePayload(['main' => ['media' => [['url' => $url, 'type' => 'video']]]]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->account->posts()->count())->toBe(1);

    $x = Account::factory()->for($this->space)->create(['social' => 'x']);

    postYouTube([
        'at' => now()->addHour()->getTimestampMs(),
        'is_draft' => false,
        'space_id' => $this->space->id,
        'items' => [[
            'account_id' => $x->id,
            'social' => 'x',
            'main' => ['content' => 'Same cut', 'media' => [['url' => $url, 'type' => 'video']]],
        ]],
    ])->assertSessionHasErrors('media');
});

it('still refuses a video longer than youtube itself takes for a short', function () {
    $path = "uploads/{$this->space->user->id}/too-long.mp4";
    Storage::disk('s3')->put($path, fakeMp4(1080, 1920, seconds: 240));
    $url = Storage::disk('s3')->url($path);

    postYouTube(youtubePayload(['main' => ['media' => [['url' => $url, 'type' => 'video']]]]))
        ->assertSessionHasErrors('media');
});

/**
 * Both write paths refuse a thread on YouTube, because publishing one is worse
 * than dropping it: the driver ignores $replyToId and a child carries neither a
 * video nor a title, so PublishPost publishes the parent and throws on the
 * child — and its retry, finding the parent already Published, returns at the
 * status guard and ends the job green with the child left in Processing, no
 * error on it and no mail about it.
 */
it('refuses a thread on a youtube post, on both write paths', function () {
    postYouTube(youtubePayload(['children' => [['content' => 'Part two']]]))
        ->assertSessionHasErrors(['items.0.social' => 'A YouTube post cannot be a thread. Remove the extra parts, or take the YouTube account off this post.']);

    expect($this->account->posts()->count())->toBe(0);

    $post = youtubePostOnTheCalendar();

    putYouTubePost($post, ['children' => [['content' => 'Part two']]])
        ->assertSessionHasErrors(['children' => 'A YouTube post cannot be a thread. Remove the extra parts, or take the YouTube account off this post.']);

    putYouTubePost($post, ['children' => []])->assertSessionHasNoErrors();
});

it('still takes a thread on a platform that can publish one', function () {
    $threads = Account::factory()->for($this->space)->threads()->create();

    postYouTube([
        'at' => now()->addHour()->getTimestampMs(),
        'is_draft' => false,
        'space_id' => $this->space->id,
        'items' => [[
            'account_id' => $threads->id,
            'social' => 'threads',
            'main' => ['content' => 'Part one'],
            'children' => [['content' => 'Part two']],
        ]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($threads->posts()->count())->toBe(2);
});

/**
 * `metadata.title` is shared with the Pinterest pin title and this bag is not
 * branched on the platform, so the length refusal cannot be worded in YouTube's
 * name — and the create path, which words its own YouTube refusals, says the
 * same sentence.
 */
it('words the shared title-length refusal the same on both paths', function () {
    $long = str_repeat('a', 120);

    postYouTube(youtubePayload(['metadata' => ['title' => $long]]))
        ->assertSessionHasErrors(['items.0.metadata.title' => 'A title cannot be longer than 100 characters.']);

    putYouTubePost(youtubePostOnTheCalendar(), ['metadata' => ['title' => $long]])
        ->assertSessionHasErrors(['metadata.title' => 'A title cannot be longer than 100 characters.']);
});
