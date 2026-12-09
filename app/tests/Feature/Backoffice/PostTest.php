<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;

test('admin sees posts for the last thirty days and the next seven days', function () {
    $admin = User::factory()->admin()->create();

    Post::factory()->published()->count(2)->create(['published_at' => now()->subDays(2)]);
    Post::factory()->published()->create(['published_at' => now()->subDays(29)]);

    /** Outside the window, and a scheduled post inside it. */
    Post::factory()->published()->create(['published_at' => now()->subDays(31)]);
    Post::factory()->create(['scheduled_at' => now()->addDay()]);

    $today = now()->utc()->toDateString();

    $this->actingAs($admin)
        ->get('/backoffice/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('backoffice/posts')
            ->has('published_per_day', 37)
            ->where('published_per_day.0.date', now()->utc()->subDays(29)->toDateString())
            ->where('published_per_day.0.count', 1)
            ->where('published_per_day.27.count', 2)
            ->where('published_per_day.29.date', $today)
            ->where('published_per_day.29.count', 0)
            ->where('published_per_day.30.count', 1)
            ->where('published_per_day.36.date', now()->utc()->addDays(7)->toDateString()));
});

test('imported posts and thread replies are left out of the daily count', function () {
    $admin = User::factory()->admin()->create();

    $root = Post::factory()->published()->create(['published_at' => now()->subDay()]);
    Post::factory()->published()->create([
        'published_at' => now()->subDay(),
        'parent_id' => $root->id,
    ]);
    Post::factory()->published()->create([
        'published_at' => now()->subDay(),
        'metadata' => ['imported_at' => now()->toISOString()],
    ]);

    $this->actingAs($admin)
        ->get('/backoffice/posts')
        ->assertInertia(fn ($page) => $page->where('published_per_day.28.count', 1));
});

test('each day carries a per-platform breakdown, biggest platform first', function () {
    $admin = User::factory()->admin()->create();

    $instagram = Account::factory()->create(['social' => 'instagram']);
    $threads = Account::factory()->create(['social' => 'threads']);

    Post::factory()->published()->count(2)->create([
        'published_at' => now()->subDay(),
        'account_id' => $instagram->id,
    ]);
    Post::factory()->published()->create([
        'published_at' => now()->subDay(),
        'account_id' => $threads->id,
    ]);

    $this->actingAs($admin)
        ->get('/backoffice/posts')
        ->assertInertia(fn ($page) => $page
            ->where('published_per_day.28.count', 3)
            ->where('published_per_day.28.socials', [
                ['social' => 'instagram', 'count' => 2],
                ['social' => 'threads', 'count' => 1],
            ])
            ->has('posts_by_social', 2)
            ->where('posts_by_social.0.social', 'instagram')
            ->where('posts_by_social.0.count', 2)
            ->where('posts_by_social.0.statuses.status_1', 2)
            ->where('posts_by_social.1.social', 'threads')
            ->where('posts_by_social.1.count', 1)
            ->where('posts_by_social.1.statuses.status_1', 1)
            /** A day nobody published lists no platforms rather than eight zeroes. */
            ->where('published_per_day.29.socials', []));
});

test('social totals and status breakdowns follow the selected range and statuses', function () {
    $admin = User::factory()->admin()->create();
    $instagram = Account::factory()->create(['social' => 'instagram']);
    $threads = Account::factory()->create(['social' => 'threads']);

    Post::factory()->for($instagram)->create([
        'status' => \App\Enums\PostStatus::Scheduled,
        'scheduled_at' => '2026-09-11 10:00:00',
    ]);
    Post::factory()->for($instagram)->create([
        'status' => \App\Enums\PostStatus::Error,
        'scheduled_at' => '2026-09-11 11:00:00',
    ]);
    Post::factory()->for($threads)->create([
        'status' => \App\Enums\PostStatus::Error,
        'scheduled_at' => '2026-09-11 12:00:00',
    ]);
    Post::factory()->for($instagram)->create([
        'status' => \App\Enums\PostStatus::Error,
        'scheduled_at' => '2026-09-12 00:00:00',
    ]);

    $this->actingAs($admin)
        ->get('/backoffice/posts?from=2026-09-11&to=2026-09-11&statuses[]=2')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('posts_by_social', 2)
            ->where('posts_by_social', function ($stats): bool {
                $bySocial = collect($stats)->keyBy('social');

                return $bySocial['instagram']['count'] === 1
                    && $bySocial['instagram']['statuses']['status_2'] === 1
                    && $bySocial['threads']['count'] === 1
                    && $bySocial['threads']['statuses']['status_2'] === 1;
            }));

    $this->get('/backoffice/posts?from=2026-09-11&to=2026-09-11&statuses[]=0')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('posts_by_social', 1)
            ->where('posts_by_social.0.social', 'instagram')
            ->where('posts_by_social.0.count', 1)
            ->where('posts_by_social.0.statuses.status_0', 1));
});

