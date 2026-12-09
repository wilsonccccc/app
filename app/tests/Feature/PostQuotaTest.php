<?php

use App\Enums\Plan;
use App\Enums\PostStatus;
use App\Jobs\PublishPost;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Services\PostQuota;
use App\Services\Publishing\PublishManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
    ]);
});

/**
 * Create `$count` root posts sharing one cluster — the shape a single submission
 * fanned out to `$count` accounts leaves behind. Each row is its own quota slot.
 */
function createPosts(User $user, Account $account, int $count = 1, ?string $createdAt = null, PostStatus $status = PostStatus::Scheduled): string
{
    $cluster = (string) Str::ulid();
    Post::factory()
        ->count($count)
        ->for($user)
        ->for($account)
        ->state([
            'cluster_id' => $cluster,
            'status' => $status,
            'created_at' => $createdAt ? \Illuminate\Support\Carbon::parse($createdAt) : now(),
        ])
        ->create();

    return $cluster;
}

it('counts every root post created this month, including fan-out siblings', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    createPosts($user, $account, 3); // one submission fanned out 3 ways = 3 slots
    createPosts($user, $account);
    createPosts($user, $account);

    expect(app(PostQuota::class)->postsUsedThisMonth($user))->toBe(5);
});

it('does not count thread replies as extra posts', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    $parent = Post::factory()->for($user)->for($account)->create();

    Post::factory()->count(4)->for($user)->for($account)->create([
        'cluster_id' => $parent->cluster_id,
        'parent_id' => $parent->id,
    ]);

    expect(app(PostQuota::class)->postsUsedThisMonth($user))->toBe(1);
});

it('ignores posts from previous months', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    createPosts($user, $account, createdAt: now()->subMonthNoOverflow()->toDateTimeString());
    createPosts($user, $account);

    expect(app(PostQuota::class)->postsUsedThisMonth($user))->toBe(1);
});

it('uses UTC for the monthly boundary', function () {
    \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-02-01 00:00:00', 'UTC'));

    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    createPosts($user, $account, createdAt: '2026-01-31 23:30:00');
    createPosts($user, $account, createdAt: '2026-02-01 00:30:00');

    expect(app(PostQuota::class)->postsUsedThisMonth($user))->toBe(1);

    \Illuminate\Support\Carbon::setTestNow();
});

it('does not count drafts toward the Free limit', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    for ($i = 0; $i < Plan::Free->monthlyPostLimit(); $i++) {
        createPosts($user, $account, status: PostStatus::Draft);
    }

    $quota = app(PostQuota::class);

    expect($quota->postsUsedThisMonth($user))->toBe(0);
    expect($quota->canCreatePost($user))->toBeTrue();
});

it('counts posts waiting on approval, unlike drafts', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    createPosts($user, $account, 3, status: PostStatus::PendingApproval);
    createPosts($user, $account, 5, status: PostStatus::Draft);

    // Submitting for review is a request to publish, so the pool is spent on the
    // way in — that reservation is what stops a fan-out being approved onto some
    // of its accounts and refused on the rest.
    expect(app(PostQuota::class)->postsUsedThisMonth($user))->toBe(3);
});

it('does not count imported posts toward the Free limit', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    // The rolling analytics import lands published posts in the owner's space —
    // nobody published them through Zilfu, so they must not draw down the pool.
    Post::factory()->count(Plan::Free->monthlyPostLimit())->for($user)->for($account)->published()->create([
        'metadata' => ['imported_at' => now()->toIso8601String()],
    ]);

    createPosts($user, $account);

    $quota = app(PostQuota::class);

    expect($quota->postsUsedThisMonth($user))->toBe(1);
    expect($quota->canCreatePost($user))->toBeTrue();
});

