<?php

use App\Mail\Workspace\ConnectLinkUsedMail;
use App\Models\Account;
use App\Models\ConnectLink;
use App\Models\Space;
use App\Models\User;
use App\Services\OAuth\OAuthState;
use App\Support\SettingsPanel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Mail::fake();
    Queue::fake();
    Storage::fake('s3');
});

function linkSpace(?User $owner = null): Space
{
    return Space::factory()->for($owner ?? User::factory()->gifted()->create())->create();
}

/**
 * @return array{0: ConnectLink, 1: string}
 */
function mintLink(Space $space): array
{
    return ConnectLink::mint($space, $space->user);
}

function fakeThreadsProfile(string $id = '12345', string $username = 'clientuser'): void
{
    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short-token']),
        'graph.threads.net/access_token*' => Http::response(['access_token' => 'long-token', 'expires_in' => 5184000]),
        'graph.threads.net/v1.0/me*' => Http::response(['id' => $id, 'username' => $username]),
    ]);
}

function stashLinkImport(ConnectLink $link, array $pages): string
{
    $token = 'tok-'.bin2hex(random_bytes(8));

    Cache::put("oauth_import:{$token}", [
        'user_id' => null,
        'link_id' => $link->id,
        'space_id' => $link->space_id,
        'social' => 'facebook',
        'pages' => $pages,
        'redirect_to' => null,
    ], now()->addMinutes(10));

    return $token;
}

function fbPage(string $id): array
{
    return ['id' => $id, 'name' => "Page {$id}", 'access_token' => "tok-{$id}", 'picture' => null, 'expires_in' => 5184000];
}

describe('minting', function () {
    it('returns the url once and revokes the previous link', function () {
        $space = linkSpace();
        [$old] = mintLink($space);

        $response = $this->actingAs($space->user)
            ->postJson("/spaces/{$space->id}/connect-links")
            ->assertCreated()
            ->assertJsonStructure(['id', 'url', 'expires_at']);

        expect($response->json('url'))->toStartWith(url('/connect/'))
            ->and($old->fresh()->revoked_at)->not->toBeNull()
            ->and(ConnectLink::live()->where('space_id', $space->id)->count())->toBe(1);

        $link = ConnectLink::find($response->json('id'));
        expect($link->expires_at->diffInHours(now()->addHours(48)))->toBeLessThan(1);
    });

    it('is refused without a paid plan', function () {
        $space = linkSpace(User::factory()->create());

        $this->actingAs($space->user)
            ->postJson("/spaces/{$space->id}/connect-links")
            ->assertForbidden();
    });

    it('is refused to a member who cannot manage accounts', function () {
        $space = linkSpace();
        $member = User::factory()->create();
        $space->members()->attach($member->id, ['permissions' => ['edit_posts'], 'joined_at' => now()]);

        $this->actingAs($member)
            ->postJson("/spaces/{$space->id}/connect-links")
            ->assertForbidden();
    });

    it('lets the panel copy the live link again, and marks client-held accounts', function () {
        $space = linkSpace();
        $clientAccount = Account::factory()->for($space)->create(['client_connected_at' => now()]);
        Account::factory()->for($space)->create();
        [, $token] = mintLink($space);

        $this->actingAs($space->user)
            ->withUnencryptedCookie('space_id', (string) $space->id)
            ->get(App\Support\SettingsPanel::accounts())
            ->assertInertia(fn ($page) => $page
                ->where('settings_panel.props.connect_links.active.url', route('connect.show', $token))
                ->where('settings_panel.props.client_account_ids', [$clientAccount->id]));

        expect(ConnectLink::first()->getRawOriginal('token'))->not->toBe($token);
    });

    it('does not offer a link whose creator lost access as active', function () {
        $space = linkSpace();
        $member = User::factory()->create();
        $space->members()->attach($member->id, ['permissions' => ['manage_accounts'], 'joined_at' => now()]);
        ConnectLink::mint($space, $member);
        $space->members()->detach($member->id);

        $this->actingAs($space->user)
            ->withUnencryptedCookie('space_id', (string) $space->id)
            ->get(App\Support\SettingsPanel::accounts())
            ->assertInertia(fn ($page) => $page->where('settings_panel.props.connect_links.active', null));
    });

    it('revokes', function () {
        $space = linkSpace();
        [$link] = mintLink($space);

        $this->actingAs($space->user)
            ->deleteJson("/spaces/{$space->id}/connect-links/{$link->id}")
            ->assertNoContent();

        expect($link->fresh()->isLive())->toBeFalse();
    });
});

