<?php

use App\Enums\OrganizationRole;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use App\Services\AccountParker;
use App\Services\AccountQuota;
use App\Services\PostQuota;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Cashier\Events\WebhookHandled;

/**
 * Free is retired. Accounts that had no subscription when it was withdrawn
 * keep it (the factory default); everyone else needs a paid plan or a gift,
 * and is sent to billing until they have one.
 */
beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
    ]);
});

function retiredFreeSubscription(User $user, array $overrides = []): void
{
    $user->subscriptions()->create(array_merge([
        'type' => 'default',
        'stripe_id' => 'sub_retired_'.$user->id,
        'stripe_status' => 'active',
        'stripe_price' => Plan::Pro->priceId(),
        'quantity' => 1,
    ], $overrides));
}

function retiredFreeWebhook(User $user, string $type): void
{
    Event::dispatch(new WebhookHandled([
        'type' => $type,
        'data' => ['object' => ['id' => 'sub_retired_'.$user->id, 'customer' => $user->stripe_id]],
    ]));
}

it('gives a new signup no plan', function () {
    $this->post('/signup', [
        'name' => 'Test User',
        'email' => 'newcomer@example.com',
        'password' => 'password123',
    ])->assertRedirect('/paywall');

    $user = User::query()->where('email', 'newcomer@example.com')->sole();

    expect($user->hasLegacyFreePlan())->toBeFalse()
        ->and(app(AccountQuota::class)->currentPlan($user))->toBe(Plan::None);
});

it('sends a user with no plan to billing', function () {
    // Trial used: a new owner with the trial still to start is let into the app instead.
    $user = User::factory()->withoutPlan()->trialEnded()->create();
    Space::factory()->for($user)->create();

    // They can look around behind the plan picker they cannot dismiss, but not act.
    $this->actingAs($user)->get('/posts')->assertOk()
        ->assertInertia(fn ($page) => $page->where('plan_picker.required', true));
    $this->actingAs($user)->get('/analytics')->assertOk();
    $this->actingAs($user)->get('/settings/subscription')->assertOk();
    $this->actingAs($user)->postJson('/api/spaces', ['name' => 'Nope'])->assertStatus(402);
});

it('keeps checkout reachable for a user with no plan', function () {
    $user = User::factory()->withoutPlan()->create();
    Space::factory()->for($user)->create();

    $this->actingAs($user)
        ->getJson('/subscription')
        ->assertOk()
        ->assertJsonPath('plan', 'none')
        ->assertJsonPath('max_connectable_accounts', 0)
        ->assertJsonPath('monthly_post_limit', 0);
});

it('refuses API and MCP calls from a user with no plan', function () {
    $user = User::factory()->withoutPlan()->create();
    $space = Space::factory()->for($user)->create();
    $key = $user->ensurePrimaryApiToken()->secret;
    $bearer = ['Authorization' => "Bearer {$key}"];

    $this->withHeaders($bearer)->getJson("/api/spaces/{$space->id}/posts")->assertStatus(402);
    $this->withHeaders($bearer)->getJson('/api/subscription')->assertOk();
    $this->withHeaders($bearer)->getJson('/api/session')->assertOk();
    mcpCall($bearer)->assertStatus(402);
});

it('lets every kind of plan through', function (string $kind) {
    $user = match ($kind) {
        'legacy Free' => User::factory()->create(),
        'gifted' => User::factory()->withoutPlan()->gifted()->create(),
        default => User::factory()->withoutPlan()->create(),
    };

    match ($kind) {
        'paid' => retiredFreeSubscription($user),
        'trialing' => retiredFreeSubscription($user, ['stripe_status' => 'trialing', 'trial_ends_at' => now()->addWeek()]),
        default => null,
    };

    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/posts')->assertOk();
})->with(['legacy Free', 'gifted', 'paid', 'trialing']);

it('lets a member without a plan work in a workspace whose owner has one', function () {
    $owner = User::factory()->withoutPlan()->create();
    retiredFreeSubscription($owner);
    $space = Space::factory()->for($owner)->create();

    $member = User::factory()->withoutPlan()->create();
    $space->organization->allMembers()->attach($member->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk();
});

it('sends a member to billing once their only membership is suspended', function () {
    $owner = User::factory()->withoutPlan()->create();
    $space = Space::factory()->for($owner)->create();

    $member = User::factory()->withoutPlan()->create();
    Space::factory()->for($member)->create();
    $space->organization->allMembers()->attach($member->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);

    $this->actingAs($member)->get('/posts')->assertOk()
        ->assertInertia(fn ($page) => $page->where('plan_picker.required', true));
});

it('allows no accounts and no posts without a plan', function () {
    $user = User::factory()->withoutPlan()->create();

    $quota = app(AccountQuota::class);
    $posts = app(PostQuota::class);

    expect($quota->canConnectAccount($user))->toBeFalse()
        ->and($quota->hasPlanAccess($user))->toBeFalse()
        ->and($posts->canCreatePost($user))->toBeFalse()
        ->and($posts->limitMessage($user))->toBe('Choose a plan to create posts.');
});

it('leaves no plan out of the catalog', function () {
    expect(array_column(Plan::catalog(), 'key'))->toBe(['free', 'pro', 'business', 'scale']);
});

it('forfeits the legacy Free plan when a subscription goes live', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_retired_live']);
    retiredFreeSubscription($user);

    retiredFreeWebhook($user, 'customer.subscription.created');

    expect($user->fresh()->hasLegacyFreePlan())->toBeFalse();
});