it('reports a 15-post limit for Free users and null for paid users', function () {
    $free = User::factory()->create();
    $paid = User::factory()->create();
    $paid->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => Plan::Pro->priceId(),
        'quantity' => 1,
    ]);
    $gifted = User::factory()->gifted()->create();

    $quota = app(PostQuota::class);
    expect($quota->monthlyLimit($free))->toBe(15);
    expect($quota->monthlyLimit($paid))->toBeNull();
    expect($quota->monthlyLimit($gifted))->toBeNull();
});

it('allows posting while under the Free limit', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    for ($i = 0; $i < Plan::Free->monthlyPostLimit() - 1; $i++) {
        createPosts($user, $account);
    }

    expect(app(PostQuota::class)->canCreatePost($user))->toBeTrue();
});

it('blocks posting once the Free limit is reached', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    for ($i = 0; $i < Plan::Free->monthlyPostLimit(); $i++) {
        createPosts($user, $account);
    }

    expect(app(PostQuota::class)->canCreatePost($user))->toBeFalse();
});

it('still publishes an already-scheduled post when its owner is over the Free limit', function () {
    Http::fake([
        'graph.threads.net/v1.0/*/threads' => Http::response(['id' => 'container-1']),
        'graph.threads.net/v1.0/container-1*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/*/threads_publish' => Http::response(['id' => 'pub-1']),
        'graph.threads.net/v1.0/pub-1*' => Http::response(['permalink' => 'https://threads.net/t/pub1']),
    ]);

    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->threads()->for($space)->create();
    createPosts($user, $account, Plan::Free->monthlyPostLimit());
    $scheduled = Post::factory()->for($user)->for($account)->create();

    $quota = app(PostQuota::class);
    expect($quota->postsUsedThisMonth($user))->toBe(Plan::Free->monthlyPostLimit() + 1)
        ->and($quota->canCreatePost($user))->toBeFalse();

    (new PublishPost($scheduled))->handle(app(PublishManager::class));

    expect($scheduled->fresh()->status)->toBe(PostStatus::Published);
});

it('never blocks gifted users from posting', function () {
    $user = User::factory()->gifted()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    for ($i = 0; $i < 100; $i++) {
        createPosts($user, $account);
    }

    expect(app(PostQuota::class)->canCreatePost($user))->toBeTrue();
});

it('rejects post creation via API when Free user is at the monthly limit', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->threads()->create();

    for ($i = 0; $i < Plan::Free->monthlyPostLimit(); $i++) {
        createPosts($user, $account);
    }

    $this->actingAs($user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'over the limit'],
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonFragment(['message' => "You've hit the Free plan limit of 15 posts this month. Upgrade to create more."]);
});

it('asks a capped Free owner to upgrade, whatever their account count', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $accounts = Account::factory()->count(Plan::Pro->accountLimit() + 1)->for($space)->create();
    createPosts($user, $accounts->first(), Plan::Free->monthlyPostLimit());

    expect(app(PostQuota::class)->limitMessage($user))->toBe(
        "You've hit the Free plan limit of 15 posts this month. Upgrade to create more."
    );
});

it('explains the Free limit after a previous trial has ended', function () {
    $user = User::factory()->create(['trial_started_at' => now()->subMonth()]);
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    createPosts($user, $account, Plan::Free->monthlyPostLimit());

    expect(app(PostQuota::class)->limitMessage($user))->toBe(
        "Your previous trial or paid access has ended, so you're now on the Free plan. Its 15-post monthly limit includes posts created earlier this month. Upgrade to create more."
    );
});

it('explains the Free limit after a former subscriber has churned', function () {
    $user = User::factory()->create(['trial_started_at' => now()->subMonths(6)]);
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'canceled',
        'stripe_price' => Plan::Pro->priceId(),
        'quantity' => 1,
        'ends_at' => now()->subMonth(),
    ]);
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    createPosts($user, $account, Plan::Free->monthlyPostLimit());

    expect(app(PostQuota::class)->limitMessage($user))->toBe(
        "Your previous trial or paid access has ended, so you're now on the Free plan. Its 15-post monthly limit includes posts created earlier this month. Upgrade to create more."
    );
});

