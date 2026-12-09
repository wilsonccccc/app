<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\ScheduledComment;
use App\Models\Space;
use Illuminate\Support\Str;

it('exposes scheduled comments on the posts page so the dialog can show them', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->threads()->create();
    $post = Post::factory()->for($space->user)->for($account)->create(); // scheduled -> queue tab

    ScheduledComment::factory()->create([
        'post_id' => $post->id,
        'account_id' => $account->id,
        'user_id' => $space->user->id,
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=queue')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->loadDeferredProps(fn ($reload) => $reload->has('posts.data.0.scheduled_comments', 1))
        );
});

it('defaults to the queue tab', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create(); // scheduled
    Post::factory()->for($space->user)->for($account)->draft()->create();
    Post::factory()->for($space->user)->for($account)->published()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->where('filters.tab', 'queue')
            ->where('filters.account_ids', [])
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
            )
        );
});

it('groups scheduled and processing posts under the queue tab, errors under their own tab', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create(); // scheduled
    Post::factory()->for($space->user)->for($account)->processing()->create();
    Post::factory()->for($space->user)->for($account)->error()->create();
    Post::factory()->for($space->user)->for($account)->draft()->create();
    Post::factory()->for($space->user)->for($account)->published()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=queue')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'queue')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 2)
            )
        );

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=errors')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'errors')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
            )
        );
});

it('shows only drafts on the drafts tab', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create(); // scheduled
    Post::factory()->for($space->user)->for($account)->draft()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=drafts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'drafts')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
            )
        );
});

it('redirects the retired approvals tab to the standalone approval queue', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=approvals&account_ids[]='.$account->id)
        ->assertRedirect(route('approvals.index', ['account_ids' => [$account->id]]));
});

it('shows only published posts on the sent tab', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create(); // scheduled
    Post::factory()->for($space->user)->for($account)->published()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=sent')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'sent')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
            )
        );
});

it('exposes post analytics so feed cards can render metrics', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->published()->create([
        'analytics' => ['impressions' => 1200, 'likes' => 34],
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=sent')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts')
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('posts.data.0.analytics.impressions', 1200)
                ->where('posts.data.0.analytics.likes', 34)
            )
        );
});

/** The All tab was retired; links and bookmarks to it land on the queue. */
it('falls back to the queue tab for the retired all tab', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create(); // scheduled
    Post::factory()->for($space->user)->for($account)->draft()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=all')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'queue')
            ->missing('counts.all')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
            )
        );
});

it('falls back to the queue tab for an unknown tab', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create(); // scheduled

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=bogus')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'queue')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
            )
        );
});

it('exposes per-tab counts', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create(); // scheduled -> queue
    Post::factory()->for($space->user)->for($account)->error()->create(); // errors
    Post::factory()->for($space->user)->for($account)->draft()->create(); // drafts
    Post::factory()->count(3)->for($space->user)->for($account)->published()->create(); // sent

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('counts.queue', 1)
            ->where('counts.errors', 1)
            ->where('counts.drafts', 1)
            ->missing('counts.approvals')
            ->where('counts.sent', 3)
        );
});

it('scopes the counts to the account filter', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $otherAccount = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create(); // scheduled on account
    Post::factory()->for($space->user)->for($otherAccount)->create(); // scheduled on other

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?account_ids[]='.$account->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('counts.queue', 1)
        );
});

it('filters posts by account within the active tab', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $otherAccount = Account::factory()->for($space)->create();

    Post::factory()->for($space->user)->for($account)->create(); // scheduled
    Post::factory()->for($space->user)->for($otherAccount)->create(); // scheduled

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?account_ids[]='.$account->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.account_ids', [(string) $account->id])
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
            )
        );
});

it('combines tab and account filters', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $otherAccount = Account::factory()->for($space)->create();

    $draftCluster = Str::ulid();
    Post::factory()->for($space->user)->for($account)->draft()->create(['cluster_id' => $draftCluster]);
    Post::factory()->for($space->user)->for($account)->create(); // scheduled
    Post::factory()->for($space->user)->for($otherAccount)->draft()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=drafts&account_ids[]='.$account->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'drafts')
            ->where('filters.account_ids', [(string) $account->id])
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 1)
                ->where('posts.data.0.cluster_id', (string) $draftCluster)
            )
        );
});

it('sends an unresolved legacy review deep link to the standalone approval queue', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $review = Post::factory()->for($space->user)->for($account)->pendingApproval()->create();
    Post::factory()->for($space->user)->for($account)->create(); // scheduled, not on this tab

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?review='.$review->id)
        ->assertRedirect(route('approvals.index'));
});

it('orders queue posts by latest scheduled_at desc when sorting furthest out', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $oldest = Str::ulid();
    $middle = Str::ulid();
    $newest = Str::ulid();

    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $middle,
        'scheduled_at' => now()->addDays(2),
    ]);
    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $oldest,
        'scheduled_at' => now()->addDay(),
    ]);
    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $newest,
        'scheduled_at' => now()->addDays(3),
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?sort=newest')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 3)
                ->where('posts.data.0.cluster_id', (string) $newest)
                ->where('posts.data.1.cluster_id', (string) $middle)
                ->where('posts.data.2.cluster_id', (string) $oldest)
            )
        );
});

