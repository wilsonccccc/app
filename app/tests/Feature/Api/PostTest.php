<?php

use App\Enums\Analytics\MetricStatus;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Enums\MediaType;
use App\Enums\PostStatus;
use App\Http\Resources\PostResource;
use App\Jobs\PublishPost;
use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('lists posts for a space', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $posts = Post::factory()->count(3)->for($space->user)->for($account)->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    $otherAccount = Account::factory()->for($otherSpace)->create();
    Post::factory()->for($space->user)->for($otherAccount)->create();
    Post::factory()->create();

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts")
        ->assertSuccessful();

    expect($response->json('data.*.id'))->toEqualCanonicalizing($posts->modelKeys());
});

it('does not list child posts at top level', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $parent = Post::factory()->for($space->user)->for($account)->create();
    Post::factory()->for($space->user)->for($account)->create(['parent_id' => $parent->id]);

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts")
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $parent->id);
});

it('rejects an invalid status name with 422', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts?status=scheduled")
        ->assertStatus(422)
        ->assertJsonValidationErrors('status');
});

it('rejects an out-of-range status with 422', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts?status=99")
        ->assertStatus(422)
        ->assertJsonValidationErrors('status');
});

it('returns 403 listing posts for another user space', function () {
    $space = Space::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->getJson("/api/spaces/{$space->id}/posts")
        ->assertForbidden();
});

it('shows a post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertSuccessful()
        ->assertJsonFragment(['content' => $post->content]);
});

/**
 * The feed labels the stored blob with the account's own catalogue, so a client
 * never keeps a second copy of which metrics a platform reports.
 */
it('labels the stored metrics with the account catalogue', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create([
        'analytics_fetched_at' => now(),
    ]);
    $post = Post::factory()->for($space->user)->for($account)->create([
        'analytics' => ['views' => 100, 'likes' => 10],
    ]);

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertSuccessful();

    $metrics = collect($response->json('data.analytics_metrics'));

    expect(array_keys($metrics->firstWhere('key', 'views')))
        ->toBe(['key', 'label', 'value', 'status', 'reason'])
        ->and($metrics->firstWhere('key', 'views'))
        ->toBe(['key' => 'views', 'label' => 'Views', 'value' => 100, 'status' => MetricStatus::Ok->value, 'reason' => null])
        ->and($metrics->firstWhere('key', 'replies')['value'])->toBeNull()
        ->and($metrics->firstWhere('key', 'replies')['status'])->toBe(MetricStatus::Ok->value);
});

/**
 * The posts feed and the analytics page read the same blob, so they have to
 * apply the same metric-health gate: a Facebook Page whose `reach` is flagged
 * showed "Comments 14 · Shares 3" here from the stale blob while the analytics
 * page showed "—" for those very posts.
 */
it('serves a metric the platform refused as null in the posts feed', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create([
        'analytics_fetched_at' => now(),
    ]);
    $post = Post::factory()->for($space->user)->for($account)->create([
        'analytics' => ['views' => 100, 'likes' => 10],
    ]);

    app(MetricHealthRecorder::class)->unavailable(
        $account,
        ['views'],
        MetricUnavailableReason::MetricDeprecated,
    );

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertSuccessful();

    $metrics = collect($response->json('data.analytics_metrics'));

    expect($metrics->firstWhere('key', 'views'))
        ->toBe([
            'key' => 'views',
            'label' => 'Views',
            'value' => null,
            'status' => MetricStatus::Unavailable->value,
            'reason' => MetricUnavailableReason::MetricDeprecated->value,
        ])
        ->and($metrics->firstWhere('key', 'likes')['value'])->toBe(10)
        ->and($metrics->firstWhere('key', 'likes')['status'])->toBe(MetricStatus::Ok->value)
        ->and($response->json('data.analytics'))->toBe(['views' => 100, 'likes' => 10]);
});