it('charges one slot per account in a single submission', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $accounts = Account::factory()->count(3)->for($space)->threads()->create();

    $this->actingAs($user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => $accounts->map(fn (Account $account) => [
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'one post, three accounts'],
            ])->all(),
        ])
        ->assertCreated();

    expect(app(PostQuota::class)->postsUsedThisMonth($user))->toBe(3);
});

it('rejects a fan-out that needs more slots than remain, creating nothing', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $accounts = Account::factory()->count(3)->for($space)->threads()->create();

    for ($i = 0; $i < Plan::Free->monthlyPostLimit() - 1; $i++) {
        createPosts($user, $accounts->first());
    }

    $this->actingAs($user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => $accounts->map(fn (Account $account) => [
                'account_id' => $account->id,
                'social' => 'threads',
                'main' => ['content' => 'needs three of the one slot left'],
            ])->all(),
        ])
        ->assertUnprocessable()
        ->assertJsonFragment(['message' => 'This counts as 3 posts (one per account) but only 1 is left on your Free plan this month. Upgrade to create more.']);

    expect(app(PostQuota::class)->postsUsedThisMonth($user))->toBe(Plan::Free->monthlyPostLimit() - 1);
});

it('lets a Free user save a draft even at the monthly limit', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->threads()->create();

    for ($i = 0; $i < Plan::Free->monthlyPostLimit(); $i++) {
        createPosts($user, $account);
    }

    $this->actingAs($user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'is_draft' => true,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'draft while capped'],
                ],
            ],
        ])
        ->assertCreated();
});

it('blocks converting a draft to scheduled once the limit is reached', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    for ($i = 0; $i < Plan::Free->monthlyPostLimit(); $i++) {
        createPosts($user, $account);
    }

    $draft = Post::factory()->for($user)->for($account)->create([
        'cluster_id' => (string) Str::ulid(),
        'status' => PostStatus::Draft,
    ]);

    $this->actingAs($user)
        ->putJson("/api/spaces/{$space->id}/posts/{$draft->id}", [
            'is_draft' => false,
            'at' => now()->addHour()->getTimestampMs(),
        ])
        ->assertUnprocessable()
        ->assertJsonFragment(['message' => "You've hit the Free plan limit of 15 posts this month. Upgrade to create more."]);

    expect($draft->fresh()->status)->toBe(PostStatus::Draft);
});

it('blocks converting a draft sibling of an already-counted cluster because each account costs its own slot', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    // Limit-minus-one counted posts + one already-scheduled sibling fills the pool.
    for ($i = 0; $i < Plan::Free->monthlyPostLimit() - 1; $i++) {
        createPosts($user, $account);
    }

    $cluster = (string) Str::ulid();
    Post::factory()->for($user)->for($account)->create([
        'cluster_id' => $cluster,
        'status' => PostStatus::Scheduled,
    ]);
    $draftSibling = Post::factory()->for($user)->for($account)->create([
        'cluster_id' => $cluster,
        'status' => PostStatus::Draft,
    ]);

    expect(app(PostQuota::class)->postsUsedThisMonth($user))->toBe(Plan::Free->monthlyPostLimit());

    $this->actingAs($user)
        ->putJson("/api/spaces/{$space->id}/posts/{$draftSibling->id}", [
            'is_draft' => false,
            'at' => now()->addHour()->getTimestampMs(),
        ])
        ->assertUnprocessable()
        ->assertJsonFragment(['message' => "You've hit the Free plan limit of 15 posts this month. Upgrade to create more."]);

    expect($draftSibling->fresh()->status)->toBe(PostStatus::Draft);
});

