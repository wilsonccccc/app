<?php

use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;

/**
 * One definition of "this post has analytics worth reading", replacing five
 * call sites that each rebuilt it and disagreed on whether an empty blob is an
 * absence or a zero, so the same post could count in the chart and the export
 * but not in the figures beside them.
 */
beforeEach(function () {
    $this->space = Space::factory()->create();
    $this->account = Account::factory()->threads()->for($this->space)->create();
});

function eligiblePost(array $attributes): Post
{
    return Post::factory()
        ->for(test()->space->user)
        ->for(test()->account)
        ->published()
        ->create([...['published_at' => now()->subDay()], ...$attributes]);
}

it('includes a post with collected metrics', function () {
    $post = eligiblePost(['analytics' => ['views' => 900, 'likes' => 12]]);

    expect(Post::query()->analyticsEligible()->pluck('id')->all())->toBe([$post->id]);
});

it('includes a genuine zero', function () {
    $post = eligiblePost(['analytics' => ['views' => 0]]);

    expect(Post::query()->analyticsEligible()->pluck('id')->all())->toBe([$post->id]);
});

it('excludes a post that was never collected', function () {
    eligiblePost(['analytics' => null]);

    expect(Post::query()->analyticsEligible()->count())->toBe(0);
});

it('excludes an empty blob left by a platform that returned no data', function () {
    eligiblePost(['analytics' => []]);

    expect(Post::query()->analyticsEligible()->count())->toBe(0);
});

it('excludes posts that are not published', function () {
    eligiblePost(['analytics' => ['views' => 5], 'status' => PostStatus::Draft]);
    eligiblePost(['analytics' => ['views' => 5], 'status' => PostStatus::Scheduled]);

    expect(Post::query()->analyticsEligible()->count())->toBe(0);
});

it('excludes a published post with no publish timestamp', function () {
    eligiblePost(['analytics' => ['views' => 5], 'published_at' => null]);

    expect(Post::query()->analyticsEligible()->count())->toBe(0);
});