describe('the client page', function () {
    it('offers the platforms whose keys are set, and hides the URL from referrers', function () {
        disableSocial('youtube');

        $space = linkSpace();
        [, $token] = mintLink($space);

        $this->get("/connect/{$token}")
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn ($page) => $page
                ->component('connect/show')
                ->where('status', 'valid')
                ->where('inviter_name', $space->user->name)
                ->where('socials', ['threads', 'tiktok', 'facebook', 'instagram', 'pinterest', 'linkedin', 'x']));
    });

    it('treats an expired, revoked or unknown token alike', function (string $case) {
        $space = linkSpace();
        [$link, $token] = mintLink($space);

        match ($case) {
            'expired' => $link->update(['expires_at' => now()->subMinute()]),
            'revoked' => $link->revoke(),
            'unknown' => $token = 'nope',
        };

        $this->get("/connect/{$token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('status', 'invalid')->where('inviter_name', null));
    })->with(['expired', 'revoked', 'unknown']);

    it('dies when its creator loses access', function () {
        $space = linkSpace();
        $member = User::factory()->create();
        $space->members()->attach($member->id, ['permissions' => ['manage_accounts'], 'joined_at' => now()]);
        [, $token] = ConnectLink::mint($space, $member);

        $space->members()->detach($member->id);

        $this->get("/connect/{$token}")->assertInertia(fn ($page) => $page->where('status', 'invalid'));
    });

    it('dies when the owner loses their paid plan', function () {
        $space = linkSpace();
        [, $token] = mintLink($space);

        $space->user->forceFill(['is_gifted' => false])->save();

        $this->get("/connect/{$token}")->assertInertia(fn ($page) => $page->where('status', 'invalid'));
    });
});

