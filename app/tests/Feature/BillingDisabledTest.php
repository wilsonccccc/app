<?php

use App\Mail\Account\VerifyEmailAddress;
use App\Models\Account;
use App\Models\OrganizationMember;
use App\Models\Space;
use App\Models\User;
use App\Services\AccountQuota;
use App\Services\Billing;
use App\Services\FreeTrial;
use App\Services\PostQuota;
use App\Services\TeamMemberQuota;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

/** An install with no Stripe secret: nobody can pay, so nobody is asked to. */
function withoutBilling(): void
{
    config(['cashier.secret' => null]);
}

/** A user the paywall would stop on an install that bills. */
function planlessUser(): User
{
    $user = User::factory()->withoutPlan()->create();
    Space::factory()->for($user)->create();

    return $user;
}

it('bills only when a stripe secret is set', function (?string $secret, bool $enabled) {
    config(['cashier.secret' => $secret]);

    expect(Billing::enabled())->toBe($enabled);
})->with([
    'a key' => ['sk_test_fake', true],
    'blank' => ['', false],
    'unset' => [null, false],
]);

it('lifts every plan limit when billing is off', function () {
    withoutBilling();
    $user = planlessUser();
    Account::factory()->count(5)->for($user->spaces()->first())->create();

    $accounts = app(AccountQuota::class);

    expect($user->hasUnlimitedPlan())->toBeTrue()
        ->and($user->hasGiftedPlan())->toBeFalse()
        ->and($accounts->mayUseApp($user))->toBeTrue()
        ->and($accounts->maxConnectableAccounts($user))->toBeNull()
        ->and($accounts->canConnectAccount($user))->toBeTrue()
        ->and($accounts->requiresUpgradeToConnect($user))->toBeFalse()
        ->and($accounts->allowsConnectLinks($user))->toBeTrue()
        ->and(app(PostQuota::class)->monthlyLimit($user))->toBeNull()
        ->and(app(PostQuota::class)->canCreatePosts($user, 500))->toBeTrue()
        ->and(app(PostQuota::class)->currentPlanLabel($user))->toBe('Unlimited')
        ->and(app(TeamMemberQuota::class)->memberLimit($user))->toBeNull()
        ->and(app(FreeTrial::class)->eligible($user))->toBeFalse();
});

it('keeps the limits for the same user when billing is on', function () {
    $user = planlessUser();

    expect($user->hasUnlimitedPlan())->toBeFalse()
        ->and(app(AccountQuota::class)->mayUseApp($user))->toBeFalse()
        ->and(app(AccountQuota::class)->maxConnectableAccounts($user))->toBe(0)
        ->and(app(PostQuota::class)->monthlyLimit($user))->toBe(0);
});

it('lets a user with no plan act in the app when billing is off', function () {
    withoutBilling();
    $user = planlessUser();

    $this->actingAs($user)
        ->post('/spaces', ['name' => 'Second workspace'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($user->spaces()->count())->toBe(2);
});

it('shares no billing dialogs when billing is off', function () {
    withoutBilling();

    $this->actingAs(planlessUser())
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('billing_enabled', false)
            ->where('trial_offer', null)
            ->where('plan_picker', null)
            ->where('quota.max_connectable_accounts', null)
            ->where('quota.monthly_post_limit', null));
});

it('shows no trial countdown for a subscription left from when billing was on', function () {
    $user = User::factory()->withoutPlan()->onFreeTrial()->create();
    Space::factory()->for($user)->create();
    withoutBilling();

    $this->actingAs($user)
        ->get('/posts')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plan_picker', null)
            ->where('quota.on_trial', false)
            ->where('quota.trial_ends_at', null));
});

it('shares the billing flag as on when a stripe secret is set', function () {
    $this->actingAs(planlessUser())
        ->get('/posts')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('billing_enabled', true));
});

it('reports unlimited limits on the subscription api when billing is off', function () {
    withoutBilling();

    $this->actingAs(planlessUser())
        ->getJson('/api/subscription')
        ->assertOk()
        ->assertJson([
            'billing_enabled' => false,
            'is_gifted' => false,
            'max_connectable_accounts' => null,
            'monthly_post_limit' => null,
        ]);
});

it('closes the billing routes when billing is off', function (string $method, string $uri) {
    withoutBilling();

    $this->actingAs(planlessUser())->json($method, $uri)->assertNotFound();
})->with([
    'checkout' => ['POST', '/subscription/checkout'],
    'swap' => ['POST', '/subscription/swap'],
    'portal' => ['POST', '/subscription/portal'],
    'cancel' => ['POST', '/subscription/cancel'],
    'resume' => ['POST', '/subscription/resume'],
    'api checkout' => ['POST', '/api/subscription/checkout'],
    'checkout return' => ['GET', '/subscription/complete'],
    'paywall session' => ['POST', '/paywall/session'],
    'paywall trial' => ['POST', '/paywall/trial'],
    'billing page' => ['GET', '/settings/subscription'],
    'stripe webhook' => ['POST', '/stripe/webhook'],
]);

