<?php

use App\Jobs\ImportRecentPosts;
use App\Models\Account;
use App\Models\Media;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\Import\ImportManager;
use App\Services\OAuth\OAuthManager;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    $this->account = Account::factory()->threads()->create();
});

it('prevents imports for the same account from overlapping', function () {
    $middleware = collect((new ImportRecentPosts($this->account))->middleware())
        ->first(fn (object $middleware): bool => $middleware instanceof WithoutOverlapping);

    expect($middleware)->toBeInstanceOf(WithoutOverlapping::class)
        ->and($middleware->key)->toBe("account:{$this->account->id}")
        ->and($middleware->releaseAfter)->toBeNull()
        ->and($middleware->expiresAfter)->toBe(3600);
});

it('imports recent posts, skips replies, and follows paging', function () {
    Http::fake([
        '*/threads?*' => Http::sequence()
            ->push([
                'data' => [
                    ['id' => 'p1', 'media_type' => 'TEXT_POST', 'text' => 'first', 'timestamp' => '2026-06-10T10:00:00+0000'],
                    ['id' => 'r1', 'media_type' => 'TEXT_POST', 'text' => 'reply', 'timestamp' => '2026-06-10T11:00:00+0000', 'replied_to' => ['id' => 'x']],
                ],
                'paging' => ['next' => 'https://graph.threads.net/v1.0/next-page'],
            ]),
        'graph.threads.net/v1.0/next-page' => Http::response([
            'data' => [
                ['id' => 'p2', 'media_type' => 'TEXT_POST', 'text' => 'second', 'timestamp' => '2026-06-11T10:00:00+0000'],
            ],
        ]),
    ]);

    (new ImportRecentPosts($this->account))->handle(
        app(ImportManager::class),
        app(OAuthManager::class),
        app(App\Actions\ImportPost::class),
    );

    expect(Post::count())->toBe(2)
        ->and(Post::pluck('content')->all())->toEqualCanonicalizing(['first', 'second'])
        ->and(Post::where('metadata->platform_id', 'r1')->exists())->toBeFalse();
});