describe('the provider round trip', function () {
    it('starts with a state bound to the link, not a user', function () {
        $space = linkSpace();
        [$link, $token] = mintLink($space);

        $location = $this->get("/connect/{$token}/threads")
            ->assertRedirectContains('threads.net/oauth/authorize')
            ->headers->get('Location');

        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $state = OAuthState::decode($query['state']);

        expect($state['link_id'])->toBe($link->id)
            ->and($state['user_id'])->toBeNull();
    });

    it('stops at a full workspace with copy for the client', function () {
        $owner = User::factory()->create();
        $owner->subscriptions()->create([
            'type' => 'default', 'stripe_id' => 'sub_'.uniqid(), 'stripe_status' => 'active',
            'stripe_price' => 'price_seat_test', 'quantity' => 1,
        ]);
        $space = linkSpace($owner);
        foreach (['threads', 'x', 'instagram'] as $social) {
            Account::factory()->for($space)->create(['social' => $social]);
        }
        [, $token] = mintLink($space);

        // No Facebook account yet, so this can only be a new one.
        $this->get("/connect/{$token}/facebook")
            ->assertRedirect(route('connect.show', $token))
            ->assertSessionHas('connect_error', fn ($message) => str_contains($message, 'no room'));
    });

    it('lets a client re-share an account the full space already holds', function () {
        fakeThreadsProfile('12345', 'clientuser');
        $owner = User::factory()->create();
        $owner->subscriptions()->create([
            'type' => 'default', 'stripe_id' => 'sub_'.uniqid(), 'stripe_status' => 'active',
            'stripe_price' => 'price_seat_test', 'quantity' => 1,
        ]);
        $space = linkSpace($owner);
        $existing = Account::factory()->for($space)->create([
            'social' => 'threads', 'sid' => '12345', 'disconnected_at' => now(),
        ]);
        foreach (['x', 'instagram'] as $social) {
            Account::factory()->for($space)->create(['social' => $social]);
        }
        [$link, $token] = mintLink($space);

        $this->get("/connect/{$token}/threads")->assertRedirectContains('threads.net');

        $state = OAuthState::encodeForLink('threads', $space->id, $link->id);
        $this->get("/oauth/callback?code=q1&state={$state}")->assertSessionHas('connect_success');

        expect($existing->fresh()->disconnected_at)->toBeNull();
    });

    it('still refuses a brand-new account to a full space after the round trip', function () {
        fakeThreadsProfile('99999', 'newone');
        $owner = User::factory()->create();
        $owner->subscriptions()->create([
            'type' => 'default', 'stripe_id' => 'sub_'.uniqid(), 'stripe_status' => 'active',
            'stripe_price' => 'price_seat_test', 'quantity' => 1,
        ]);
        $space = linkSpace($owner);
        foreach (['threads', 'x', 'instagram'] as $social) {
            Account::factory()->for($space)->create(['social' => $social]);
        }
        [$link] = mintLink($space);
        $state = OAuthState::encodeForLink('threads', $space->id, $link->id);

        $this->get("/oauth/callback?code=q2&state={$state}")
            ->assertSessionHas('connect_error', fn ($message) => str_contains($message, 'no room'));

        expect($space->accounts()->where('sid', '99999')->exists())->toBeFalse();
    });

    it('connects the client\'s account with no login or session, back to their link, and emails the link creator', function () {
        fakeThreadsProfile();
        $space = linkSpace();
        [$link, $token] = mintLink($space);
        $state = OAuthState::encodeForLink('threads', $space->id, $link->id);

        // A fresh browser: the provider handoff may land anywhere.
        $this->get("/oauth/callback?code=c1&state={$state}")
            ->assertRedirect(route('connect.show', $token))
            ->assertSessionHas('connect_success');

        $this->assertGuest();
        expect($space->accounts()->where('sid', '12345')->exists())->toBeTrue();
        Mail::assertQueued(ConnectLinkUsedMail::class, fn ($mail) => $mail->hasTo($space->user->email));
    });

    it('flags the account as held by the client and lists it on their page', function () {
        fakeThreadsProfile();
        $space = linkSpace();
        [$link, $token] = mintLink($space);
        $state = OAuthState::encodeForLink('threads', $space->id, $link->id);

        $this->get("/oauth/callback?code=c6&state={$state}");

        $account = $space->accounts()->where('sid', '12345')->first();
        expect($account->client_connected_at)->not->toBeNull();

        $this->get("/connect/{$token}")
            ->assertInertia(fn ($page) => $page
                ->where('status', 'valid')
                ->has('connected', 1)
                ->where('connected.0.name', 'clientuser')
                ->where('connected.0.social', 'threads'));
    });

    it('clears the client flag once a member reconnects the account themselves', function () {
        fakeThreadsProfile();
        $space = linkSpace();
        $account = Account::factory()->for($space)->create([
            'social' => 'threads', 'sid' => '12345', 'client_connected_at' => now(),
        ]);
        $state = OAuthState::encode('threads', $space->id, $space->user->id, null, null, '12345');

        $this->actingAs($space->user)->get("/oauth/callback?code=c7&state={$state}");

        expect($account->fresh()->client_connected_at)->toBeNull();
    });

    it('refuses a link revoked during the round trip', function () {
        fakeThreadsProfile();
        $space = linkSpace();
        [$link] = mintLink($space);
        $state = OAuthState::encodeForLink('threads', $space->id, $link->id);
        $link->revoke();

        $this->get("/oauth/callback?code=c3&state={$state}")
            ->assertRedirect(route('connect.done'))
            ->assertSessionHas('connect_error');

        expect($space->accounts()->count())->toBe(0);
        Mail::assertNothingQueued();
    });

    it('shows the result, not "expired", when the link died while the client was away', function () {
        $space = linkSpace();
        [$link, $token] = mintLink($space);
        $link->revoke();

        $this->withSession(['connect_success' => 'Account connected successfully.'])
            ->get("/connect/{$token}")
            ->assertInertia(fn ($page) => $page
                ->where('status', 'done')
                ->where('connect_success', 'Account connected successfully.'));
    });

    it('still sends a signed-out member flow to log in', function () {
        $space = linkSpace();
        $state = OAuthState::encode('threads', $space->id, $space->user->id);

        $this->get("/oauth/callback?code=c5&state={$state}")
            ->assertRedirect(route('login'));
    });

    it('sends an unreadable state to settings when signed in, else to the client result page', function () {
        $this->get('/oauth/callback?error=access_denied&state=garbage')
            ->assertRedirect(route('connect.done'))
            ->assertSessionHas('connect_error');

        $this->actingAs(User::factory()->create())
            ->get('/oauth/callback?error=access_denied&state=garbage')
            ->assertRedirect(App\Support\SettingsPanel::accounts())
            ->assertSessionHas('oauth_error');
    });
});

