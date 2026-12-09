<?php

use App\Models\Account;
use App\Models\MetricSnapshot;
use App\Models\Post;
use App\Models\Space;

it('prunes snapshots whose subject no longer exists', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->threads()->for($space)->create();
    $post = Post::factory()->for($space->user)->for($account)->published()->create();

    $keptPost = $post->snapshots()->create(['date' => now()->startOfDay(), 'metrics' => ['views' => 1]]);
    $keptAccount = $account->snapshots()->create(['date' => now()->startOfDay(), 'metrics' => ['followers' => 1]]);

    MetricSnapshot::factory()->create([
        'subject_id' => 999999,
        'date' => now()->startOfDay(),
    ]);

    MetricSnapshot::factory()->forAccount()->create([
        'subject_id' => 999999,
        'date' => now()->startOfDay(),
    ]);

    $this->artisan('analytics:prune-snapshots')->assertSuccessful();

    expect(MetricSnapshot::count())->toBe(2)
        ->and(MetricSnapshot::find($keptPost->id))->not->toBeNull()
        ->and(MetricSnapshot::find($keptAccount->id))->not->toBeNull();
});
