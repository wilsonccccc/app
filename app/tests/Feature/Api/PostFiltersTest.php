<?php

use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;

it('filters posts by the requested statuses', function (array $query, array $matchingIndexes) {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $posts = [
        Post::factory()->for($space->user)->for($account)->create(),
        Post::factory()->for($space->user)->for($account)->create(),
        Post::factory()->for($space->user)->for($account)->published()->create(),
        Post::factory()->for($space->user)->for($account)->draft()->create(),
    ];

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts?".http_build_query($query))
        ->assertSuccessful();

    expect($response->json('data.*.id'))->toEqualCanonicalizing(
        array_map(fn (int $index): int => $posts[$index]->id, $matchingIndexes),
    );
})->with([
    'single draft' => [['status' => PostStatus::Draft->value], [3]],
    'single scheduled' => [['status' => PostStatus::Scheduled->value], [0, 1]],
    'scheduled and published' => [['statuses' => [PostStatus::Scheduled->value, PostStatus::Published->value]], [0, 1, 2]],
    'draft and published' => [['statuses' => [PostStatus::Draft->value, PostStatus::Published->value]], [2, 3]],
]);

it('filters posts by multiple account ids', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $secondAccount = Account::factory()->for($space)->create();
    $thirdAccount = Account::factory()->for($space)->create();

    $first = Post::factory()->for($space->user)->for($account)->create();
    $second = Post::factory()->for($space->user)->for($secondAccount)->create();
    Post::factory()->for($space->user)->for($thirdAccount)->create();

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts?account_ids[]={$account->id}&account_ids[]={$secondAccount->id}")
        ->assertSuccessful();

    expect($response->json('data.*.id'))->toEqualCanonicalizing([$first->id, $second->id]);
});

it('includes both date boundaries and excludes posts outside the range', function (string $dateField, PostStatus $status) {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();
    $posts = collect([
        '2026-02-28 23:59:59',
        '2026-03-01 00:00:00',
        '2026-03-15 10:00:00',
        '2026-03-31 23:59:59',
        '2026-04-01 00:00:00',
    ])->map(fn (string $date): Post => Post::factory()->for($space->user)->for($account)->create([
        'status' => $status,
        'scheduled_at' => null,
        'published_at' => null,
        $dateField => $date,
    ]));

    $response = $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts?".http_build_query([
            'from' => '2026-03-01 00:00:00',
            'to' => '2026-03-31 23:59:59',
        ]))
        ->assertSuccessful();

    expect($response->json('data.*.id'))->toEqualCanonicalizing($posts->slice(1, 3)->pluck('id')->all());
})->with([
    'scheduled time' => ['scheduled_at', PostStatus::Scheduled],
    'published time' => ['published_at', PostStatus::Published],
]);

it('respects custom per_page parameter', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->count(5)->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts?per_page=2")
        ->assertSuccessful()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.per_page', 2);
});

it('caps per_page at 200', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create();

    Post::factory()->count(3)->for($space->user)->for($account)->create();

    $this->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/posts?per_page=999")
        ->assertSuccessful()
        ->assertJsonPath('meta.per_page', 200);
});