it('does not fabricate metrics for an account that has never collected', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create([
        'analytics_fetched_at' => null,
    ]);
    $post = Post::factory()->for($space->user)->for($account)->create([
        'analytics' => ['views' => 100, 'likes' => 10],
    ]);

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertSuccessful();

    $metrics = collect($response->json('data.analytics_metrics'));

    expect($metrics->firstWhere('key', 'views')['value'])->toBeNull()
        ->and($metrics->firstWhere('key', 'views')['reason'])
        ->toBe(MetricUnavailableReason::NotCollectedYet->value)
        ->and($metrics->firstWhere('key', 'likes')['value'])->toBeNull();
});

it('omits the labelled metrics when the post account is not loaded', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create([
        'analytics_fetched_at' => now(),
    ]);
    $post = Post::factory()->for($space->user)->for($account)->create([
        'analytics' => ['views' => 100],
    ]);

    $payload = (new PostResource(Post::findOrFail($post->id)))->resolve();

    expect($payload)->not->toHaveKey('analytics_metrics')
        ->and($payload['analytics'])->toBe(['views' => 100]);
});

it('derives the post type from its media', function (callable $attach, string $expected) {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $attach($post);

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.type', $expected);
})->with([
    'text (no media)' => [fn (Post $post) => null, 'text'],
    'single image' => [fn (Post $post) => Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]), 'image'],
    'single video' => [fn (Post $post) => Media::factory()->video()->create(['post_id' => $post->id]), 'video'],
    'carousel' => [fn (Post $post) => Media::factory()->count(2)->create(['post_id' => $post->id]), 'carousel'],
]);

it('returns 403 showing another user post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->getJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertForbidden();
});

it('creates posts', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'Text post'],
                ],
            ],
        ])
        ->assertCreated()
        ->assertJsonCount(1, 'data');

    $this->assertDatabaseHas('posts', [
        'content' => 'Text post',
        'status' => PostStatus::Scheduled->value,
    ]);
});

it('creates posts with children', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'Thread parent'],
                    'children' => [
                        ['content' => 'Thread reply 1'],
                        ['content' => 'Thread reply 2'],
                    ],
                ],
            ],
        ])
        ->assertCreated();

    $parent = Post::whereNull('parent_id')->where('content', 'Thread parent')->first();
    expect($parent->children)->toHaveCount(2);
    expect($parent->children->first()->order)->toBe(1);
    expect($parent->children->last()->order)->toBe(2);
});

it('batch creates draft posts', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'is_draft' => true,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'Draft post'],
                ],
            ],
        ])
        ->assertCreated();

    $this->assertDatabaseHas('posts', [
        'content' => 'Draft post',
        'status' => PostStatus::Draft->value,
        'scheduled_at' => null,
    ]);
});

it('creates posts with metadata', function () {
    Storage::fake('s3');
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'tiktok']);
    $path = "uploads/{$space->user->id}/photo.jpg";
    Storage::disk('s3')->put($path, fakeJpeg(1080, 1080));

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'tiktok',
                    'main' => [
                        'content' => 'TikTok post',
                        'media' => [['url' => Storage::disk('s3')->url($path), 'type' => 'image']],
                    ],
                    'metadata' => [
                        'privacy_level' => 'PUBLIC_TO_EVERYONE',
                        'allow_comments' => true,
                    ],
                ],
            ],
        ])
        ->assertCreated();

    $post = Post::where('content', 'TikTok post')->first();
    expect($post->metadata)->toHaveKey('privacy_level', 'PUBLIC_TO_EVERYONE');
    expect($post->metadata)->toHaveKey('allow_comments', true);
});

it('rejects a privacy level TikTok does not recognise', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'tiktok']);

    /** Accepting `public` here only defers the refusal to publish time, hours later. */
    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'tiktok',
                    'main' => ['content' => 'Bad privacy'],
                    'metadata' => ['privacy_level' => 'public'],
                ],
            ],
        ])
        ->assertJsonValidationErrors('items.0.metadata.privacy_level');
});

