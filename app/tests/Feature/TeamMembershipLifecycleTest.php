<?php

use App\Enums\OrganizationRole;
use App\Enums\Plan;
use App\Models\OrganizationMember;
use App\Models\SharedReport;
use App\Models\Space;
use App\Models\User;
use App\Services\TeamMembershipManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Laravel\Cashier\Events\WebhookHandled;
use Laravel\Cashier\Subscription;
use Laravel\Passport\Passport;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config([
        'stripe.prices.pro' => 'price_pro_test',
        'stripe.prices.business' => 'price_business_test',
        'stripe.prices.scale' => 'price_scale_test',
    ]);
});

function teamSubscription(User $owner, Plan $plan = Plan::Pro): Subscription
{
    return $owner->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_team_'.$owner->id,
        'stripe_status' => 'active',
        'stripe_price' => $plan->priceId(),
        'quantity' => 1,
    ]);
}

function teamWebhook(User $owner, string $type): void
{
    Event::dispatch(new WebhookHandled([
        'type' => $type,
        'data' => ['object' => ['id' => 'sub_team_'.$owner->id, 'customer' => $owner->stripe_id]],
    ]));
}

function attachGrandfatheredMember(Space $space, User $member): void
{
    $space->organization->allMembers()->attach($member->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now()->subMonth(),
        'free_plan_grandfathered_at' => now(),
    ]);
}

it('keeps rollout members active while their organization remains continuously Free', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachGrandfatheredMember($space, $member);

    expect(app(TeamMembershipManager::class)->suspend($space->user))->toBe(0)
        ->and($space->fresh()->isAccessibleBy($member))->toBeTrue()
        ->and($space->organization->allMembers()->first()->pivot->quota_suspended_at)->toBeNull();
});

it('consumes grandfathering on paid activation and suspends every member after a later lapse', function () {
    $owner = User::factory()->create(['stripe_id' => 'cus_team_lifecycle']);
    $space = Space::factory()->for($owner)->create();
    $manager = User::factory()->create();
    $creator = User::factory()->create();
    attachGrandfatheredMember($space, $manager);
    $space->organization->allMembers()->attach($creator->id, [
        'permissions' => OrganizationRole::Creator->permissionValues(),
        'joined_at' => now(),
        'free_plan_grandfathered_at' => now(),
    ]);

    $subscription = teamSubscription($owner, Plan::Business);
    teamWebhook($owner, 'customer.subscription.updated');

    expect(OrganizationMember::query()->where('organization_id', $space->organization_id)
        ->whereNotNull('free_plan_grandfathered_at')->count())->toBe(0);

    $subscription->update(['stripe_status' => 'canceled', 'ends_at' => now()->subSecond()]);
    teamWebhook($owner, 'customer.subscription.deleted');

    expect($space->fresh()->isAccessibleBy($manager))->toBeFalse()
        ->and($space->fresh()->isAccessibleBy($creator))->toBeFalse()
        ->and($space->organization->members()->count())->toBe(0)
        ->and($space->organization->allMembers()->count())->toBe(2)
        ->and(OrganizationMember::query()->where('organization_id', $space->organization_id)
            ->whereNotNull('quota_suspended_at')->count())->toBe(2);

    $subscription->update(['stripe_status' => 'active', 'ends_at' => null]);
    teamWebhook($owner, 'customer.subscription.created');

    expect($space->fresh()->isAccessibleBy($manager))->toBeTrue()
        ->and($space->fresh()->isAccessibleBy($creator))->toBeTrue()
        ->and($space->fresh()->permissionsFor($manager))->toEqualCanonicalizing(
            OrganizationRole::Manager->permissions()
        )
        ->and($space->fresh()->permissionsFor($creator))->toEqualCanonicalizing(
            OrganizationRole::Creator->permissions()
        );
});

it('reconciles a subscription lapse when its webhook was missed', function () {
    $owner = User::factory()->create(['stripe_id' => 'cus_team_reconcile_lapse']);
    $space = Space::factory()->for($owner)->create();
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, ['joined_at' => now()]);
    $subscription = teamSubscription($owner);

    $subscription->update([
        'stripe_status' => 'canceled',
        'ends_at' => now()->subSecond(),
    ]);

    expect($owner->fresh()->onPaidPlan())->toBeFalse()
        ->and($space->fresh()->isAccessibleBy($member))->toBeTrue();

    $this->artisan('team-memberships:reconcile')
        ->expectsOutput('Reconciled 1 team membership(s).')
        ->assertSuccessful();

    expect($space->fresh()->isAccessibleBy($member))->toBeFalse();

    $this->artisan('team-memberships:reconcile')
        ->expectsOutput('Reconciled 0 team membership(s).')
        ->assertSuccessful();
});

it('reconciles a paid activation when its webhook was missed', function () {
    $owner = User::factory()->create(['stripe_id' => 'cus_team_reconcile_activation']);
    $space = Space::factory()->for($owner)->create();
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, [
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);
    teamSubscription($owner);

    $this->artisan('team-memberships:reconcile')
        ->expectsOutput('Reconciled 1 team membership(s).')
        ->assertSuccessful();

    expect($space->fresh()->isAccessibleBy($member))->toBeTrue()
        ->and($space->organization->allMembers()->firstOrFail()->pivot->quota_suspended_at)->toBeNull();
});

