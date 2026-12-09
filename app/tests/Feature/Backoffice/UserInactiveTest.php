<?php

use App\Enums\Plan;
use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;

/** A solo, unpaid user who joined and was last seen long before the window. */
function dormantUser(array $attributes = []): User
{
    return User::factory()->create([
        'created_at' => now()->subDays(200),
        'last_activity_at' => now()->subDays(120),
        ...$attributes,
    ]);
}

function postBy(User $user, array $attributes): Post
{
    $space = Space::factory()->for($user)->for($user->currentOrganization())->create();

    return Post::factory()->for($user)->for(Account::factory()->for($space))->create($attributes);
}

test('a solo user quiet for 90 days with an empty queue is inactive', function () {
    $dormant = dormantUser();
    $neverSeen = dormantUser(['last_activity_at' => null]);
    postBy($dormant, ['status' => PostStatus::Published, 'created_at' => now()->subDays(150)]);
    postBy($dormant, ['status' => PostStatus::Draft, 'created_at' => now()->subDays(150)]);

    expect(User::inactive()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$dormant->id, $neverSeen->id])->sort()->values()->all());
});

test('recent use, signup, posting or a queued post keeps a user active', function () {
    dormantUser(['last_activity_at' => now()->subDays(10)]);
    dormantUser(['created_at' => now()->subDays(30), 'last_activity_at' => null]);

    postBy(dormantUser(), ['status' => PostStatus::Draft, 'created_at' => now()->subDays(5)]);

    foreach ([PostStatus::Scheduled, PostStatus::Processing, PostStatus::PendingApproval] as $status) {
        postBy(dormantUser(), ['status' => $status, 'created_at' => now()->subDays(150)]);
    }

    expect(User::inactive()->count())->toBe(0);
});

test('imported posts do not count as posting', function () {
    $dormant = dormantUser();
    postBy($dormant, [
        'status' => PostStatus::Published,
        'created_at' => now()->subDay(),
        'metadata' => ['imported_at' => now()->subDay()->toISOString()],
    ]);

    expect(User::inactive()->pluck('id')->all())->toBe([$dormant->id]);
});

test('admins, gifted users, payers and organization members are never inactive', function () {
    dormantUser(['is_admin' => true]);
    dormantUser(['is_gifted' => true]);

    foreach (['active', 'trialing', 'past_due'] as $status) {
        dormantUser()->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_'.uniqid(),
            'stripe_status' => $status,
            'stripe_price' => Plan::Pro->priceId(),
            'quantity' => 1,
        ]);
    }

    dormantUser()->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'canceled',
        'stripe_price' => Plan::Pro->priceId(),
        'quantity' => 1,
        'ends_at' => now()->addDays(5),
    ]);

    $owner = dormantUser();
    $member = dormantUser();
    $owner->currentOrganization()->allMembers()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    $lapsed = dormantUser();
    $lapsed->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'canceled',
        'stripe_price' => Plan::Pro->priceId(),
        'quantity' => 1,
        'ends_at' => now()->subDays(100),
    ]);

    expect(User::inactive()->pluck('id')->all())->toBe([$lapsed->id]);
});

test('the users listing filters by inactivity', function () {
    $admin = User::factory()->admin()->create();
    $dormant = dormantUser();
    User::factory()->create(['last_activity_at' => now()->subDays(10)]);

    $this->actingAs($admin)
        ->get('/backoffice/users?activity=inactive')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.activity', 'inactive')
            ->has('users.data', 1)
            ->where('users.data.0.id', $dormant->id)
        );

    $this->getJson('/backoffice/users?activity=90')->assertUnprocessable();
});