it('creates posts sharing same cluster_id', function () {
    $space = Space::factory()->create();
    $account1 = Account::factory()->for($space)->create(['social' => 'threads']);
    $account2 = Account::factory()->for($space)->create(['social' => 'x']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account1->id,
                    'social' => 'threads',
                    'main' => ['content' => 'Cross post 1'],
                ],
                [
                    'account_id' => $account2->id,
                    'social' => 'x',
                    'main' => ['content' => 'Cross post 2'],
                ],
            ],
        ])
        ->assertCreated();

    $posts = Post::whereNull('parent_id')->latest('id')->take(2)->get();
    expect($posts->first()->cluster_id)->toBe($posts->last()->cluster_id);
});

it('creates posts with media', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'instagram']);

    $sourcePath = "uploads/{$space->user->id}/abc.jpg";
    Storage::disk('s3')->put($sourcePath, fakeJpeg(1080, 1080));
    $url = Storage::disk('s3')->url($sourcePath);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'instagram',
                    'main' => [
                        'content' => 'With media',
                        'media' => [['url' => $url, 'type' => 'image']],
                    ],
                ],
            ],
        ])
        ->assertCreated();

    $post = Post::where('content', 'With media')->first();
    expect($post->media)->toHaveCount(1);
});

it('validates store required fields', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['space_id', 'items']);
});

it('updates a post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'content' => 'Updated content',
        ])
        ->assertSuccessful()
        ->assertJsonFragment(['content' => 'Updated content']);
});

it('updates a post with typed metadata', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'metadata' => [
                'topic_tag' => 'launch',
                'allow_comments' => true,
                'title' => 'Hello',
            ],
        ])
        ->assertSuccessful();

    $post->refresh();
    expect($post->metadata)->toHaveKey('topic_tag', 'launch');
    expect($post->metadata)->toHaveKey('allow_comments', true);
    expect($post->metadata)->toHaveKey('title', 'Hello');
});

/**
 * The bag on the request carries the platform settings a writer can edit, and
 * the same column carries what publishing wrote there. Replacing it wholesale
 * meant an ordinary edit blanked the reason a post failed: the composer sends
 * an empty bag whenever the platform has settings at all, so fixing a typo on
 * an errored Threads post left it reading "An unknown error occurred".
 */
it('keeps what publishing wrote in metadata when an edit clears the settings', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);
    $post = Post::factory()->for($space->user)->for($account)->create([
        'status' => PostStatus::Error,
        'metadata' => [
            'topic_tag' => 'launch',
            'error' => 'Threads refused this post.',
            'failed_at' => '2026-08-20T10:00:00+00:00',
            'permalink' => 'https://threads.net/p/1',
        ],
    ]);

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'content' => 'Fixed the typo',
            'metadata' => [],
        ])
        ->assertSuccessful();

    $post->refresh();

    expect($post->metadata)->toHaveKey('error', 'Threads refused this post.')
        ->and($post->metadata)->toHaveKey('failed_at', '2026-08-20T10:00:00+00:00')
        ->and($post->metadata)->toHaveKey('permalink', 'https://threads.net/p/1')
        ->and($post->metadata)->not->toHaveKey('topic_tag');
});

/** The same edit on a post with nothing but settings still clears the column. */
it('clears metadata to null when the settings were all it held', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);
    $post = Post::factory()->for($space->user)->for($account)->create([
        'metadata' => ['topic_tag' => 'launch'],
    ]);

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", ['metadata' => []])
        ->assertSuccessful();

    expect($post->fresh()->metadata)->toBeNull();
});

/**
 * The gate only asks whether the caller may post to *this* space and
 * `exists:accounts,id` only asks whether the row exists at all, so between them
 * an account from another workspace used to be created against and published
 * to. Nothing downstream re-checks: the job takes its driver and its token from
 * the account on the post.
 */