test('non-admin cannot access backoffice posts', function () {
    $this->actingAs(User::factory()->create())
        ->get('/backoffice/posts')
        ->assertForbidden();
});

test('the ledger lists each publish with its author, account and space', function () {
    $admin = User::factory()->admin()->create();
    $author = User::factory()->create(['name' => 'Test Author', 'email' => 'author@example.com']);
    $space = Space::factory()->for($author)->create(['name' => 'Example Coffee']);
    $account = Account::factory()->for($space)->create([
        'social' => 'instagram',
        'display_name' => 'Example Coffee',
        'handler' => 'examplecoffee',
    ]);

    $post = Post::factory()->published()->for($author)->for($account)->create([
        'published_at' => now()->subDay(),
    ]);

    $this->actingAs($admin)
        ->get('/backoffice/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('published_posts.data', 1, fn ($first) => $first
                ->where('id', $post->id)
                ->where('date', $post->published_at->utc()->toDateString())
                ->where('user.name', 'Test Author')
                ->where('user.email', 'author@example.com')
                ->where('account.social', 'instagram')
                ->where('account.handler', 'examplecoffee')
                ->where('space.name', 'Example Coffee')
                ->etc()
            ));
});

/** The same exclusions as the chart, so the two can never disagree. */
test('the ledger leaves out imported posts and thread replies', function () {
    $admin = User::factory()->admin()->create();

    $root = Post::factory()->published()->create(['published_at' => now()->subDay()]);
    Post::factory()->published()->create([
        'published_at' => now()->subDay(),
        'parent_id' => $root->id,
    ]);
    Post::factory()->published()->create([
        'published_at' => now()->subDay(),
        'metadata' => ['imported_at' => now()->toISOString()],
    ]);

    $this->actingAs($admin)
        ->get('/backoffice/posts')
        ->assertInertia(fn ($page) => $page
            ->has('published_posts.data', 1)
            ->where('published_posts.data.0.id', $root->id)
            ->where('published_posts.meta.total', 1));
});

test('the ledger paginates the selected range, newest first', function () {
    $admin = User::factory()->admin()->create();

    $newest = Post::factory()->published()->create(['published_at' => now()->subDay()]);
    $oldest = Post::factory()->published()->create(['published_at' => now()->subDays(400)]);

    Post::factory()->published()->count(50)->create(['published_at' => now()->subDays(200)]);

    $query = http_build_query(['from' => now()->subDays(400)->toDateString(), 'to' => now()->toDateString(), 'statuses' => [1]]);

    $this->actingAs($admin)
        ->get('/backoffice/posts?'.$query)
        ->assertInertia(fn ($page) => $page
            ->where('published_posts.links.next', fn ($url) => str_contains($url, 'statuses%5B0%5D=1') && str_contains($url, 'from='))
            ->has('published_posts.data', 50)
            ->where('published_posts.data.0.id', $newest->id)
            ->where('published_posts.meta.total', 52));

    /** The tail falls to page two, oldest last. */
    $this->actingAs($admin)
        ->get('/backoffice/posts?'.$query.'&page=2')
        ->assertInertia(fn ($page) => $page
            ->has('published_posts.data', 2)
            ->where('published_posts.data.1.id', $oldest->id));
});

