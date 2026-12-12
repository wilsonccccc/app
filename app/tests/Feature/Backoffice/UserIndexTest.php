<?php

use App\Models\Account;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;

/** Ids of the listed rows, in page order. */
function listedUserIds($page): array
{
    return collect($page->toArray()['props']['users']['data'])->pluck('id')->all();
}

test('users listing returns paginator meta and links', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(21)->create(['name' => 'Paged User']);

    $this->actingAs($admin)->get('/backoffice/users?search=Paged&sort=name')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('users.data', 20)
            ->where('users.meta.total', 21)
            ->where('users.meta.last_page', 2)
            ->where('users.links.next', fn ($url) => str_contains($url, 'search=Paged') && str_contains($url, 'sort=name'))
            ->where('sort', ['key' => 'name', 'direction' => 'desc'])
        );
});

test('users listing sorts by name, counts and activity', function () {
    $admin = User::factory()->admin()->create(['name' => 'Zz Admin', 'last_activity_at' => null]);
    $alice = User::factory()->create(['name' => 'Alice', 'last_activity_at' => now()->subDays(5)]);
    $bob = User::factory()->create(['name' => 'Bob', 'last_activity_at' => now()->subDay()]);
    $carol = User::factory()->create(['name' => 'Carol', 'last_activity_at' => null]);

    $space = Space::factory()->for($bob)->create();
    Account::factory()->for($space)->count(2)->create();
    $account = Account::factory()->for(Space::factory()->for($alice))->create();
    Post::factory()->for($alice)->for($account)->count(3)->create();
    Post::factory()->for($alice)->for($account)->create(['metadata' => ['imported_at' => now()->toISOString()]]);

    $this->actingAs($admin);

    $this->get('/backoffice/users?sort=name&direction=asc')
        ->assertInertia(fn ($page) => expect(listedUserIds($page))->toBe([$alice->id, $bob->id, $carol->id, $admin->id]));

    $this->get('/backoffice/users?sort=accounts&direction=desc')
        ->assertInertia(fn ($page) => $page
            ->where('users.data.0.id', $bob->id)
            ->where('users.data.0.accounts_count', 2));

    $this->get('/backoffice/users?sort=posts&direction=desc')
        ->assertInertia(fn ($page) => $page
            ->where('users.data.0.id', $alice->id)
            ->where('users.data.0.created_posts_count', 3));

    // Unrecorded activity sorts last in both directions. The admin is left out:
    // their own requests stamp their activity.
    $withoutAdmin = fn ($page) => array_values(array_diff(listedUserIds($page), [$admin->id]));
    $this->get('/backoffice/users?sort=last_activity&direction=asc')
        ->assertInertia(fn ($page) => expect($withoutAdmin($page))->toBe([$alice->id, $bob->id, $carol->id]));
    $this->get('/backoffice/users?sort=last_activity&direction=desc')
        ->assertInertia(fn ($page) => expect($withoutAdmin($page))->toBe([$bob->id, $alice->id, $carol->id]));
});