it('refuses an item aimed at an account from another space', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $otherSpace = Space::factory()->for($space->user)->create();
    $foreignAccount = Account::factory()->for($otherSpace)->create(['social' => 'threads']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'space_id' => $space->id,
            'is_draft' => true,
            'items' => [[
                'account_id' => $foreignAccount->id,
                'social' => 'threads',
                'main' => ['content' => 'Leak'],
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.account_id');

    $this->assertDatabaseMissing('posts', ['content' => 'Leak']);
});

/**
 * `social` decides the content ceiling, the video ceiling and whether the
 * YouTube shape rules run at all, while publishing resolves its driver from the
 * account — so a mismatched pair cleared validation for one platform and was
 * handed to another, hours later, inside the queue.
 */
it('refuses an item whose social is not the account\'s', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'youtube']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'space_id' => $space->id,
            'is_draft' => true,
            'items' => [[
                'account_id' => $account->id,
                'social' => 'x',
                'main' => ['content' => 'Wrong platform'],
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.social');

    $this->assertDatabaseMissing('posts', ['content' => 'Wrong platform']);
});

it('rejects metadata.title longer than 100 chars', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'metadata' => ['title' => str_repeat('a', 101)],
        ])
        ->assertJsonValidationErrors('metadata.title');
});

it('returns 403 updating another user post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();
    $otherUser = User::factory()->create();
    Space::factory()->for($otherUser)->create();

    $this->actingAs($otherUser)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", ['content' => 'Hacked'])
        ->assertForbidden();
});

it('cannot update a post through another editable space', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $otherSpace = Space::factory()->for($user)->create();
    $foreignAccount = Account::factory()->for($otherSpace)->create();
    $foreignPost = Post::factory()->for($user)->for($foreignAccount)->create([
        'content' => 'Original',
    ]);

    $this->actingAs($user)
        ->putJson("/api/spaces/{$space->id}/posts/{$foreignPost->id}", ['content' => 'Changed'])
        ->assertNotFound();

    expect($foreignPost->fresh()->content)->toBe('Original');
});

it('deletes a post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('posts', ['id' => $post->id]);
});

it('deletes a published post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create([
        'status' => PostStatus::Published,
        'published_at' => now(),
    ]);

    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('posts', ['id' => $post->id]);
});

it('cascades delete to children', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $parent = Post::factory()->for($space->user)->for($account)->create();
    $child = Post::factory()->for($space->user)->for($account)->create(['parent_id' => $parent->id, 'cluster_id' => $parent->cluster_id]);

    $this->actingAs($space->user)
        ->deleteJson("/api/spaces/{$space->id}/posts/{$parent->id}")
        ->assertNoContent();

    $this->assertDatabaseMissing('posts', ['id' => $child->id]);
});

it('returns 403 deleting another user post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->deleteJson("/api/spaces/{$space->id}/posts/{$post->id}")
        ->assertForbidden();
});

it('updates a post with new schedule and status', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $post = Post::factory()->for($space->user)->for($account)->create([
        'content' => 'Original',
        'status' => PostStatus::Draft,
        'scheduled_at' => null,
    ]);

    $at = now()->addHour()->getTimestampMs();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'is_draft' => false,
            'at' => $at,
            'content' => 'Updated content',
        ])
        ->assertSuccessful();

    $post->refresh();
    expect($post->content)->toBe('Updated content');
    expect($post->status)->toBe(PostStatus::Scheduled);
    expect($post->scheduled_at)->not->toBeNull();
});

/**
 * The replaced row goes rather than being set aside. A per-post replica carries
 * no `space_id`, so detaching it leaves both keys null: invisible to the
 * library, unreachable by `MediaController@destroy`, out of range of every
 * cascade — and still a sibling on the upload's path, which is what keeps the
 * object and its derivatives alive on behalf of a row nobody can delete.
 */
it('updates a post replacing media', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $oldMedia = Media::factory()->for($space->user)->create();

    $sourcePath = "uploads/{$space->user->id}/new.jpg";
    Storage::disk('s3')->put($sourcePath, fakeJpeg(1080, 1080));
    $url = Storage::disk('s3')->url($sourcePath);

    $post = Post::factory()->draft()->for($space->user)->for($account)->create();
    $oldMedia->update(['post_id' => $post->id]);

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'content' => 'With new media',
            'media' => [['url' => $url, 'type' => 'image']],
        ])
        ->assertSuccessful();

    expect(Media::find($oldMedia->id))->toBeNull()
        ->and(Media::where('post_id', $post->id)->count())->toBe(1);
});