it('schedules team membership reconciliation every minute without overlap', function () {
    $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'team-memberships:reconcile'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('does not consume grandfathering for an abandoned checkout with no paid entitlement', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    attachGrandfatheredMember($space, $member);

    expect(app(TeamMembershipManager::class)->activate($space->user))->toBe(0)
        ->and($space->organization->allMembers()->first()->pivot->free_plan_grandfathered_at)->not->toBeNull()
        ->and($space->fresh()->isAccessibleBy($member))->toBeTrue();
});

it('reloads the owner entitlement while holding the lifecycle lock', function () {
    $owner = User::factory()->gifted()->create();
    $space = Space::factory()->for($owner)->create();
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, ['joined_at' => now()]);

    $staleOwner = $owner->fresh();
    User::query()->whereKey($owner->id)->update(['is_gifted' => false]);

    expect(app(TeamMembershipManager::class)->suspend($staleOwner))->toBe(1)
        ->and($space->fresh()->isAccessibleBy($member))->toBeFalse();
});

it('never restores a member who left or was removed', function () {
    $owner = User::factory()->create(['stripe_id' => 'cus_team_removed']);
    $space = Space::factory()->for($owner)->create();
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, [
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);
    $space->organization->allMembers()->detach($member->id);

    teamSubscription($owner);
    teamWebhook($owner, 'customer.subscription.created');

    expect($space->organization->allMembers()->where('users.id', $member->id)->exists())->toBeFalse();
});

it('keeps the login active and shows a stable no-access page when no other organization is available', function () {
    $space = Space::factory()->create();
    $space->organization->update(['name' => 'Acme Agency']);
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, [
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertRedirect('/access-suspended');

    $this->get('/access-suspended')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('access-suspended')
            ->where('auth.user.email', $member->email)
            ->where('current_space_id', null)
            ->where('organizations.0.name', 'Acme Agency'));

    $this->assertAuthenticatedAs($member);
});

it('continues into another accessible organization instead of showing the no-access page', function () {
    $blocked = Space::factory()->create();
    $available = Space::factory()->create();
    $member = User::factory()->create();

    $blocked->organization->allMembers()->attach($member->id, [
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);
    $available->organization->allMembers()->attach($member->id, [
        'permissions' => OrganizationRole::Creator->permissionValues(),
        'joined_at' => now(),
        'free_plan_grandfathered_at' => now(),
    ]);

    $this->actingAs($member)
        ->withCookie('space_id', (string) $blocked->id)
        ->get('/posts')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('space.id', $available->id)
            ->has('auth.paused_organizations', 1)
            ->where('auth.paused_organizations.0.id', $blocked->organization_id)
            ->where('auth.paused_organizations.0.name', $blocked->organization->name)
            ->where('auth.paused_organizations.0.spaces.0.id', $blocked->id)
            ->where('auth.paused_organizations.0.spaces.0.name', $blocked->name));
});

it('denies a suspended membership through the Sanctum API too', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, [
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);

    Sanctum::actingAs($member);

    $this->getJson("/api/spaces/{$space->id}")->assertForbidden();
    $this->getJson('/api/spaces')->assertOk()->assertJsonCount(0, 'data');
});

it('lets a suspended membership override direct ownership of an organization workspace', function () {
    $organizationOwner = User::factory()->create();
    $member = User::factory()->create();
    $space = Space::factory()->for($member)->create([
        'organization_id' => $organizationOwner->currentOrganization()->id,
    ]);
    Space::factory()->for($member)->create();
    $space->organization->allMembers()->attach($member->id, [
        'permissions' => OrganizationRole::Manager->permissionValues(),
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);

    expect($space->isOwnedBy($member))->toBeTrue()
        ->and($space->fresh()->isAccessibleBy($member))->toBeFalse()
        ->and($space->fresh()->permissionsFor($member))->toBe([])
        ->and($space->fresh()->roleFor($member))->toBeNull()
        ->and($member->accessibleSpaces()->whereKey($space->id)->exists())->toBeFalse()
        ->and(Gate::forUser($member)->allows('create', [SharedReport::class, $space]))->toBeFalse();

    $report = SharedReport::factory()->for($space)->create();

    expect(Gate::forUser($member)->allows('update', $report))->toBeFalse()
        ->and(Gate::forUser($member)->allows('delete', $report))->toBeFalse();

    Sanctum::actingAs($member);

    $this->getJson("/api/spaces/{$space->id}")->assertForbidden();
    $this->deleteJson("/api/spaces/{$space->id}")->assertForbidden();
});

it('excludes a suspended organization from OAuth-authenticated MCP tools', function () {
    $space = Space::factory()->create(['name' => 'Suspended OAuth Space']);
    $member = User::factory()->create();
    $space->organization->allMembers()->attach($member->id, [
        'joined_at' => now(),
        'quota_suspended_at' => now(),
    ]);

    Passport::actingAs($member, ['mcp:use']);

    $response = $this->postJson('/mcp/social-media', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'list-spaces-tool', 'arguments' => []],
    ])->assertOk();

    $payload = json_decode($response->json('result.content.0.text') ?? '{}', true);

    expect($payload['data'] ?? null)->toBe([])
        ->and($response->getContent())->not->toContain('Suspended OAuth Space');
});