test('users listing filters by plan and connected accounts', function () {
    config(['stripe.prices.pro' => 'price_pro']);
    $admin = User::factory()->admin()->create();
    $pro = User::factory()->create();
    $pro->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.fake()->uuid(),
        'stripe_price' => 'price_pro',
        'stripe_status' => 'active',
    ]);
    $gifted = User::factory()->create(['is_gifted' => true]);
    Account::factory()->for(Space::factory()->for($gifted))->create();

    $this->actingAs($admin);

    $this->get('/backoffice/users?plan=pro')
        ->assertInertia(fn ($page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.id', $pro->id)
            ->where('users.data.0.plan_label', 'Pro')
            ->where('filters.plan', 'pro'));

    $this->get('/backoffice/users?plan=gifted')
        ->assertInertia(fn ($page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.is_gifted', true));

    $this->get('/backoffice/users?accounts=with')
        ->assertInertia(fn ($page) => expect(listedUserIds($page))->toBe([$gifted->id]));

    $this->get('/backoffice/users?accounts=without')
        ->assertInertia(fn ($page) => expect(listedUserIds($page))->not->toContain($gifted->id));
});

test('users listing carries the subscription status beside the plan', function () {
    config(['stripe.prices.pro' => 'price_pro']);
    $admin = User::factory()->admin()->create();
    $subscribe = fn (User $user, string $status, array $extra = []) => $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.fake()->uuid(),
        'stripe_price' => 'price_pro',
        'stripe_status' => $status,
        ...$extra,
    ]);

    $trialing = User::factory()->create(['email' => 'trialing@example.com']);
    $subscribe($trialing, 'trialing', ['trial_ends_at' => now()->addDays(7)]);
    $pastDue = User::factory()->create(['email' => 'pastdue@example.com']);
    $subscribe($pastDue, 'past_due');
    User::factory()->create(['email' => 'nosubscription@example.com']);

    $this->actingAs($admin);

    $this->get('/backoffice/users?search=trialing@example.com')
        ->assertInertia(fn ($page) => $page
            ->where('users.data.0.plan_label', 'Pro')
            ->where('users.data.0.subscription_status', 'trialing'));

    $this->get('/backoffice/users?search=pastdue@example.com')
        ->assertInertia(fn ($page) => $page
            ->where('users.data.0.subscription_status', 'past_due'));

    $this->get('/backoffice/users?search=nosubscription@example.com')
        ->assertInertia(fn ($page) => $page
            ->where('users.data.0.subscription_status', null));
});

test('users listing rejects invalid sort and filter values', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/backoffice/users?sort=password&direction=sideways&plan=platinum&accounts=maybe')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sort', 'direction', 'plan', 'accounts']);
});

test('users listing filters by organization role and counts each tab', function () {
    $admin = User::factory()->admin()->create(['name' => 'Role Admin']);
    $owner = User::factory()->create(['name' => 'Role Owner']);
    $member = User::factory()->create(['name' => 'Role Member']);
    $solo = User::factory()->create(['name' => 'Role Solo']);
    $solo->currentOrganization();
    $owner->currentOrganization()->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    $this->actingAs($admin);

    $this->get('/backoffice/users?search=Role')
        ->assertInertia(fn ($page) => $page
            ->where('counts', ['all' => 4, 'solo' => 2, 'owner' => 1, 'member' => 1]));

    $this->get('/backoffice/users?search=Role&role=owner')
        ->assertInertia(fn ($page) => expect(listedUserIds($page))->toBe([$owner->id]));
    $this->get('/backoffice/users?search=Role&role=member')
        ->assertInertia(fn ($page) => expect(listedUserIds($page))->toBe([$member->id]));
    $this->get('/backoffice/users?search=Role&role=solo&sort=name&direction=asc')
        ->assertInertia(fn ($page) => expect(listedUserIds($page))->toBe([$admin->id, $solo->id]));
});

test('bulk delete removes users but skips yourself and paying users', function () {
    $admin = User::factory()->admin()->create();
    $free = User::factory()->count(2)->create();
    $paying = User::factory()->create();
    $paying->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.fake()->uuid(),
        'stripe_price' => 'price_pro',
        'stripe_status' => 'active',
    ]);

    $this->actingAs($admin)
        ->from('/backoffice/users')
        ->delete('/backoffice/users', ['ids' => [...$free->pluck('id'), $paying->id, $admin->id]])
        ->assertRedirect('/backoffice/users')
        ->assertSessionHas('success', 'Deleted 2 users. Skipped 2 (yourself or on a paid plan).');

    expect(User::query()->whereKey($free->pluck('id'))->exists())->toBeFalse();
    $this->assertDatabaseHas('users', ['id' => $paying->id]);
    $this->assertDatabaseHas('users', ['id' => $admin->id]);
});

test('bulk delete is admin only and validates ids', function () {
    $actor = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($actor)->delete('/backoffice/users', ['ids' => [$target->id]])->assertForbidden();
    $this->assertDatabaseHas('users', ['id' => $target->id]);

    $this->actingAs(User::factory()->admin()->create())
        ->deleteJson('/backoffice/users', ['ids' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ids');
});