/**
 * The library is the one place a detached row is still reachable, so it is the
 * one row an edit must leave alone. Deleting the replica is not deleting the
 * asset it was replicated from.
 */
it('leaves the library asset alone when the post that used it is edited', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $library = Media::factory()->for($space->user)->create(['space_id' => $space->id]);
    $replica = $library->replicate(['id']);
    $replica->space_id = null;
    $replica->save();

    $post = Post::factory()->draft()->for($space->user)->for($account)->create();
    $replica->update(['post_id' => $post->id]);

    Storage::disk('s3')->put("uploads/{$space->user->id}/new.jpg", fakeJpeg(1080, 1080));

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'media' => [['url' => Storage::disk('s3')->url("uploads/{$space->user->id}/new.jpg"), 'type' => 'image']],
        ])
        ->assertSuccessful();

    expect(Media::find($replica->id))->toBeNull()
        ->and(Media::find($library->id))->not->toBeNull()
        ->and($library->fresh()->space_id)->toBe($space->id);
});

/**
 * Re-saving a post with the media it already has replicates a fresh row and
 * lets go of the old one, which is fine as long as the old one does not
 * survive: an editing session would otherwise leave a stranded row per save.
 */
it('does not accumulate rows when a post is saved with the media it already has', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Storage::disk('s3')->put("uploads/{$space->user->id}/photo.jpg", fakeJpeg(1080, 1080));
    $url = Storage::disk('s3')->url("uploads/{$space->user->id}/photo.jpg");

    $post = Post::factory()->draft()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'media' => [['url' => $url, 'type' => 'image']],
        ])
        ->assertSuccessful();

    $attached = Media::where('post_id', $post->id)->firstOrFail();

    /** The ingested asset in the library, and the replica attached to the post. */
    $rows = Media::count();

    foreach (range(1, 3) as $ignored) {
        $this->actingAs($space->user)
            ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
                'media' => [['url' => Storage::disk('s3')->url($attached->path), 'type' => 'image']],
            ])
            ->assertSuccessful();
    }

    expect(Media::count())->toBe($rows)
        ->and(Media::whereNull('post_id')->whereNull('space_id')->count())->toBe(0)
        ->and(Media::where('post_id', $post->id)->count())->toBe(1);
});

/**
 * Rebuilding a thread detaches each child's media before deleting the child, so
 * the cascade cannot take rows the replacements were resolved from. What that
 * leaves behind has to be swept for the same reason as the main post's.
 */
it('strands nothing when a thread is rebuilt', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Storage::disk('s3')->put("uploads/{$space->user->id}/child.jpg", fakeJpeg(1080, 1080));
    $url = Storage::disk('s3')->url("uploads/{$space->user->id}/child.jpg");

    $post = Post::factory()->draft()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'children' => [['content' => 'Reply', 'media' => [['url' => $url, 'type' => 'image']]]],
        ])
        ->assertSuccessful();

    $child = $post->children()->firstOrFail();
    $attached = Media::where('post_id', $child->id)->firstOrFail();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'children' => [['content' => 'Reply, edited', 'media' => [['url' => Storage::disk('s3')->url($attached->path), 'type' => 'image']]]],
        ])
        ->assertSuccessful();

    expect(Media::whereNull('post_id')->whereNull('space_id')->count())->toBe(0)
        ->and(Media::where('path', $attached->path)->count())->toBe(2)
        ->and(Media::where('post_id', $post->children()->firstOrFail()->id)->count())->toBe(1);
});

it('updates a post replacing children', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $parent = Post::factory()->draft()->for($space->user)->for($account)->create();
    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $parent->cluster_id,
        'parent_id' => $parent->id,
        'content' => 'Old child',
    ]);

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$parent->id}", [
            'content' => 'Updated parent',
            'children' => [
                ['content' => 'New child 1'],
                ['content' => 'New child 2'],
            ],
        ])
        ->assertSuccessful();

    $parent->refresh();
    expect($parent->content)->toBe('Updated parent');
    expect($parent->children)->toHaveCount(2);
    expect($parent->children->first()->content)->toBe('New child 1');
    expect($parent->children->first()->order)->toBe(1);
    expect($parent->children->last()->order)->toBe(2);
});