it('preloads posts and media once for a multi-post import', function () {
    $user = $this->account->space->user;
    $remotePosts = [];

    foreach (range(1, 6) as $number) {
        $platformId = "p{$number}";
        $post = Post::factory()
            ->published()
            ->for($user)
            ->for($this->account)
            ->create([
                'content' => "old {$number}",
                'metadata' => [
                    'platform_id' => $platformId,
                    'permalink' => "https://threads.net/old/{$number}",
                ],
            ]);

        Media::factory()
            ->remote()
            ->for($user)
            ->for($post)
            ->create([
                'order' => 0,
                'metadata' => [
                    'source_id' => $platformId,
                    'source_url' => "https://cdn.threads.net/old/{$number}.jpg",
                ],
            ]);

        $remotePosts[] = [
            'id' => $platformId,
            'media_type' => 'IMAGE',
            'media_url' => "https://cdn.threads.net/new/{$number}.jpg",
            'permalink' => "https://threads.net/new/{$number}",
            'text' => "new {$number}",
            'timestamp' => '2026-06-10T10:00:00+0000',
        ];
    }

    // Include a brand-new media post: creating it must not trigger an empty
    // relation lookup or reload after the insert.
    $remotePosts[] = [
        'id' => 'p7',
        'media_type' => 'IMAGE',
        'media_url' => 'https://cdn.threads.net/new/7.jpg',
        'permalink' => 'https://threads.net/new/7',
        'text' => 'new 7',
        'timestamp' => '2026-06-10T10:00:00+0000',
    ];

    Http::fake([
        '*/threads?*' => Http::response(['data' => $remotePosts]),
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();

    (new ImportRecentPosts($this->account))->handle(
        app(ImportManager::class),
        app(OAuthManager::class),
        app(App\Actions\ImportPost::class),
    );

    $queries = collect(DB::getQueryLog())->pluck('query');

    DB::disableQueryLog();

    $postLookups = $queries->filter(fn (string $query): bool => str_starts_with($query, 'select')
        && str_contains($query, 'from "posts"')
        && str_contains($query, 'platform_id'));
    $mediaLookups = $queries->filter(fn (string $query): bool => str_starts_with($query, 'select')
        && str_contains($query, 'from "media"'));
    // Single-image posts each dirty one row; all of them must land in one write, not one per post.
    $mediaUpdates = $queries->filter(fn (string $query): bool => str_starts_with($query, 'update "media"'));

    expect($postLookups)->toHaveCount(1)
        ->and($mediaLookups)->toHaveCount(1)
        ->and($mediaUpdates)->toHaveCount(1)
        ->and(Post::where('account_id', $this->account->id)->pluck('content')->all())
        ->toEqualCanonicalizing(array_map(fn (int $number): string => "new {$number}", range(1, 7)))
        ->and(Media::whereHas('post', fn ($query) => $query->where('account_id', $this->account->id))
            ->get()->map(fn (Media $media): string => $media->metadata['source_url'])->all())
        ->toEqualCanonicalizing(array_map(fn (int $number): string => "https://cdn.threads.net/new/{$number}.jpg", range(1, 7)));
});

it('refreshes a carousel\'s rotated media urls in one write', function () {
    $user = $this->account->space->user;
    $post = Post::factory()->published()->for($user)->for($this->account)->create([
        'metadata' => ['platform_id' => 'c1', 'permalink' => 'https://threads.net/c1'],
    ]);

    $slides = collect(range(0, 5))->map(fn (int $order): Media => Media::factory()->remote()->for($user)->for($post)->create([
        'order' => $order,
        'alt' => "slide {$order}",
        'metadata' => ['source_id' => "s{$order}", 'source_url' => "https://cdn.threads.net/old/{$order}.jpg", 'kept' => true],
    ]));

    $this->travel(1)->hour();

    DB::flushQueryLog();
    DB::enableQueryLog();

    app(App\Actions\ImportPost::class)->importMany($this->account, [[
        'platform_id' => 'c1',
        'permalink' => 'https://threads.net/c1',
        'text' => $post->content,
        'published_at' => $post->published_at,
        'media' => $slides->map(fn (Media $media, int $order): array => [
            'source_id' => "s{$order}",
            'source_url' => "https://cdn.threads.net/new/{$order}.jpg",
            'type' => $media->type,
            'mime' => $media->mime,
        ])->all(),
    ]]);

    $mediaWrites = collect(DB::getQueryLog())->pluck('query')
        ->filter(fn (string $query): bool => preg_match('/^(update|insert into) "?media"? /', $query) === 1);

    DB::disableQueryLog();

    expect($mediaWrites)->toHaveCount(1)
        ->and(Media::count())->toBe(6);

    $slides->each(function (Media $before) {
        $after = $before->fresh();

        expect($after->metadata)->toBe([
            'source_id' => $before->metadata['source_id'],
            'source_url' => "https://cdn.threads.net/new/{$before->order}.jpg",
            'kept' => true,
        ])
            ->and($after->alt)->toBe($before->alt)
            ->and($after->path)->toBe($before->path)
            ->and($after->created_at->equalTo($before->created_at))->toBeTrue()
            ->and($after->updated_at->greaterThan($before->updated_at))->toBeTrue();
    });
});

it('does not resurrect media deleted after the posts were preloaded', function () {
    $user = $this->account->space->user;
    $post = Post::factory()->published()->for($user)->for($this->account)->create([
        'metadata' => ['platform_id' => 'c1', 'permalink' => 'https://threads.net/c1'],
    ]);
    $kept = Media::factory()->remote()->for($user)->for($post)->create(['order' => 0, 'metadata' => ['source_id' => 's0', 'source_url' => 'https://cdn/old/0']]);
    $deleted = Media::factory()->remote()->for($user)->for($post)->create(['order' => 1, 'metadata' => ['source_id' => 's1', 'source_url' => 'https://cdn/old/1']]);

    // Lands between the preload and the media refresh, like a concurrent delete.
    Post::updated(fn () => Media::whereKey($deleted->id)->delete());

    app(App\Actions\ImportPost::class)->importMany($this->account, [[
        'platform_id' => 'c1',
        'permalink' => 'https://threads.net/c1',
        'text' => 'changed',
        'published_at' => $post->published_at,
        'media' => [
            ['source_id' => 's0', 'source_url' => 'https://cdn/new/0', 'type' => $kept->type, 'mime' => $kept->mime],
            ['source_id' => 's1', 'source_url' => 'https://cdn/new/1', 'type' => $deleted->type, 'mime' => $deleted->mime],
        ],
    ]]);

    expect(Media::whereKey($deleted->id)->exists())->toBeFalse()
        ->and($kept->fresh()->metadata['source_url'])->toBe('https://cdn/new/0');
});

it('refreshes media created earlier in the same run alongside preloaded media', function () {
    $user = $this->account->space->user;
    $post = Post::factory()->published()->for($user)->for($this->account)->create([
        'metadata' => ['platform_id' => 'c1', 'permalink' => 'https://threads.net/c1'],
    ]);
    $existing = Media::factory()->remote()->for($user)->for($post)->create(['order' => 0, 'metadata' => ['source_id' => 's0', 'source_url' => 'https://cdn/old/0']]);

    $payload = fn (string $version): array => [
        'platform_id' => 'c1',
        'permalink' => 'https://threads.net/c1',
        'text' => $post->content,
        'published_at' => $post->published_at,
        'media' => [
            ['source_id' => 's0', 'source_url' => "https://cdn/{$version}/0", 'type' => $existing->type, 'mime' => $existing->mime],
            ['source_id' => 's1', 'source_url' => "https://cdn/{$version}/1", 'type' => $existing->type, 'mime' => $existing->mime],
        ],
    ];

    // A defensive duplicate whose signed URLs rotated between pages.
    app(App\Actions\ImportPost::class)->importMany($this->account, [$payload('a'), $payload('b')]);

    expect(Media::where('post_id', $post->id)->orderBy('order')->get()->map(fn (Media $media) => $media->metadata['source_url'])->all())
        ->toBe(['https://cdn/b/0', 'https://cdn/b/1']);
});

it('imports recent instagram media and follows paging', function () {
    $account = Account::factory()->instagram()->create();

    Http::fake([
        '*/media?*' => Http::response([
            'data' => [
                ['id' => 'm1', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.instagram.com/m1.jpg', 'caption' => 'first', 'timestamp' => '2026-06-10T10:00:00+0000'],
            ],
            'paging' => ['next' => 'https://graph.instagram.com/v22.0/next-page'],
        ]),
        'graph.instagram.com/v22.0/next-page' => Http::response([
            'data' => [
                ['id' => 'm2', 'media_type' => 'VIDEO', 'media_url' => 'https://cdn.instagram.com/m2.mp4', 'caption' => 'second', 'timestamp' => '2026-06-11T10:00:00+0000'],
            ],
        ]),
    ]);

    (new ImportRecentPosts($account))->handle(
        app(ImportManager::class),
        app(OAuthManager::class),
        app(App\Actions\ImportPost::class),
    );

    expect(Post::count())->toBe(2)
        ->and(Post::pluck('content')->all())->toEqualCanonicalizing(['first', 'second']);
});

it('flags the account for reconnection when the import token was revoked', function () {
    $account = Account::factory()->instagram()->create();

    Http::fake([
        '*/media?*' => Http::response([
            'error' => [
                'message' => 'Error validating access token: The session has been invalidated because the user changed their password.',
                'type' => 'OAuthException',
                'code' => 190,
                'error_subcode' => 460,
            ],
        ], 400),
    ]);

    (new ImportRecentPosts($account))->handle(
        app(ImportManager::class),
        app(OAuthManager::class),
        app(App\Actions\ImportPost::class),
    );

    expect($account->refresh()->disconnected_at)->not->toBeNull()
        ->and(Post::count())->toBe(0);
});

it('logs and drops import failures that are not a revoked token', function () {
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $message === 'Post import failed'
            && $context['account_id'] === $this->account->id
            && $context['social'] === 'threads');

    Http::fake([
        '*/threads?*' => Http::response(['error' => ['message' => 'boom', 'code' => 2]], 500),
    ]);

    (new ImportRecentPosts($this->account))->handle(
        app(ImportManager::class),
        app(OAuthManager::class),
        app(App\Actions\ImportPost::class),
    );

    expect($this->account->refresh()->disconnected_at)->toBeNull()
        ->and(Post::count())->toBe(0);
});

it('logs and drops a threads import rejected for a missing permission', function () {
    Log::shouldReceive('warning')->once()->withArgs(
        fn (string $message): bool => $message === 'Post import failed',
    );

    Http::fake([
        '*/threads?*' => Http::response([
            'error' => [
                'message' => '(#10) Application does not have permission for this action',
                'type' => 'OAuthException',
                'code' => 10,
            ],
        ], 400),
    ]);

    (new ImportRecentPosts($this->account))->handle(
        app(ImportManager::class),
        app(OAuthManager::class),
        app(App\Actions\ImportPost::class),
    );

    // A missing scope is not a revoked token — the account stays connected.
    expect($this->account->refresh()->disconnected_at)->toBeNull()
        ->and(Post::count())->toBe(0);
});

it('imports recent facebook page posts, skips shares, and follows paging', function () {
    $account = Account::factory()->facebook()->create();

    Http::fake([
        '*/posts?*' => Http::response([
            'data' => [
                [
                    'id' => '111_1',
                    'message' => 'first',
                    'created_time' => '2026-06-10T10:00:00+0000',
                    'status_type' => 'added_photos',
                    'attachments' => ['data' => [[
                        'media_type' => 'photo',
                        'type' => 'photo',
                        'media' => ['image' => ['src' => 'https://scontent.fbcdn.net/1.jpg']],
                        'target' => ['id' => 'photo-1', 'url' => 'https://facebook.com/photo-1'],
                    ]]],
                ],
                [
                    'id' => '111_2',
                    'message' => 'a share',
                    'created_time' => '2026-06-10T11:00:00+0000',
                    'status_type' => 'shared_story',
                ],
            ],
            'paging' => ['next' => 'https://graph.facebook.com/v22.0/next-page'],
        ]),
        'graph.facebook.com/v22.0/next-page' => Http::response([
            'data' => [
                ['id' => '111_3', 'message' => 'second', 'created_time' => '2026-06-11T10:00:00+0000', 'status_type' => 'mobile_status_update'],
            ],
        ]),
    ]);

    (new ImportRecentPosts($account))->handle(
        app(ImportManager::class),
        app(OAuthManager::class),
        app(App\Actions\ImportPost::class),
    );

    expect(Post::count())->toBe(2)
        ->and(Post::pluck('content')->all())->toEqualCanonicalizing(['first', 'second'])
        ->and(Post::where('metadata->platform_id', '111_2')->exists())->toBeFalse();
});

it('dispatches for facebook accounts', function () {
    Illuminate\Support\Facades\Queue::fake();

    $account = Account::factory()->facebook()->create();

    $this->artisan('posts:import-recent')->assertSuccessful();

    Illuminate\Support\Facades\Queue::assertPushed(
        ImportRecentPosts::class,
        fn (ImportRecentPosts $job) => $job->account->is($account),
    );
    // One for this page, one for the threads account from beforeEach — both
    // socials are on the rollout list now.
    Illuminate\Support\Facades\Queue::assertPushed(ImportRecentPosts::class, 2);
});

it('dispatches for threads accounts on the default rollout list', function () {
    Illuminate\Support\Facades\Queue::fake();

    $this->artisan('posts:import-recent')->assertSuccessful();

    Illuminate\Support\Facades\Queue::assertPushed(
        ImportRecentPosts::class,
        fn (ImportRecentPosts $job) => $job->account->is($this->account),
    );
});

it('does not dispatch jobs for disabled drivers', function () {
    config()->set('import.enabled', ['instagram']);

    Illuminate\Support\Facades\Queue::fake();

    Account::factory()->instagram()->create();

    // The threads account from beforeEach is registered but off the list.
    $this->artisan('posts:import-recent')->assertSuccessful();

    Illuminate\Support\Facades\Queue::assertPushed(ImportRecentPosts::class, 1);
});

it('dispatches for app-owner accounts even when the driver is disabled for rollout', function () {
    config()->set('import.enabled', ['instagram']);

    Illuminate\Support\Facades\Queue::fake();

    $owner = User::factory()->appOwner()->create();
    $account = Account::factory()->threads()->for(Space::factory()->for($owner))->create();

    $this->artisan('posts:import-recent')->assertSuccessful();

    Illuminate\Support\Facades\Queue::assertPushed(
        ImportRecentPosts::class,
        fn (ImportRecentPosts $job) => $job->account->is($account),
    );
    Illuminate\Support\Facades\Queue::assertPushed(ImportRecentPosts::class, 1);
});

it('is dispatched per connected account by the command', function () {
    config()->set('import.enabled', ['threads']);

    Illuminate\Support\Facades\Queue::fake();

    Account::factory()->threads()->create();
    Account::factory()->threads()->create(['disconnected_at' => now()]);

    $this->artisan('posts:import-recent')->assertSuccessful();

    Illuminate\Support\Facades\Queue::assertPushed(ImportRecentPosts::class, 2);
});

/**
 * A platform switched off by leaving its OAuth keys unset cannot renew its
 * tokens, so its accounts are neither dispatched nor, if already queued, run.
 */
it('skips accounts on a social whose keys are unset', function () {
    disableSocial('threads');

    Illuminate\Support\Facades\Queue::fake();

    $this->artisan('posts:import-recent')->assertSuccessful();

    Illuminate\Support\Facades\Queue::assertNotPushed(ImportRecentPosts::class);
});

it('no-ops an already queued import once its social is disabled', function () {
    disableSocial('threads');

    Http::fake();

    (new ImportRecentPosts($this->account))->handle(
        app(ImportManager::class),
        app(OAuthManager::class),
        app(App\Actions\ImportPost::class),
    );

    Http::assertNothingSent();

    expect(Post::count())->toBe(0);
});
