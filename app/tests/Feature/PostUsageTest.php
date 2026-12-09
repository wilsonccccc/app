<?php

use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Models\Account;
use App\Models\Post;
use App\Models\PostUsage;
use App\Models\Space;
use App\Models\User;
use App\Services\PostQuota;
use App\Services\Publishing\PublishManager;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'container-1']),
        'graph.threads.net/v1.0/container-1*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'pub-1']),
        'graph.threads.net/v1.0/pub-1*' => Http::response(['permalink' => 'https://threads.net/t/pub1']),
    ]);

    $this->owner = User::factory()->create();
    $this->space = Space::factory()->for($this->owner)->create();
    $this->account = Account::factory()->threads()->for($this->space)->create();
    $this->quota = app(PostQuota::class);
});

it('keeps published usage after deleting the post, account or space', function (string $deleted) {
    $post = Post::factory()->for($this->account)->create();
    (new PublishPost($post))->handle(app(PublishManager::class));

    expect($this->quota->postsUsedThisMonth($this->owner))->toBe(1);

    match ($deleted) {
        'post' => $this->actingAs($this->owner)->deleteJson("/api/spaces/{$this->space->id}/posts/{$post->id}")->assertNoContent(),
        'account' => $this->account->delete(),
        'space' => $this->space->delete(),
        'force-deleted space' => $this->space->forceDelete(),
    };

    expect($this->quota->postsUsedThisMonth($this->owner))->toBe(1)
        ->and($this->quota->postsUsedThisMonthFor([$this->owner->id])->get($this->owner->id))->toBe(1)
        ->and($this->quota->postsUsedThisMonthBySpace([$this->space->id])->get($this->space->id))->toBe(1)
        ->and(PostUsage::query()->sole()->owner_id)->toBe($this->owner->id);
})->with(['post', 'account', 'space', 'force-deleted space']);

it('cannot reuse the free allowance after publishing and deleting every post', function () {
    foreach (range(1, 15) as $number) {
        $post = Post::factory()->for($this->account)->create();
        (new PublishPost($post))->handle(app(PublishManager::class));
        $this->actingAs($this->owner)
            ->deleteJson("/api/spaces/{$this->space->id}/posts/{$post->id}")
            ->assertNoContent();
    }

    expect($this->quota->remainingThisMonth($this->owner))->toBe(0);

    $this->actingAs($this->owner)->postJson("/api/spaces/{$this->space->id}/posts", [
        'space_id' => $this->space->id,
        'is_draft' => false,
        'items' => [[
            'account_id' => $this->account->id,
            'social' => 'threads',
            'main' => ['content' => 'One too many'],
        ]],
    ])->assertUnprocessable()
        ->assertJsonFragment(['message' => $this->quota->limitMessage($this->owner)]);
});

it('records a publish only once and keeps reservations for unpublished posts', function () {
    $post = Post::factory()->for($this->account)->create();
    $scheduled = Post::factory()->for($this->account)->create();
    $pending = Post::factory()->for($this->account)->create(['status' => PostStatus::PendingApproval]);
    Post::factory()->for($this->account)->create(['status' => PostStatus::Draft]);

    (new PublishPost($post))->handle(app(PublishManager::class));
    (new PublishPost($post))->handle(app(PublishManager::class));
    $this->quota->recordPublished($post, $this->space);

    expect(PostUsage::query()->count())->toBe(1)
        ->and($this->quota->postsUsedThisMonth($this->owner))->toBe(3);

    $scheduled->delete();
    $pending->update(['status' => PostStatus::Draft]);
    $post->update(['status' => PostStatus::Draft]);

    expect($this->quota->postsUsedThisMonth($this->owner))->toBe(1);
});