it('rejects setting children on a child post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $parent = Post::factory()->draft()->for($space->user)->for($account)->create();
    $child = Post::factory()->draft()->for($space->user)->for($account)->create([
        'cluster_id' => $parent->cluster_id,
        'parent_id' => $parent->id,
    ]);

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$child->id}", [
            'children' => [['content' => 'Should not nest']],
        ])
        ->assertStatus(422);
});

it('rejects updating a published post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->published()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", ['content' => 'Should fail'])
        ->assertForbidden();
});

it('rejects updating a processing post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->processing()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", ['content' => 'Should fail'])
        ->assertForbidden();
});

it('allows updating an error post and reschedules it', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->error()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'is_draft' => false,
            'at' => now()->addHour()->getTimestampMs(),
            'content' => 'Fixed and rescheduled',
        ])
        ->assertSuccessful();

    $post->refresh();
    expect($post->content)->toBe('Fixed and rescheduled');
    expect($post->status)->toBe(PostStatus::Scheduled);
});

it('creates cluster with shared media across multiple accounts', function () {
    Storage::fake('s3');
    Bus::fake();

    $space = Space::factory()->create();
    $account1 = Account::factory()->for($space)->create(['social' => 'instagram']);
    $account2 = Account::factory()->for($space)->create(['social' => 'x']);

    $sourcePath = "uploads/{$space->user->id}/shared.jpg";
    Storage::disk('s3')->put($sourcePath, fakeJpeg(1080, 1080));
    $url = Storage::disk('s3')->url($sourcePath);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account1->id,
                    'social' => 'instagram',
                    'main' => [
                        'content' => 'Post for account 1',
                        'media' => [['url' => $url, 'type' => 'image']],
                    ],
                ],
                [
                    'account_id' => $account2->id,
                    'social' => 'x',
                    'main' => [
                        'content' => 'Post for account 2',
                        'media' => [['url' => $url, 'type' => 'image']],
                    ],
                ],
            ],
        ])
        ->assertCreated();

    $post1 = Post::where('content', 'Post for account 1')->first();
    $post2 = Post::where('content', 'Post for account 2')->first();
    expect($post1->media)->toHaveCount(1);
    expect($post2->media)->toHaveCount(1);
    expect($post1->media->first()->id)->not->toBe($post2->media->first()->id);
    expect($post1->media->first()->path)->toBe($post2->media->first()->path);
});

it('publishes now when no scheduled_at and not draft', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'Publish now post'],
                ],
            ],
        ])
        ->assertCreated();

    $post = Post::where('content', 'Publish now post')->first();
    expect($post->status)->toBe(PostStatus::Scheduled);
    expect($post->scheduled_at)->not->toBeNull();

    Queue::assertPushed(PublishPost::class, fn ($job) => $job->post->id === $post->id);
});

it('does not dispatch publish job when scheduling for later', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'Scheduled post'],
                ],
            ],
        ])
        ->assertCreated();

    Queue::assertNotPushed(PublishPost::class);
});

it('does not dispatch publish job for drafts', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'threads']);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'is_draft' => true,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'Draft post no dispatch'],
                ],
            ],
        ])
        ->assertCreated();

    Queue::assertNotPushed(PublishPost::class);
});

it('dispatches PublishPost when updating a post without at and not draft', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->draft()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'is_draft' => false,
            'content' => 'Publish now update',
        ])
        ->assertSuccessful();

    $post->refresh();
    expect($post->status)->toBe(PostStatus::Scheduled);
    expect($post->scheduled_at)->not->toBeNull();

    Queue::assertPushed(PublishPost::class, fn ($job) => $job->post->id === $post->id);
});

