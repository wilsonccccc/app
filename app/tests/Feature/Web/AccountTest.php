<?php

use App\Models\Account;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake(['*' => Http::response(['success' => true])]);
});

it('serves the channel roster into the settings panel', function () {
    $space = Space::factory()->create();
    Account::factory()->count(2)->for($space)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?panel=settings&settings=accounts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('settings_panel.section', 'accounts')
            ->where('settings_panel.props.space.id', $space->id)
            ->has('settings_panel.props.accounts.data', 2)
        );
});

it('leaves the roster off a response that did not ask for the panel', function () {
    $space = Space::factory()->create();
    Account::factory()->for($space)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('settings_panel', null));
});

it('falls back to first space when cookie missing', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->get('/posts?panel=settings&settings=accounts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('settings_panel.props.space.id', $space->id)
        )
        ->assertPlainCookie('space_id', (string) $space->id);
});

it('falls back to personal settings for a read-only member', function () {
    $space = Space::factory()->create();
    $member = User::factory()->create();
    $space->members()->attach($member->id, ['permissions' => [], 'joined_at' => now()]);

    $this->actingAs($member)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts?panel=settings&settings=accounts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('settings_panel.section', 'ai-agents')
            ->missing('settings_panel.props.accounts')
        );
});

it('keeps /accounts pointing at the roster it used to be', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/accounts')
        ->assertRedirect('/posts?panel=settings&settings=accounts');
});

it('carries a failed connect through the redirect to the panel', function () {
    $space = Space::factory()->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->withSession(['oauth_error' => 'Session mismatch.'])
        ->get('/accounts')
        ->assertRedirect('/posts?panel=settings&settings=accounts')
        ->assertSessionHas('oauth_error', 'Session mismatch.');
});

it('shares the id of a disconnected space account', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->create(['disconnected_at' => now()]);

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account_alerts.disconnected', [(string) $account->id])
            ->where('account_alerts.degraded', [])
        );
});

it('shares no alerts when every space account is healthy', function () {
    $space = Space::factory()->create();
    Account::factory()->for($space)->create();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account_alerts.disconnected', [])
            ->where('account_alerts.degraded', [])
        );
});

it('scopes the alerts to the current space', function () {
    $user = User::factory()->create();
    $current = Space::factory()->for($user)->create();
    $other = Space::factory()->for($user)->create();
    Account::factory()->for($other)->create(['disconnected_at' => now()]);

    $this->actingAs($user)
        ->withCookie('space_id', (string) $current->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('account_alerts.disconnected', []));
});

it('shares a lean sidebar account roster scoped to the current space', function () {
    $user = User::factory()->create();
    $current = Space::factory()->for($user)->create();
    $other = Space::factory()->for($user)->create();
    $account = Account::factory()->for($current)->instagram()->create([
        'display_name' => 'Atlas Coffee',
        'handler' => 'atlascoffee',
    ]);
    Account::factory()->for($other)->create(['display_name' => 'Other workspace']);

    $this->actingAs($user)
        ->withCookie('space_id', (string) $current->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('sidebar_accounts', 1)
            ->where('sidebar_accounts.0.id', $account->id)
            ->where('sidebar_accounts.0.display_name', 'Atlas Coffee')
            ->where('sidebar_accounts.0.social', 'instagram')
            ->missing('sidebar_accounts.0.session')
        );
});

it('shares one degraded entry per lost capability', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->instagram()->create();

    app(App\Services\OAuth\AccountScopes::class)
        ->recordCapabilityDenied($account, App\Enums\AccountCapability::FirstComment);

    // Instagram's comment scope backs the inbox too, and the inbox is no longer
    // owner-gated, so an ordinary customer is told about both.
    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('account_alerts.degraded', [
            "{$account->id}:first_comment",
            "{$account->id}:inbox",
        ]));
});

it('leaves a disconnected account out of the degraded list', function () {
    $space = Space::factory()->create();
    $account = Account::factory()->for($space)->instagram()->create();

    app(App\Services\OAuth\AccountScopes::class)
        ->recordCapabilityDenied($account, App\Enums\AccountCapability::FirstComment);

    $account->update(['disconnected_at' => now()]);

    // A dead token is one problem, not two: the reconnect it already demands
    // restores the permission on the way past.
    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('account_alerts.disconnected', [(string) $account->id])
            ->where('account_alerts.degraded', [])
        );
});

it('deletes an account via web and redirects back', function () {
    $account = Account::factory()->create();

    $this->actingAs($account->space->user)
        ->delete("/spaces/{$account->space_id}/accounts/{$account->id}")
        ->assertRedirect();

    $this->assertDatabaseMissing('accounts', ['id' => $account->id]);
});

it('returns 403 when deleting another user account via web', function () {
    $account = Account::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($other)
        ->delete("/spaces/{$account->space_id}/accounts/{$account->id}")
        ->assertForbidden();
});

it('deletes only the target account via web, leaving siblings', function () {
    $space = Space::factory()->create();
    $pages = Account::factory()->count(3)->for($space)->facebook()->create();

    $target = $pages->first();

    $this->actingAs($space->user)
        ->withCookie('space_id', (string) $space->id)
        ->delete("/spaces/{$space->id}/accounts/{$target->id}")
        ->assertRedirect();

    $this->assertDatabaseMissing('accounts', ['id' => $target->id]);

    foreach ($pages->skip(1) as $page) {
        $this->assertDatabaseHas('accounts', ['id' => $page->id]);
    }

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && $request->url() === "https://graph.facebook.com/v22.0/{$target->sid}/subscribed_apps");
});