it('provisions a personal workspace once when only the live webhook arrives', function () {
    $user = User::factory()->withoutPlan()->create(['stripe_id' => 'cus_retired_workspace']);
    retiredFreeSubscription($user);

    retiredFreeWebhook($user, 'customer.subscription.created');
    retiredFreeWebhook($user, 'customer.subscription.updated');

    $space = $user->spaces()->sole();
    expect($space->name)->toBe('Personal Space')
        ->and($space->organization->user_id)->toBe($user->id)
        ->and($user->organizations()->count())->toBe(1);

    $this->actingAs($user->fresh())->get('/posts')->assertOk();
});

it('keeps the legacy Free plan through a subscription Stripe has not made good on', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_retired_incomplete']);
    retiredFreeSubscription($user, ['stripe_status' => 'incomplete']);

    retiredFreeWebhook($user, 'customer.subscription.created');

    expect($user->fresh()->hasLegacyFreePlan())->toBeTrue()
        ->and($user->spaces()->count())->toBe(0)
        ->and($user->organizations()->count())->toBe(0);
});

it('parks every account once a plan ends without a legacy Free plan', function () {
    $user = User::factory()->withoutPlan()->create(['stripe_id' => 'cus_retired_lapse']);
    $space = Space::factory()->for($user)->create();
    Account::factory()->count(3)->for($space)->create();
    retiredFreeSubscription($user, ['stripe_status' => 'canceled', 'ends_at' => now()->subSecond()]);

    retiredFreeWebhook($user, 'customer.subscription.deleted');

    expect($space->accounts()->where('is_active', true)->count())->toBe(0)
        ->and(app(AccountQuota::class)->currentPlan($user->fresh()))->toBe(Plan::None);
});

it('still lapses a legacy Free owner who never subscribed back to Free', function () {
    $user = User::factory()->create();
    $space = Space::factory()->for($user)->create();
    Account::factory()->count(3)->for($space)->create();

    expect(app(AccountParker::class)->park($user))->toBe(1)
        ->and(app(AccountQuota::class)->currentPlan($user))->toBe(Plan::Free);
});

it('stamps only accounts without a valid subscription when Free is retired', function () {
    $free = User::factory()->withoutPlan()->create();
    $gifted = User::factory()->withoutPlan()->gifted()->create();
    $lapsed = User::factory()->withoutPlan()->create();
    retiredFreeSubscription($lapsed, ['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);

    $paid = User::factory()->withoutPlan()->create();
    retiredFreeSubscription($paid);
    $trialing = User::factory()->withoutPlan()->create();
    retiredFreeSubscription($trialing, ['stripe_status' => 'trialing', 'trial_ends_at' => now()->addWeek()]);
    $pastDue = User::factory()->withoutPlan()->create();
    retiredFreeSubscription($pastDue, ['stripe_status' => 'past_due']);
    $grace = User::factory()->withoutPlan()->create();
    retiredFreeSubscription($grace, ['stripe_status' => 'canceled', 'ends_at' => now()->addWeek()]);

    $migration = require database_path('migrations/2026_10_18_120000_add_legacy_free_plan_at_to_users_table.php');
    $migration->down();
    $migration->up();

    $stamped = DB::table('users')->whereNotNull('legacy_free_plan_at')->pluck('id')->all();

    expect($stamped)->toEqualCanonicalizing([$free->id, $gifted->id, $lapsed->id]);
});

it('asks an owner with no plan to choose one before connecting an account', function () {
    $user = User::factory()->withoutPlan()->create();
    $space = Space::factory()->for($user)->create();

    $this->actingAs($user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/oauth/redirect?social=linkedin')
        ->assertRedirect(route('settings.subscription'))
        ->assertSessionHas('error', 'Choose a plan to connect accounts.');
});

it('keeps billing open for a user with no plan inside a workspace they do not own', function () {
    $owner = User::factory()->withoutPlan()->create();
    $space = Space::factory()->for($owner)->create();

    $member = User::factory()->withoutPlan()->create();
    $space->organization->allMembers()->attach($member->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/settings/subscription')
        ->assertOk();
});