it('dispatches PostScheduled webhook with per-post payload on update', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->draft()->for($space->user)->for($account)->create();

    $captured = [];
    $this->mock(\App\Services\WebhookDispatcher::class, function ($mock) use (&$captured) {
        $mock->shouldReceive('dispatch')
            ->andReturnUsing(function ($event, $space, $payload) use (&$captured) {
                $captured[] = ['event' => $event, 'payload' => $payload];
            });
    });

    $at = now()->addHour();

    $this->actingAs($space->user)
        ->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
            'is_draft' => false,
            'at' => $at->getTimestampMs(),
            'content' => 'Scheduled update',
        ])
        ->assertSuccessful();

    expect($captured)->toHaveCount(1);
    expect($captured[0]['event'])->toBe(\App\Enums\WebhookEvent::PostScheduled);
    expect($captured[0]['payload'])->toMatchArray([
        'post_id' => $post->id,
        'cluster_id' => $post->cluster_id,
        'account_id' => $post->account_id,
    ]);
    expect($captured[0]['payload'])->toHaveKey('scheduled_at');
});

it('returns 401 for unauthenticated requests', function () {
    $this->getJson('/api/spaces/1/posts')->assertUnauthorized();
    $this->postJson('/api/spaces/1/posts')->assertUnauthorized();
});

it('retries an errored post', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->error()->for($space->user)->for($account)->create([
        'metadata' => [
            'error' => 'Boom',
            'failed_at' => now()->toIso8601String(),
            'topic_tag' => 'launch',
        ],
    ]);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$post->id}/retry")
        ->assertSuccessful()
        ->assertJsonFragment(['id' => $post->id]);

    $post->refresh();
    expect($post->status)->toBe(PostStatus::Scheduled);
    expect($post->metadata)->not->toHaveKey('error');
    expect($post->metadata)->not->toHaveKey('failed_at');
    expect($post->metadata)->toHaveKey('topic_tag', 'launch');

    Queue::assertPushed(PublishPost::class, fn ($job) => $job->post->id === $post->id);
});

it('clears metadata to null when only error keys exist on retry', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->error()->for($space->user)->for($account)->create([
        'metadata' => ['error' => 'Boom', 'failed_at' => now()->toIso8601String()],
    ]);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$post->id}/retry")
        ->assertSuccessful();

    $post->refresh();
    expect($post->metadata)->toBeNull();
});

it('retries a thread skipping already-published children', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $parent = Post::factory()->error()->for($space->user)->for($account)->create([
        'metadata' => ['error' => 'Boom', 'failed_at' => now()->toIso8601String()],
    ]);
    $publishedChild = Post::factory()->published()->for($space->user)->for($account)->create([
        'cluster_id' => $parent->cluster_id,
        'parent_id' => $parent->id,
        'metadata' => ['platform_id' => 'p1', 'permalink' => 'https://x/1'],
    ]);
    $erroredChild = Post::factory()->error()->for($space->user)->for($account)->create([
        'cluster_id' => $parent->cluster_id,
        'parent_id' => $parent->id,
        'metadata' => ['error' => 'Boom', 'failed_at' => now()->toIso8601String()],
    ]);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$parent->id}/retry")
        ->assertSuccessful();

    $parent->refresh();
    $publishedChild->refresh();
    $erroredChild->refresh();

    expect($parent->status)->toBe(PostStatus::Scheduled);
    expect($publishedChild->status)->toBe(PostStatus::Published);
    expect($publishedChild->metadata)->toHaveKey('platform_id', 'p1');
    expect($erroredChild->status)->toBe(PostStatus::Scheduled);
    expect($erroredChild->metadata)->toBeNull();

    Queue::assertPushed(PublishPost::class, fn ($job) => $job->post->id === $parent->id);
});

it('rejects retrying another user post', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->error()->for($space->user)->for($account)->create();
    $otherUser = User::factory()->create();

    $this->actingAs($otherUser)
        ->postJson("/api/spaces/{$space->id}/posts/{$post->id}/retry")
        ->assertForbidden();
});