it('excludes imported posts and thread replies from durable usage', function () {
    $parent = Post::factory()->for($this->account)->create();
    $child = Post::factory()->for($this->account)->create(['parent_id' => $parent->id]);
    (new PublishPost($parent))->handle(app(PublishManager::class));

    $imported = Post::factory()->for($this->account)->published()->create([
        'metadata' => ['imported_at' => now()->toIso8601String()],
    ]);
    $this->quota->recordPublished($imported, $this->space);
    $this->quota->recordPublished($child, $this->space);

    expect(PostUsage::query()->count())->toBe(1)
        ->and($this->quota->postsUsedThisMonth($this->owner))->toBe(1);
});

it('does not record failed publishes', function () {
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response(['error' => ['message' => 'Unavailable']], 500)]);
    $post = Post::factory()->for($this->account)->create();

    expect(fn () => (new PublishPost($post))->handle(app(PublishManager::class)))
        ->toThrow(\Illuminate\Http\Client\RequestException::class);

    expect(PostUsage::query()->count())->toBe(0)
        ->and($this->quota->postsUsedThisMonth($this->owner))->toBe(1);

    $post->delete();
    expect($this->quota->postsUsedThisMonth($this->owner))->toBe(0);
});

it('keeps the original owner attribution when space ownership changes', function () {
    $post = Post::factory()->for($this->account)->create();
    (new PublishPost($post))->handle(app(PublishManager::class));
    $newOwner = User::factory()->create();
    $this->space->forceFill(['user_id' => $newOwner->id])->save();

    expect($this->quota->postsUsedThisMonth($this->owner))->toBe(1)
        ->and($this->quota->postsUsedThisMonth($newOwner))->toBe(0)
        ->and($this->quota->postsUsedThisMonthFor([$this->owner->id, $newOwner->id])->all())
        ->toBe([$this->owner->id => 1]);
});

it('uses the original creation month and resets at the next UTC month', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-30 23:59:00', 'UTC'));
    $oldPost = Post::factory()->for($this->account)->create(['created_at' => '2026-08-31 23:59:00']);
    $currentPost = Post::factory()->for($this->account)->create();
    foreach ([$oldPost, $currentPost] as $post) {
        (new PublishPost($post))->handle(app(PublishManager::class));
        $post->delete();
    }

    expect($this->quota->postsUsedThisMonth($this->owner))->toBe(1);
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-01 00:00:00', 'UTC'));
    expect($this->quota->postsUsedThisMonth($this->owner))->toBe(0);
});

it('backfills existing published roots including deleted spaces without charging imports or replies', function () {
    $published = Post::factory()->for($this->account)->published()->create();
    $old = Post::factory()->for($this->account)->published()->create(['created_at' => '2026-01-15 12:00:00']);
    Post::factory()->for($this->account)->published()->create(['parent_id' => $published->id]);
    Post::factory()->for($this->account)->published()->create(['metadata' => ['imported_at' => now()->toIso8601String()]]);
    Post::factory()->for($this->account)->create();
    $this->space->delete();

    $migration = require database_path('migrations/2026_09_10_021904_create_post_usage_table.php');
    $migration->down();
    $migration->up();

    expect(PostUsage::query()->pluck('post_id')->sort()->values()->all())->toBe([$published->id, $old->id])
        ->and(PostUsage::query()->where('post_id', $old->id)->sole()->quota_month->toDateString())->toBe('2026-01-01')
        ->and($this->quota->postsUsedThisMonth($this->owner))->toBe(1);

    $this->account->delete();
    expect($this->quota->postsUsedThisMonth($this->owner))->toBe(1);
});

it('stops publishing and retries when the space was deleted', function (PostStatus $status) {
    $post = Post::factory()->for($this->account)->create(['status' => $status]);
    $post->load('account.space');
    $this->space->delete();

    (new PublishPost($post))->handle(app(PublishManager::class));
    (new PublishPost($post->fresh()))->handle(app(PublishManager::class));

    Http::assertNothingSent();
    expect($post->fresh()->status)->toBe(PostStatus::Error)
        ->and($post->fresh()->metadata['error'])->toBe('The space was deleted before this post could be published.')
        ->and($post->fresh()->published_at)->toBeNull()
        ->and(PostUsage::query()->count())->toBe(0);
})->with([PostStatus::Scheduled, PostStatus::Processing]);