test('all statuses share the same inclusive UTC range in chart and ledger', function () {
    $this->travelTo(now()->utc()->setDate(2026, 9, 10)->startOfDay());
    $admin = User::factory()->admin()->create();
    foreach (\App\Enums\PostStatus::cases() as $status) {
        Post::factory()->create([
            'status' => $status,
            'published_at' => $status === \App\Enums\PostStatus::Published ? '2026-09-11 23:59:59' : null,
            'scheduled_at' => $status === \App\Enums\PostStatus::Draft ? null : '2026-09-11 00:00:00',
            'created_at' => '2026-09-11 00:00:00',
        ]);
    }
    Post::factory()->create(['scheduled_at' => '2026-09-12 00:00:00']);
    Post::factory()->create(['scheduled_at' => '2026-09-10 23:59:59']);

    $this->actingAs($admin)->get('/backoffice/posts?from=2026-09-11&to=2026-09-11')
        ->assertOk()->assertInertia(fn ($page) => $page
        ->has('status_options', 6)
        ->has('published_per_day', 1)
        ->where('published_per_day.0.count', 6)
        ->where('published_per_day.0.statuses', array_fill_keys(['status_0', 'status_1', 'status_2', 'status_3', 'status_4', 'status_5'], 1))
        ->where('published_posts.meta.total', 6)
        ->where('published_posts.data.0.status', 1)
        ->where('published_posts.data.0.activity_at', '2026-09-11T23:59:59.000000Z'));
});

test('selected statuses filter both the chart and table and empty days remain', function () {
    $admin = User::factory()->admin()->create();
    foreach (\App\Enums\PostStatus::cases() as $status) {
        Post::factory()->create(['status' => $status, 'scheduled_at' => '2026-09-11 12:00:00', 'published_at' => null]);
    }
    $this->actingAs($admin)->get('/backoffice/posts?from=2026-09-11&to=2026-09-12&statuses[]=0&statuses[]=2')
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.statuses', [0, 2])
        ->where('published_per_day.0.count', 2)
        ->where('published_per_day.0.statuses.status_0', 1)
        ->where('published_per_day.0.statuses.status_2', 1)
        ->where('published_per_day.0.statuses.status_1', 0)
        ->where('published_per_day.1.count', 0)
        ->where('published_posts.meta.total', 2)
        ->where('published_posts.data.0.status', 2)
        ->where('published_posts.data.1.status', 0));
});

test('default table excludes posts outside the default chart range', function () {
    $admin = User::factory()->admin()->create();
    Post::factory()->published()->create(['published_at' => now()->subDays(31)]);
    Post::factory()->create(['scheduled_at' => now()->addDays(8)]);
    $this->actingAs($admin)->get('/backoffice/posts')->assertInertia(fn ($page) => $page
        ->where('published_posts.meta.total', 0));
});

test('invalid post filters are rejected', function (array $query, string $field) {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->getJson('/backoffice/posts?'.http_build_query($query))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    [['from' => 'invalid'], 'from'],
    [['from' => '2026-09-11', 'to' => '2026-09-10'], 'to'],
    [['statuses' => [99]], 'statuses.0'],
    [['statuses' => 'all'], 'statuses'],
]);

test('default post range includes the full seventh upcoming day on both pages', function (bool $organizationPage) {
    $this->travelTo(now()->utc()->setDate(2026, 9, 12)->startOfDay());
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $organization = $owner->currentOrganization();
    $space = Space::factory()->for($owner)->for($organization)->create();
    $account = Account::factory()->for($space)->create();
    $upcoming = Post::factory()->for($account)->create(['scheduled_at' => '2026-09-19 23:59:59']);
    Post::factory()->for($account)->create(['scheduled_at' => '2026-09-20 00:00:00']);
    $url = $organizationPage ? "/backoffice/organizations/{$organization->id}" : '/backoffice/posts';

    $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.to', '2026-09-19')
        ->has('published_per_day', 37)
        ->where('published_per_day.36.count', 1)
        ->where('published_posts.meta.total', 1)
        ->where('published_posts.data.0.id', $upcoming->id));

    $this->get($url.'?to=2026-09-12')->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.to', '2026-09-12')
        ->where('published_posts.meta.total', 0));
})->with([false, true]);