it('orders sent posts by latest published_at desc, not scheduled_at', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $oldest = Str::ulid();
    $middle = Str::ulid();
    $newest = Str::ulid();

    // scheduled_at is inverted relative to published_at so a scheduled_at sort
    // would produce the opposite order — the assertions only pass on published_at.
    Post::factory()->for($space->user)->for($account)->published()->create([
        'cluster_id' => $middle,
        'published_at' => now()->subDays(2),
        'scheduled_at' => now()->subDays(1),
    ]);
    Post::factory()->for($space->user)->for($account)->published()->create([
        'cluster_id' => $newest,
        'published_at' => now()->subDay(),
        'scheduled_at' => now()->subDays(3),
    ]);
    Post::factory()->for($space->user)->for($account)->published()->create([
        'cluster_id' => $oldest,
        'published_at' => now()->subDays(3),
        'scheduled_at' => now()->subDays(2),
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=sent')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            // Sent is the one tab that reads backwards, so it keeps the newest default.
            ->where('filters.sort', 'newest')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 3)
                ->where('posts.data.0.cluster_id', (string) $newest)
                ->where('posts.data.1.cluster_id', (string) $middle)
                ->where('posts.data.2.cluster_id', (string) $oldest)
            )
        );
});

it('defaults the queue to the soonest scheduled_at first', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $soonest = Str::ulid();
    $middle = Str::ulid();
    $furthest = Str::ulid();

    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $middle,
        'scheduled_at' => now()->addDays(2),
    ]);
    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $soonest,
        'scheduled_at' => now()->addDay(),
    ]);
    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $furthest,
        'scheduled_at' => now()->addDays(3),
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.sort', 'oldest')
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 3)
                ->where('posts.data.0.cluster_id', (string) $soonest)
                ->where('posts.data.1.cluster_id', (string) $middle)
                ->where('posts.data.2.cluster_id', (string) $furthest)
            )
        );
});

it('sorts by created_at, not the scheduled date, when sorting by creation', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $newest = Str::ulid();
    $oldest = Str::ulid();

    // scheduled_at is inverted relative to created_at, so the default sort would
    // produce the opposite order — these assertions only pass on created_at.
    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $newest,
        'created_at' => now()->subHour(),
        'scheduled_at' => now()->addDay(),
    ]);
    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $oldest,
        'created_at' => now()->subDays(3),
        'scheduled_at' => now()->addDays(5),
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?sort=created')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.sort', 'created')
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('posts.data.0.cluster_id', (string) $newest)
                ->where('posts.data.1.cluster_id', (string) $oldest)
            )
        );
});

it('sorts by updated_at when sorting by last edit', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $touched = Str::ulid();
    $untouched = Str::ulid();

    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $untouched,
        'updated_at' => now()->subDays(3),
        'scheduled_at' => now()->addDays(5),
    ]);
    Post::factory()->for($space->user)->for($account)->create([
        'cluster_id' => $touched,
        'updated_at' => now()->subMinute(),
        'scheduled_at' => now()->addDay(),
    ]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?sort=updated')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->where('posts.data.0.cluster_id', (string) $touched)
                ->where('posts.data.1.cluster_id', (string) $untouched)
            )
        );
});

it("falls back to the tab's own default sort for an unknown sort", function (string $tab, string $expected) {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get("/posts?tab={$tab}&sort=bogus")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('filters.sort', $expected));
})->with([
    'queue' => ['queue', 'oldest'],
    'drafts' => ['drafts', 'oldest'],
    'sent' => ['sent', 'newest'],
]);

it('leaves the tab counts alone when the sort changes', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->count(2)->for($space->user)->for($account)->create(); // queue
    Post::factory()->for($space->user)->for($account)->draft()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?sort=updated')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('counts.queue', 2)
            ->where('counts.drafts', 1)
        );
});

it('limits the scroll feed to 15 posts per page', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->count(16)->for($space->user)->for($account)->create(); // scheduled -> queue

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=queue')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload->has('posts.data', 15))
        );
});

it('orders the scroll feed with a stable id tiebreaker so pages never overlap', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    // All 16 tied on scheduled_at + cluster_id + account: only the id tiebreaker
    // decides order. That makes the page boundary deterministic so infinite-scroll
    // pages never repeat or skip rows as they merge client-side.
    $posts = Post::factory()->count(16)->for($space->user)->for($account)->create([
        'cluster_id' => Str::ulid(),
        'scheduled_at' => now()->addDay(),
    ]);

    $sortedIds = $posts->pluck('id')->sort()->values();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?tab=queue')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 15)
                // id asc tiebreaker: page 1 holds the 15 smallest ids in order,
                // and the largest id deterministically spills onto page 2.
                ->where('posts.data.0.id', $sortedIds->first())
                ->where('posts.data.14.id', $sortedIds->get(14))
            )
        );
});

it('ignores account ids not belonging to the space', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $foreignAccount = Account::factory()->create(); // different space

    Post::factory()->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?account_ids[]='.$foreignAccount->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->loadDeferredProps(fn ($reload) => $reload
                ->has('posts.data', 0)
            )
        );
});