describe('the client page picker', function () {
    it('imports without disconnecting the agency\'s other pages', function () {
        $space = linkSpace();
        $agencyPage = Account::factory()->for($space)->create(['social' => 'facebook', 'sid' => 'agency-page']);
        [$link, $raw] = mintLink($space);
        $token = stashLinkImport($link, [fbPage('client-1'), fbPage('client-2')]);

        $this->get("/oauth/import/{$token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('connect/import')
                ->where('already_imported_sids', [])
                ->where('remaining_quota', null));

        $this->post("/oauth/import/{$token}", ['selected_sids' => ['client-1']])
            ->assertRedirect(route('connect.show', $raw))
            ->assertSessionHas('connect_success');

        expect($agencyPage->fresh()->disconnected_at)->toBeNull()
            ->and($space->accounts()->where('sid', 'client-1')->exists())->toBeTrue()
            ->and($space->accounts()->where('sid', 'client-2')->exists())->toBeFalse();
        Mail::assertQueued(ConnectLinkUsedMail::class);
    });

    it('protects the picker page like the link page', function () {
        $space = linkSpace();
        [$link] = mintLink($space);
        $token = stashLinkImport($link, [fbPage('client-1'), fbPage('client-2')]);

        $this->get("/oauth/import/{$token}")
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('\u0022disabled\u0022:true', false);
    });

    it('treats a signed-in Zilfu user on a client link as the client', function () {
        $space = linkSpace();
        $agencyPage = Account::factory()->for($space)->create(['social' => 'facebook', 'sid' => 'agency-page']);
        [$link] = mintLink($space);
        $token = stashLinkImport($link, [fbPage('client-1')]);

        $this->actingAs(User::factory()->create())
            ->post("/oauth/import/{$token}", ['selected_sids' => ['client-1']])
            ->assertSessionHas('connect_success')
            ->assertSessionMissing('ph_events');

        expect($agencyPage->fresh()->disconnected_at)->toBeNull();
    });

    it('stays retryable when an import fails partway', function () {
        $space = linkSpace();
        [$link] = mintLink($space);
        $token = stashLinkImport($link, [fbPage('client-1')]);

        $this->mock(App\Actions\ImportOAuthPages::class)
            ->shouldReceive('handle')->once()->andThrow(new RuntimeException('s3 down'));

        $this->withoutExceptionHandling();
        expect(fn () => $this->post("/oauth/import/{$token}", ['selected_sids' => ['client-1']]))
            ->toThrow(RuntimeException::class);

        expect(Cache::has("oauth_import_claimed:{$token}"))->toBeFalse()
            ->and(Cache::has("oauth_import:{$token}"))->toBeTrue();
    });

    it('sends a signed-out visitor with an expired picker to the client result page', function () {
        $this->get('/oauth/import/gone')
            ->assertRedirect(route('connect.done'))
            ->assertSessionHas('connect_error');
    });

    it('sends a repeat submit after the import finished to the same place, not to "expired"', function () {
        $space = linkSpace();
        [$link] = mintLink($space);
        $token = stashLinkImport($link, [fbPage('client-1')]);

        $first = $this->post("/oauth/import/{$token}", ['selected_sids' => ['client-1']]);
        $landing = $first->headers->get('Location');

        $this->post("/oauth/import/{$token}", ['selected_sids' => ['client-1']])
            ->assertRedirect($landing)
            ->assertSessionMissing('connect_error');

        Mail::assertQueuedCount(1);
    });

    it('escapes markdown in names the client controls', function () {
        $space = linkSpace();
        $account = Account::factory()->for($space)->create([
            'social' => 'threads',
            'display_name' => '[Reconnect here](https://phish.example)',
        ]);

        $html = (new ConnectLinkUsedMail($space, [$account]))->render();

        expect($html)->not->toContain('href="https://phish.example"')
            ->and($html)->toContain('[Reconnect here](https://phish.example)')
            ->and($html)->toContain('(Threads)');
    });

    it('finishes the import even when the agency email cannot be queued', function () {
        $space = linkSpace();
        [$link] = mintLink($space);
        $token = stashLinkImport($link, [fbPage('client-1')]);
        Mail::shouldReceive('to')->andThrow(new RuntimeException('queue down'));

        $this->post("/oauth/import/{$token}", ['selected_sids' => ['client-1']])
            ->assertSessionHas('connect_success');

        expect($space->accounts()->where('sid', 'client-1')->exists())->toBeTrue();
    });

    it('does not call it imported when everything chosen went elsewhere', function () {
        $space = linkSpace();
        Account::factory()->create(['social' => 'facebook', 'sid' => 'client-1']);
        [$link] = mintLink($space);
        $token = stashLinkImport($link, [fbPage('client-1')]);

        $this->post("/oauth/import/{$token}", ['selected_sids' => ['client-1']])
            ->assertRedirect(route('oauth.import.show', $token))
            ->assertSessionHas('connect_error');
    });

    it('treats a member who previewed their own link as a member once they start a connect', function () {
        $space = linkSpace();
        [, $raw] = mintLink($space);

        $this->actingAs($space->user)
            ->withUnencryptedCookie('space_id', (string) $space->id);

        $this->get(route('connect.show', $raw))->assertOk();
        $this->get('/oauth/redirect?social=threads')->assertRedirect();

        $this->get('/oauth/callback?error=access_denied&state=garbage')
            ->assertRedirect(SettingsPanel::accounts())
            ->assertSessionHas('oauth_error');

        $this->get('/oauth/import/gone')
            ->assertRedirect(SettingsPanel::accounts());
    });

    it('imports once and emails once on a double submit', function () {
        $space = linkSpace();
        [$link] = mintLink($space);
        $token = stashLinkImport($link, [fbPage('client-1')]);
        Cache::add("oauth_import_claimed:{$token}", true, now()->addMinutes(10));

        $this->post("/oauth/import/{$token}", ['selected_sids' => ['client-1']]);

        expect($space->accounts()->count())->toBe(0);
        Mail::assertNothingQueued();
    });

    it('keeps the space\'s internal name off the client\'s picker', function () {
        $space = linkSpace();
        [$link] = mintLink($space);
        $token = stashLinkImport($link, [fbPage('client-1')]);

        $this->get("/oauth/import/{$token}")
            ->assertInertia(fn ($page) => $page->where('space', null));
    });

    it('leaves client-held pages alone when a member imports their own login', function () {
        $space = linkSpace();
        $clientPage = Account::factory()->for($space)->create([
            'social' => 'facebook', 'sid' => 'client-page', 'client_connected_at' => now(),
        ]);
        $token = 'tok-member-3';
        Cache::put("oauth_import:{$token}", [
            'user_id' => $space->user->id, 'space_id' => $space->id, 'social' => 'facebook',
            'pages' => [fbPage('agency-page')], 'redirect_to' => null,
        ], now()->addMinutes(10));

        $this->actingAs($space->user)->post("/oauth/import/{$token}", ['selected_sids' => ['agency-page']]);

        expect($clientPage->fresh()->disconnected_at)->toBeNull();
    });

    it('still disconnects pages a member\'s own login no longer returns', function () {
        $space = linkSpace();
        $gone = Account::factory()->for($space)->create(['social' => 'facebook', 'sid' => 'gone']);
        $token = 'tok-member';
        Cache::put("oauth_import:{$token}", [
            'user_id' => $space->user->id, 'space_id' => $space->id, 'social' => 'facebook',
            'pages' => [fbPage('kept')], 'redirect_to' => null,
        ], now()->addMinutes(10));

        $this->actingAs($space->user)->post("/oauth/import/{$token}", ['selected_sids' => ['kept']]);

        expect($gone->fresh()->disconnected_at)->not->toBeNull();
    });

    it('sends a signed-out visitor holding a member import to log in', function () {
        $space = linkSpace();
        $token = 'tok-member-2';
        Cache::put("oauth_import:{$token}", [
            'user_id' => $space->user->id, 'space_id' => $space->id, 'social' => 'facebook',
            'pages' => [fbPage('p')], 'redirect_to' => null,
        ], now()->addMinutes(10));

        $this->get("/oauth/import/{$token}")->assertRedirect(route('login'));
    });
});