it('reports no trial on the subscription api for a subscription left from when billing was on', function () {
    $user = User::factory()->withoutPlan()->onFreeTrial()->create();
    withoutBilling();

    $this->actingAs($user)
        ->getJson('/api/subscription')
        ->assertOk()
        ->assertJson([
            'billing_enabled' => false,
            'subscribed' => false,
            'plan' => 'none',
            'on_trial' => false,
            'trial_ends_at' => null,
            'past_due' => false,
        ]);
});

it('sends a leftover trialist on from the paywall address rather than to an upgrade', function () {
    $user = User::factory()->withoutPlan()->onFreeTrial()->create();
    Space::factory()->for($user)->create();
    withoutBilling();

    $this->actingAs($user)
        ->withSession(['url.intended' => 'https://zilfu.test/oauth/authorize?client_id=1'])
        ->get('/paywall')
        ->assertRedirect('https://zilfu.test/oauth/authorize?client_id=1');
});

it('asks an unconfirmed user for their email before the app when billing is off', function () {
    Mail::fake();
    withoutBilling();
    $user = User::factory()->withoutPlan()->unverified()->create();
    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/posts')->assertRedirect(route('paywall'));
    $this->actingAs($user)->get('/paywall')->assertRedirect(route('verification.notice'));
    $this->actingAs($user)->getJson('/api/spaces')->assertForbidden();

    Mail::assertQueued(VerifyEmailAddress::class, fn ($mail) => $mail->hasTo($user->email));
});

it('never asks an unconfirmed user who already had access for their email', function (callable $arrange) {
    withoutBilling();
    $user = $arrange();
    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/posts')->assertOk();
})->with([
    'gifted' => [fn () => User::factory()->withoutPlan()->gifted()->unverified()->create()],
    'legacy free plan' => [fn () => User::factory()->unverified()->create()],
    'past customer' => [fn () => User::factory()->withoutPlan()->trialEnded()->unverified()->create()],
]);

it('lets an unconfirmed user in when billing and email verification are both off', function () {
    withoutBilling();
    config(['auth.verify_email' => false]);
    $user = User::factory()->withoutPlan()->unverified()->create();
    Space::factory()->for($user)->create();

    $this->actingAs($user)->get('/posts')->assertOk();
});

it('switches plan-paused accounts back on when the operator asks, with billing off', function () {
    $user = planlessUser();
    $space = $user->spaces()->first();
    $parked = Account::factory()->for($space)->create(['is_active' => false, 'quota_parked_at' => now()->subDay()]);
    $switchedOff = Account::factory()->for($space)->create(['is_active' => false]);

    $this->artisan('accounts:unpark')->assertSuccessful();

    expect($parked->fresh()->is_active)->toBeFalse();

    withoutBilling();
    $this->artisan('accounts:unpark')->assertSuccessful();

    expect($parked->fresh()->is_active)->toBeTrue()
        ->and($parked->fresh()->quota_parked_at)->toBeNull()
        ->and($switchedOff->fresh()->is_active)->toBeFalse();
});

it('lifts team suspensions with billing off and keeps the grandfathering', function () {
    $owner = planlessUser();
    $organization = $owner->currentOrganization();
    $grandfathered = OrganizationMember::factory()->for($organization)->create(['free_plan_grandfathered_at' => now()]);
    $suspended = OrganizationMember::factory()->for($organization)->create(['quota_suspended_at' => now()]);
    withoutBilling();

    $this->artisan('team-memberships:reconcile')->assertSuccessful();

    expect($grandfathered->fresh()->free_plan_grandfathered_at)->not->toBeNull()
        ->and($suspended->fresh()->quota_suspended_at)->toBeNull();
});

it('warns when billing is off while subscriptions are still live', function () {
    User::factory()->withoutPlan()->onFreeTrial()->create();
    User::factory()->withoutPlan()->trialEnded()->create();

    Log::spy();
    $this->artisan('billing:check')->assertSuccessful();
    Log::shouldNotHaveReceived('warning');

    withoutBilling();
    $this->artisan('billing:check')->assertSuccessful();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, '1 subscription(s)'));
});

it('stays quiet when billing is off and nobody is subscribed', function () {
    User::factory()->withoutPlan()->trialEnded()->create();
    withoutBilling();

    Log::spy();
    $this->artisan('billing:check')->assertSuccessful();
    Log::shouldNotHaveReceived('warning');
});

it('schedules the stripe trial check only with billing on, and never the unpark', function () {
    $scheduled = fn (string $command) => collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command, $command));

    expect($scheduled('trials:reconcile')->filtersPass(app()))->toBeTrue()
        ->and($scheduled('accounts:unpark'))->toBeNull()
        ->and($scheduled('billing:check'))->not->toBeNull();

    withoutBilling();

    expect($scheduled('trials:reconcile')->filtersPass(app()))->toBeFalse();
});