it('allows converting a thread reply at the limit because replies are never counted', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    for ($i = 0; $i < Plan::Free->monthlyPostLimit(); $i++) {
        createPosts($user, $account);
    }

    $parent = Post::factory()->for($user)->for($account)->create([
        'cluster_id' => (string) Str::ulid(),
        'status' => PostStatus::Draft,
    ]);
    $reply = Post::factory()->for($user)->for($account)->create([
        'cluster_id' => $parent->cluster_id,
        'parent_id' => $parent->id,
        'status' => PostStatus::Draft,
        'order' => 1,
    ]);

    $this->actingAs($user)
        ->putJson("/api/spaces/{$space->id}/posts/{$reply->id}", [
            'is_draft' => false,
            'at' => now()->addHour()->getTimestampMs(),
        ])
        ->assertOk();

    expect($reply->fresh()->status)->toBe(PostStatus::Scheduled);
    expect(app(PostQuota::class)->postsUsedThisMonth($user))->toBe(Plan::Free->monthlyPostLimit());
});

it('allows converting a prior-month draft even when this month is capped', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->create();

    for ($i = 0; $i < Plan::Free->monthlyPostLimit(); $i++) {
        createPosts($user, $account);
    }

    $oldDraft = Post::factory()->for($user)->for($account)->create([
        'cluster_id' => (string) Str::ulid(),
        'status' => PostStatus::Draft,
        'created_at' => now()->subMonthNoOverflow(),
    ]);

    $this->actingAs($user)
        ->putJson("/api/spaces/{$space->id}/posts/{$oldDraft->id}", [
            'is_draft' => false,
            'at' => now()->addHour()->getTimestampMs(),
        ])
        ->assertOk();
});

it('lets paid users post past the Free limit', function () {
    $user = User::factory()->create();
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => Plan::Pro->priceId(),
        'quantity' => 1,
    ]);
    $space = Space::factory()->for($user)->create();
    $account = Account::factory()->for($space)->threads()->create();

    for ($i = 0; $i < 25; $i++) {
        createPosts($user, $account);
    }

    $this->actingAs($user)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'paid user can post'],
                ],
            ],
        ])
        ->assertCreated();
});

it("counts every member's posts toward the owner's pool", function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $space = Space::factory()->for($owner)->create();
    $account = Account::factory()->for($space)->create();

    createPosts($owner, $account);
    createPosts($member, $account);

    expect(app(PostQuota::class)->postsUsedThisMonth($owner))->toBe(2);
});

it('sums posts across every space the owner owns', function () {
    $owner = User::factory()->create();
    $spaceA = Space::factory()->for($owner)->create();
    $spaceB = Space::factory()->for($owner)->create();
    $accountA = Account::factory()->for($spaceA)->create();
    $accountB = Account::factory()->for($spaceB)->create();

    createPosts($owner, $accountA);
    createPosts($owner, $accountB);

    expect(app(PostQuota::class)->postsUsedThisMonth($owner))->toBe(2);
});

it('attributes posts to the space owner, not the creator', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $ownerSpace = Space::factory()->for($owner)->create();
    $otherSpace = Space::factory()->for($other)->create();
    $ownerAccount = Account::factory()->for($ownerSpace)->create();
    $otherAccount = Account::factory()->for($otherSpace)->create();

    // The owner authored a post that lives inside another owner's space.
    createPosts($owner, $otherAccount);
    createPosts($owner, $ownerAccount);

    $quota = app(PostQuota::class);
    expect($quota->postsUsedThisMonth($owner))->toBe(1);
    expect($quota->postsUsedThisMonth($other))->toBe(1);
});

it("blocks a member's post once the owner's Free pool is full", function () {
    $owner = User::factory()->create();
    $space = Space::factory()->for($owner)->create();
    $account = Account::factory()->for($space)->threads()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => ['create_posts', 'publish_posts'], 'joined_at' => now()]);

    for ($i = 0; $i < Plan::Free->monthlyPostLimit(); $i++) {
        createPosts($owner, $account);
    }

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'member over the owner limit'],
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonFragment(['message' => "You've hit the Free plan limit of 15 posts this month. Upgrade to create more."]);
});

