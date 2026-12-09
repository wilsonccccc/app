<?php

use App\Enums\AccountCapability;
use App\Enums\ScopeGrant;
use App\Models\Account;
use App\Services\OAuth\AccountScopes;

beforeEach(function () {
    $this->scopes = app(AccountScopes::class);
});

it('reports an unrecorded scope as unknown, not denied', function () {
    $account = Account::factory()->instagram()->create();

    expect($this->scopes->state($account, 'instagram_business_manage_comments'))
        ->toBe(ScopeGrant::Unknown)
        ->and($this->scopes->lacks($account, AccountCapability::FirstComment))->toBeFalse();
});

it('treats a threads account as unknown forever, since threads reports nothing', function () {
    $account = Account::factory()->threads()->create();

    expect($this->scopes->state($account, 'threads_read_replies'))->toBe(ScopeGrant::Unknown)
        ->and($this->scopes->lacks($account, AccountCapability::Inbox))->toBeFalse();
});

it('reads a scope absent from a complete granted list as denied', function () {
    $account = Account::factory()->instagram()->create();

    $this->scopes->recordGranted($account, ['instagram_business_basic']);

    expect($this->scopes->state($account, 'instagram_business_basic'))->toBe(ScopeGrant::Granted)
        ->and($this->scopes->state($account, 'instagram_business_manage_comments'))->toBe(ScopeGrant::Denied)
        ->and($this->scopes->lacks($account, AccountCapability::FirstComment))->toBeTrue();
});

it('records a refusal without touching the granted list', function () {
    $account = Account::factory()->facebook()->create();

    $this->scopes->recordGranted($account, ['pages_manage_posts', 'pages_manage_engagement']);
    $this->scopes->recordDenied($account, 'pages_manage_engagement');

    // The platform said it was granted and then refused the call — the refusal
    // is the more recent truth, and a revoked grant is a real state.
    expect($this->scopes->state($account, 'pages_manage_engagement'))->toBe(ScopeGrant::Denied)
        ->and($account->fresh()->scope_state['granted'])->toContain('pages_manage_engagement');
});

it('does not write an empty granted list when the check could not run', function () {
    $account = Account::factory()->instagram()->create();

    $this->scopes->recordGranted($account, null);

    // An empty list would read as "everything denied" and flag a healthy account.
    expect($account->fresh()->scope_state)->toBeNull()
        ->and($this->scopes->lacks($account, AccountCapability::FirstComment))->toBeFalse();
});

it('records a page-level withholding alongside the user-level grant', function () {
    $account = Account::factory()->facebook()->create();

    $this->scopes->recordGranted(
        $account,
        ['pages_manage_posts', 'pages_manage_engagement'],
        ['pages_manage_engagement'],
    );

    expect($this->scopes->lacks($account, AccountCapability::FirstComment))->toBeTrue();
});

it('maps a denied scope onto the capability that needs it', function () {
    $account = Account::factory()->instagram()->create();

    $this->scopes->recordCapabilityDenied($account, AccountCapability::FirstComment);

    expect($this->scopes->unavailableCapabilities($account))
        ->toEqualCanonicalizing([AccountCapability::FirstComment, AccountCapability::Inbox]);
});

it('names the inbox to an ordinary customer, now that they can open it', function () {
    // Threads keys the inbox off threads_read_replies. This used to resolve to
    // an empty list for everyone but the app owner.
    $account = Account::factory()->threads()->create();

    $this->scopes->recordCapabilityDenied($account, AccountCapability::Inbox);

    expect($this->scopes->unavailableCapabilities($account))
        ->toEqual([AccountCapability::Inbox]);
});

it('leaves post import out of the list', function () {
    $account = Account::factory()->threads()->create();

    $this->scopes->recordCapabilityDenied($account, AccountCapability::PostImport);

    expect($this->scopes->unavailableCapabilities($account))
        ->not->toContain(AccountCapability::PostImport);
});

it('drops everything on reset, because the token that earned it is gone', function () {
    $account = Account::factory()->instagram()->create();

    $this->scopes->recordCapabilityDenied($account, AccountCapability::FirstComment);
    $this->scopes->reset($account);

    expect($account->fresh()->scope_state)->toBeNull()
        ->and($this->scopes->lacks($account, AccountCapability::FirstComment))->toBeFalse();
});

it('clears a recorded denial when the account reconnects', function () {
    Illuminate\Support\Facades\Http::fake([
        'api.instagram.com/oauth/access_token' => Illuminate\Support\Facades\Http::response([
            'access_token' => 'short',
            'user_id' => 'ig-1',
            'permissions' => 'instagram_business_basic,instagram_business_content_publish,instagram_business_manage_insights,instagram_business_manage_comments',
        ]),
        'graph.instagram.com/access_token*' => Illuminate\Support\Facades\Http::response([
            'access_token' => 'long', 'expires_in' => 5184000,
        ]),
        'graph.instagram.com/v22.0/me*' => Illuminate\Support\Facades\Http::response([
            'id' => 'ig-1', 'username' => 'someone', 'profile_picture_url' => null,
        ]),
    ]);

    $space = App\Models\Space::factory()->create();
    $account = Account::factory()->for($space)->instagram()->create(['sid' => 'ig-1']);

    $this->scopes->recordCapabilityDenied($account, AccountCapability::FirstComment);
    expect($this->scopes->lacks($account->fresh(), AccountCapability::FirstComment))->toBeTrue();

    $state = App\Services\OAuth\OAuthState::encode('instagram', $space->id, $space->user->id);

    $this->actingAs($space->user)->get("/oauth/callback?code=abc&state={$state}");

    // The token that earned the refusal no longer exists, and the fresh connect
    // reported a full grant.
    expect($this->scopes->lacks($account->fresh(), AccountCapability::FirstComment))->toBeFalse()
        ->and($account->fresh()->scope_state['granted'])->toContain('instagram_business_manage_comments');
});

it('exposes unavailable capabilities on the account resource', function () {
    $account = Account::factory()->instagram()->create();

    $this->scopes->recordCapabilityDenied($account, AccountCapability::FirstComment);

    $payload = (new App\Http\Resources\AccountResource($account->fresh()))->toArray(request());

    expect($payload['unavailable_capabilities'])->toContain('first_comment');
});

it('never names post insights in a reconnect prompt', function () {
    $account = Account::factory()->facebook()->create();

    // read_insights is only requested for the app owner while it is in App
    // Review, so every customer Page legitimately lacks it. Naming it would put
    // a badge on every Facebook account in the install — one that reconnecting
    // cannot clear, because the dialog will not offer the permission.
    $this->scopes->recordGranted($account, ['pages_read_engagement']);

    expect($this->scopes->lacks($account->fresh(), AccountCapability::PostInsights))->toBeTrue()
        ->and($this->scopes->unavailableCapabilities($account->fresh()))
        ->not->toContain(AccountCapability::PostInsights);
});