it('cannot retry a post through another publishable space', function () {
    Queue::fake();

    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $otherSpace = Space::factory()->for($user)->create();
    $foreignAccount = Account::factory()->for($otherSpace)->create();
    $foreignPost = Post::factory()->error()->for($user)->for($foreignAccount)->create();

    $this->actingAs($user)
        ->postJson("/api/spaces/{$space->id}/posts/{$foreignPost->id}/retry")
        ->assertNotFound();

    expect($foreignPost->fresh()->status)->toBe(PostStatus::Error);
    Queue::assertNotPushed(PublishPost::class);
});

it('rejects retrying a non-error post', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->draft()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$post->id}/retry")
        ->assertForbidden();

    Queue::assertNotPushed(PublishPost::class);
});

it('rejects retrying a child post directly', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $parent = Post::factory()->error()->for($space->user)->for($account)->create();
    $child = Post::factory()->error()->for($space->user)->for($account)->create([
        'cluster_id' => $parent->cluster_id,
        'parent_id' => $parent->id,
    ]);

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$child->id}/retry")
        ->assertForbidden();
});

it('rejects retrying when account is disconnected', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['disconnected_at' => now()]);
    $post = Post::factory()->error()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->postJson("/api/spaces/{$space->id}/posts/{$post->id}/retry")
        ->assertStatus(422);

    Queue::assertNotPushed(PublishPost::class);
});

it('validates TikTok photo text when creating and editing', function (string $caption, ?string $title, ?string $error) {
    Storage::fake('s3');
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'tiktok']);
    $path = "uploads/{$space->user->id}/photo.jpg";
    Storage::disk('s3')->put($path, fakeJpeg(1080, 1080));
    $media = [['url' => Storage::disk('s3')->url($path), 'type' => 'image']];
    $metadata = $title === null ? [] : ['title' => $title];

    $response = $this->actingAs($space->user)->postJson("/api/spaces/{$space->id}/posts", [
        'space_id' => $space->id,
        'is_draft' => true,
        'items' => [[
            'account_id' => $account->id,
            'social' => 'tiktok',
            'main' => ['content' => $caption, 'media' => $media],
            'metadata' => $metadata,
        ]],
    ]);

    if ($error !== null) {
        $response->assertUnprocessable()->assertJsonValidationErrors('items.0.'.($error === 'content' ? 'main.content' : $error));
    } else {
        $response->assertCreated();
        $created = Post::where('account_id', $account->id)->first();
        expect($created->content)->toBe($caption)
            ->and($created->metadata['title'] ?? null)->toBe($title);
    }

    $post = Post::factory()->draft()->for($space->user)->for($account)->create();
    Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image, 'path' => $path]);
    $response = $this->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
        'content' => $caption,
        'metadata' => $metadata,
    ]);

    if ($error !== null) {
        $response->assertUnprocessable()->assertJsonValidationErrors($error);
    } else {
        $response->assertSuccessful();
        expect($post->refresh()->content)->toBe($caption)
            ->and($post->metadata['title'] ?? null)->toBe($title);
    }
})->with([
    'without title' => [str_repeat('a', 3000), null, null],
    'emoji boundaries' => [str_repeat('😀', 2000), str_repeat('😀', 45), null],
    'long title' => ['caption', str_repeat('a', 91), 'metadata.title'],
    'emoji title' => ['caption', str_repeat('😀', 45).'a', 'metadata.title'],
    'long caption' => [str_repeat('a', 4001), null, 'content'],
    'emoji caption' => [str_repeat('😀', 2000).'a', null, 'content'],
]);

it('revalidates the stored TikTok caption when changing photos to video', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['social' => 'tiktok']);
    $post = Post::factory()->draft()->for($space->user)->for($account)->create(['content' => str_repeat('a', 3000)]);
    Media::factory()->create(['post_id' => $post->id, 'type' => MediaType::Image]);

    $this->actingAs($space->user)->putJson("/api/spaces/{$space->id}/posts/{$post->id}", [
        'media' => [['url' => 'https://example.com/video.mp4', 'type' => 'video']],
    ])->assertUnprocessable()->assertJsonValidationErrors('content');
});
