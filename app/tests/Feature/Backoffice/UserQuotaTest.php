<?php

use App\Enums\PostStatus;
use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The users listing carries each row's plan pools — what the organizations list
 * used to, since an organization is its owner's pool (one organization per
 * owner). These hold the pool math to what the caps enforce.
 */
function ownerSpace(User $owner): Space
{
    return Space::factory()->for($owner)->for($owner->currentOrganization())->create();
}

test('users listing carries each owner pool', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create(['email' => 'pool@example.com']);
    $space = ownerSpace($owner);

    Account::factory()->count(2)->for($space)->create();
    Post::factory()->count(3)->for($owner)->for(Account::factory()->for($space))->create(['status' => PostStatus::Scheduled]);

    $this->actingAs($admin)
        ->get('/backoffice/users?search=pool@example.com')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('users.data', 1, fn ($row) => $row
                ->where('id', $owner->id)
                ->where('plan_label', 'Free')
                ->where('accounts_count', 3)
                ->where('max_connectable_accounts', 2)
                ->where('posts_used_this_month', 3)
                ->where('monthly_post_limit', 15)
                ->etc()
            )
        );
});

test('users search matches the organization name', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $owner->currentOrganization()->forceFill(['name' => 'Acme Agency'])->save();
    User::factory()->create()->currentOrganization()->forceFill(['name' => 'Other Group'])->save();

    $this->actingAs($admin)
        ->get('/backoffice/users?search=Acme')
        ->assertInertia(fn ($page) => $page->has('users.data', 1)->where('users.data.0.id', $owner->id));
});

test('the monthly pool counts posts exactly as the cap does', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create(['email' => 'cap@example.com']);
    $account = Account::factory()->for(ownerSpace($owner))->create();

    $counted = Post::factory()->for($owner)->for($account)->create(['status' => PostStatus::Scheduled]);

    // Drafts are free until they are submitted.
    Post::factory()->for($owner)->for($account)->create(['status' => PostStatus::Draft]);

    // Thread replies ride on the root their parent already paid for.
    Post::factory()->for($owner)->for($account)->create([
        'status' => PostStatus::Scheduled,
        'parent_id' => $counted->id,
        'cluster_id' => $counted->cluster_id,
    ]);

    // Posts pulled in from the platform for analytics were never published here.
    Post::factory()->for($owner)->for($account)->create([
        'status' => PostStatus::Published,
        'metadata' => ['imported_at' => now()->toIso8601String()],
    ]);

    // Last month's pool has already reset.
    Post::factory()->for($owner)->for($account)->create([
        'status' => PostStatus::Published,
        'created_at' => now('UTC')->startOfMonth()->subDay(),
    ]);

    $this->actingAs($admin)
        ->get('/backoffice/users?search=cap@example.com')
        ->assertInertia(fn ($page) => $page->where('users.data.0.posts_used_this_month', 1));
});

test('a gifted user reads as uncapped', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create(['email' => 'gift@example.com', 'is_gifted' => true]);
    Account::factory()->for(ownerSpace($owner))->create();

    $this->actingAs($admin)
        ->get('/backoffice/users?search=gift@example.com')
        ->assertInertia(fn ($page) => $page
            ->where('users.data.0.is_gifted', true)
            ->where('users.data.0.max_connectable_accounts', null)
            ->where('users.data.0.monthly_post_limit', null)
        );
});

test('users listing counts the pools for the whole page without an N+1', function () {
    $admin = User::factory()->admin()->create();

    foreach (range(1, 6) as $ignored) {
        Account::factory()->for(ownerSpace(User::factory()->create()))->create();
    }

    DB::enableQueryLog();

    $this->actingAs($admin)->get('/backoffice/users')->assertOk();

    $queries = collect(DB::getQueryLog())->pluck('query');

    // One grouped count for the monthly pool, however many rows there are.
    expect($queries->filter(fn ($query) => str_contains($query, 'group by'))->count())->toBe(1)
        // The plan behind it is one eager load for the page, plus the one the
        // sidebar's own quota prop makes for the admin looking at it.
        ->and($queries->filter(fn ($query) => str_contains($query, 'from "subscriptions"'))->count())->toBe(2);
});

test('plan filters match the displayed plan', function (string $filter) {
    config(['stripe.prices.pro' => 'price_pro', 'stripe.prices.business' => 'price_business', 'stripe.prices.scale' => 'price_scale']);
    $admin = User::factory()->admin()->create(['legacy_free_plan_at' => null, 'email' => 'admin@other.test']);
    $expected = [];

    $cases = [
        ['free', null, 'active', null, null, false],
        ['gifted', null, 'active', null, null, true],
        ['gifted', 'price_pro', 'active', null, null, true],
        ['pro', 'price_pro', 'active', null, null, false],
        ['business', 'price_business', 'trialing', now()->addDays(7), null, false],
        ['scale', 'price_scale', 'canceled', null, now()->addDays(7), false],
        ['free', 'price_pro', 'canceled', null, now()->subDay(), false],
        ['free', 'price_pro', 'incomplete', null, null, false],
        ['free', 'price_pro', 'unpaid', null, null, false],
        ['free', 'price_unknown', 'active', null, null, false],
        ['none', null, 'active', null, null, false],
        ['none', 'price_pro', 'canceled', null, now()->subDay(), false],
    ];

    foreach ($cases as [$label, $price, $status, $trial, $ends, $gifted]) {
        $user = User::factory()->create([
            'email' => fake()->unique()->userName().'@plan.test',
            'is_gifted' => $gifted,
            'legacy_free_plan_at' => $label === 'none' ? null : now(),
        ]);
        if ($price !== null) {
            $user->subscriptions()->create([
                'type' => 'default',
                'stripe_id' => 'sub_'.fake()->uuid(),
                'stripe_price' => $price,
                'stripe_status' => $status,
                'trial_ends_at' => $trial,
                'ends_at' => $ends,
            ]);
        }
        if ($label === $filter) {
            $expected[] = $user->id;
        }
    }

    $this->actingAs($admin)->get('/backoffice/users?search=plan.test&plan='.$filter)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.plan', $filter)
            ->has('plans', 6)
            ->where('users.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect($expected)->sort()->values()->all())
        );
})->with(['free', 'none', 'pro', 'business', 'scale', 'gifted']);

test('plan filtering uses the latest default subscription', function () {
    config(['stripe.prices.pro' => 'price_pro', 'stripe.prices.business' => 'price_business']);
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create(['email' => 'latest@example.com']);
    foreach ([['default', 'price_pro', now()->subDays(2)], ['default', 'price_business', now()->subDay()], ['other', 'price_pro', now()]] as [$type, $price, $created]) {
        $user->subscriptions()->create([
            'type' => $type,
            'stripe_id' => 'sub_'.fake()->uuid(),
            'stripe_price' => $price,
            'stripe_status' => 'active',
            'created_at' => $created,
        ]);
    }

    $this->actingAs($admin)->get('/backoffice/users?search=latest@example.com&plan=pro')
        ->assertInertia(fn ($page) => $page->has('users.data', 0));
    $this->get('/backoffice/users?search=latest@example.com&plan=business')
        ->assertInertia(fn ($page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.plan_label', 'Business'));
});

test('the old organizations list redirects to users', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/backoffice/organizations')
        ->assertRedirect('/backoffice/users');

    $this->actingAs(User::factory()->create())
        ->get('/backoffice/organizations')
        ->assertForbidden();
});
