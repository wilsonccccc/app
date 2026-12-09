<?php

use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Models\Account;
use App\Models\Post;
use App\Models\PostReview;
use App\Models\Space;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

it('passes empty accounts when space has no accounts', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->has('accounts.data', 0)
        );
});

it('rejects creating a post with no accounts selected', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->post("/spaces/{$space->id}/posts", [
            'space_id' => $space->id,
            'is_draft' => false,
            'items' => [],
        ])
        ->assertInvalid(['items' => 'Select at least one account.']);
});

it('flattens a multi-account cluster to one row per post', function () {
    $space = Space::factory()->create();
    $account1 = Account::factory()->for($space)->create();
    $account2 = Account::factory()->for($space)->create();

    $clusterId = Str::ulid();
    Post::factory()->for($space->user)->for($account1)->create(['cluster_id' => $clusterId]);
    Post::factory()->for($space->user)->for($account2)->create(['cluster_id' => $clusterId]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->missing('posts')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 2)
                ->where('posts.data.0.cluster_id', (string) $clusterId)
                ->where('posts.data.1.cluster_id', (string) $clusterId)
                ->where('posts.meta.total', 2)
            )
        );
});

it('paginates 15 posts per page', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    for ($i = 0; $i < 20; $i++) {
        Post::factory()->for($space->user)->for($account)->create([
            'cluster_id' => Str::ulid(),
        ]);
    }

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 15)
                ->where('posts.meta.per_page', 15)
                ->where('posts.meta.total', 20)
                ->where('posts.meta.last_page', 2)
            )
        );
});

it('deletes a post via web', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->delete("/spaces/{$space->id}/posts/{$post->id}")
        ->assertRedirect();

    $this->assertDatabaseMissing('posts', ['id' => $post->id]);
});

it('prevents deleting another users post via web', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->create();
    $otherUser = \App\Models\User::factory()->create();

    $this->actingAs($otherUser)
        ->delete("/spaces/{$space->id}/posts/{$post->id}")
        ->assertForbidden();

    $this->assertDatabaseHas('posts', ['id' => $post->id]);
});

it('filters the errors tab to error posts and counts them', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    Post::factory()->error()->for($space->user)->for($account)->create();
    Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=errors')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->where('filters.tab', 'errors')
            ->where('counts.errors', 1)
            ->where('counts.queue', 1)
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
                ->where('posts.data.0.status', PostStatus::Error->value)
            )
        );
});

it('shares failed_posts true when a space post is in error', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    Post::factory()->error()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('failed_posts', true));
});

it('shares failed_posts false when no space post is in error', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('failed_posts', false));
});

it('scopes failed_posts to the current space', function () {
    $space = Space::factory()->create();
    $other = Space::factory()->for($space->user)->create();
    $otherAccount = Account::factory()->for($other)->create();
    Post::factory()->error()->for($space->user)->for($otherAccount)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('failed_posts', false));
});

it('retries an errored post via web returning a redirect', function () {
    Queue::fake();

    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $post = Post::factory()->error()->for($space->user)->for($account)->create([
        'metadata' => ['error' => 'Boom', 'failed_at' => now()->toIso8601String()],
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->post("/spaces/{$space->id}/posts/{$post->id}/retry")
        ->assertRedirect();

    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);
    Queue::assertPushed(PublishPost::class, fn ($job) => $job->post->id === $post->id);
});

it('paginates rows per post, not per cluster', function () {
    $space = Space::factory()->create();
    $account1 = Account::factory()->for($space)->create();
    $account2 = Account::factory()->for($space)->create();
    $account3 = Account::factory()->for($space)->create();

    // 16 three-account posts = 48 rows; cluster boundaries no longer bound pages.
    for ($i = 0; $i < 16; $i++) {
        $clusterId = Str::ulid();
        Post::factory()->for($space->user)->for($account1)->create(['cluster_id' => $clusterId]);
        Post::factory()->for($space->user)->for($account2)->create(['cluster_id' => $clusterId]);
        Post::factory()->for($space->user)->for($account3)->create(['cluster_id' => $clusterId]);
    }

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 15)
                ->where('posts.meta.per_page', 15)
                ->where('posts.meta.total', 48)
                ->where('posts.meta.last_page', 4)
            )
        );
});

it('includes one row per post for every account in a cluster', function () {
    $space = Space::factory()->create();
    $accounts = Account::factory()->count(4)->for($space)->create();
    $clusterId = Str::ulid();

    foreach ($accounts as $account) {
        Post::factory()->for($space->user)->for($account)->create(['cluster_id' => $clusterId]);
    }

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 4)
                ->where('posts.data.0.cluster_id', (string) $clusterId)
                ->where('posts.data.3.cluster_id', (string) $clusterId)
                ->where('posts.meta.total', 4)
            )
        );
});

it('opens a post review on the standalone approval page', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $post = Post::factory()->pendingApproval()->for($space->user)->for($account)->create();

    $review = PostReview::factory()->for($space)->create([
        'post_id' => $post->id,
        'requested_by_user_id' => $space->user->id,
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get(route('approvals.show', $review))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('approvals')
            ->where('selected.id', $review->id)
            ->where('selected.post.id', $post->id)
        );
});

it('filters rows to the selected account within a multi-account cluster', function () {
    $space = Space::factory()->create();
    $linkedin = Account::factory()->for($space)->create();
    $x = Account::factory()->for($space)->create();

    $clusterId = Str::ulid();
    Post::factory()->for($space->user)->for($linkedin)->create(['cluster_id' => $clusterId]);
    Post::factory()->for($space->user)->for($x)->create(['cluster_id' => $clusterId]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/posts?account_ids[]={$linkedin->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
                ->where('posts.data.0.account_id', $linkedin->id)
            )
        );
});

it('separates a mixed-status cluster across tabs', function () {
    $space = Space::factory()->create();
    $account1 = Account::factory()->for($space)->create();
    $account2 = Account::factory()->for($space)->create();

    $clusterId = Str::ulid();
    Post::factory()->error()->for($space->user)->for($account1)->create(['cluster_id' => $clusterId]);
    Post::factory()->published()->for($space->user)->for($account2)->create(['cluster_id' => $clusterId]);

    // Errors holds the errored post (Queue is Scheduled/Processing only)...
    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=errors')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
                ->where('posts.data.0.account_id', $account1->id)
            )
        );

    // ...while Sent shows the published one.
    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=sent')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
                ->where('posts.data.0.account_id', $account2->id)
            )
        );
});
