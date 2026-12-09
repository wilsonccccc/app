<?php

use App\Models\Account;
use App\Models\Post;

beforeEach(function () {
    $this->account = Account::factory()->threads()->create();
});

function makePost(array $attributes): Post
{
    return Post::factory()->published()->create(array_merge([
        'account_id' => test()->account->id,
        'user_id' => test()->account->space->user_id,
    ], $attributes));
}

it('deletes imported posts older than the retention window', function () {
    config()->set('import.retention_days', 15);

    $stale = makePost([
        'metadata' => ['platform_id' => 'a', 'imported_at' => now()->subDays(30)->toIso8601String()],
        'published_at' => now()->subDays(30),
    ]);

    $recentImport = makePost([
        'metadata' => ['platform_id' => 'b', 'imported_at' => now()->toIso8601String()],
        'published_at' => now()->subDays(2),
    ]);

    $nativeOld = makePost([
        'metadata' => ['platform_id' => 'c'],
        'published_at' => now()->subDays(30),
    ]);

    $this->artisan('posts:prune-imported')->assertSuccessful();

    expect(Post::find($stale->id))->toBeNull()
        ->and(Post::find($recentImport->id))->not->toBeNull()
        ->and(Post::find($nativeOld->id))->not->toBeNull();
});

it('does nothing when retention is disabled', function () {
    config()->set('import.retention_days', null);

    $stale = makePost([
        'metadata' => ['platform_id' => 'a', 'imported_at' => now()->subDays(30)->toIso8601String()],
        'published_at' => now()->subDays(30),
    ]);

    $this->artisan('posts:prune-imported')->assertSuccessful();

    expect(Post::find($stale->id))->not->toBeNull();
});