it("does not cap a Free member posting into a paid owner's space", function () {
    $owner = User::factory()->create();
    $owner->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => Plan::Pro->priceId(),
        'quantity' => 1,
    ]);
    $space = Space::factory()->for($owner)->create();
    $account = Account::factory()->for($space)->threads()->create();
    $member = User::factory()->create(); // member is on the Free plan
    $space->members()->attach($member->id, ['permissions' => ['create_posts', 'publish_posts'], 'joined_at' => now()]);

    for ($i = 0; $i < 25; $i++) {
        createPosts($owner, $account);
    }

    $this->actingAs($member)
        ->postJson("/api/spaces/{$space->id}/posts", [
            'at' => now()->addHour()->getTimestampMs(),
            'is_draft' => false,
            'space_id' => $space->id,
            'items' => [
                [
                    'account_id' => $account->id,
                    'social' => 'threads',
                    'main' => ['content' => 'member posts under a paid owner'],
                ],
            ],
        ])
        ->assertCreated();
});

/**
 * The batched readers exist for the backoffice, which counts a page of owners at
 * once. They join where the single-owner reader uses `whereHas`, so what they
 * have to prove is that the join reproduces it exactly — soft-deleted spaces
 * included, since that filter comes free with the relation and by hand with the join.
 */
it('counts posts per owner exactly as the single-owner reader does', function () {
    $quota = app(PostQuota::class);

    $owner = User::factory()->create();
    $other = User::factory()->create();

    $first = Account::factory()->for(Space::factory()->for($owner))->create();
    $second = Account::factory()->for(Space::factory()->for($owner))->create();
    $theirs = Account::factory()->for(Space::factory()->for($other))->create();

    createPosts($owner, $first, 2);
    createPosts($owner, $second, 3);
    createPosts($owner, $first, 1, status: PostStatus::Draft);
    createPosts($owner, $first, 1, createdAt: now('UTC')->startOfMonth()->subDay()->toDateTimeString());
    createPosts($other, $theirs, 4);

    $batched = $quota->postsUsedThisMonthFor([$owner->id, $other->id]);

    expect($batched[$owner->id])->toBe($quota->postsUsedThisMonth($owner))
        ->and($batched[$owner->id])->toBe(5)
        ->and($batched[$other->id])->toBe($quota->postsUsedThisMonth($other))
        ->and($batched[$other->id])->toBe(4);
});

it('drops a soft-deleted space from both the pooled and the batched count', function () {
    $quota = app(PostQuota::class);

    $owner = User::factory()->create();
    $kept = Account::factory()->for(Space::factory()->for($owner))->create();
    $space = Space::factory()->for($owner)->create();
    $removed = Account::factory()->for($space)->create();

    createPosts($owner, $kept, 2);
    createPosts($owner, $removed, 3);

    $space->delete();

    expect($quota->postsUsedThisMonth($owner))->toBe(2)
        ->and($quota->postsUsedThisMonthFor([$owner->id])[$owner->id])->toBe(2);
});

it('breaks the same count down by space', function () {
    $quota = app(PostQuota::class);

    $owner = User::factory()->create();
    $first = Space::factory()->for($owner)->create();
    $second = Space::factory()->for($owner)->create();

    createPosts($owner, Account::factory()->for($first)->create(), 2);
    createPosts($owner, Account::factory()->for($second)->create(), 3);
    createPosts($owner, Account::factory()->for($second)->create(), 1, status: PostStatus::Draft);

    $bySpace = $quota->postsUsedThisMonthBySpace([$first->id, $second->id]);

    expect($bySpace[$first->id])->toBe(2)
        ->and($bySpace[$second->id])->toBe(3)
        ->and($bySpace->sum())->toBe($quota->postsUsedThisMonth($owner));
});

it('returns nothing for an empty set of owners or spaces', function () {
    $quota = app(PostQuota::class);

    expect($quota->postsUsedThisMonthFor([]))->toBeEmpty()
        ->and($quota->postsUsedThisMonthBySpace([]))->toBeEmpty();
});
