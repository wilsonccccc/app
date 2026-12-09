<?php

namespace App\Http\Controllers\OAuth;

use App\Actions\CaptureProductEvent;
use App\Actions\ImportOAuthPages;
use App\Enums\Plan;
use App\Enums\SpacePermission;
use App\Enums\WebhookEvent;
use App\Exceptions\OAuthConnectRefusedException;
use App\Exceptions\OAuthNoPagesGrantedException;
use App\Exceptions\OAuthScopeDeniedException;
use App\Http\Controllers\Controller;
use App\Jobs\SubscribeInstagramWebhooks;
use App\Models\Account;
use App\Models\ConnectLink;
use App\Models\Space;
use App\Services\AccountQuota;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\AvatarUploader;
use App\Services\OAuth\AccountScopes;
use App\Services\OAuth\ConnectContext;
use App\Services\OAuth\OAuthManager;
use App\Services\OAuth\OAuthState;
use App\Services\WebhookDispatcher;
use App\Support\SettingsPanel;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OAuthController extends Controller
{
    public function redirect(Request $request, OAuthManager $manager, AccountQuota $quota): RedirectResponse
    {
        /**
         * redirect_to is bounded because it rides inside the encrypted state,
         * and X rejects a `state` over 500 characters with an error page of
         * its own. A reconnect already spends part of that budget on the sid,
         * which leaves room for a path of this length — comfortably more than
         * the in-app routes that are ever handed to this endpoint.
         */
        $request->validate([
            'social' => 'required|string|in:'.implode(',', $manager->supported()),
            'redirect_to' => 'nullable|string|max:64',
            'reconnect' => 'nullable|integer',
        ]);

        $user = $request->user();
        $space = $request->attributes->get('space');
        $social = $request->input('social');

        if (! $space->hasPermission($user, SpacePermission::ManageAccounts)) {
            $this->recordConnectFailure($social, 'redirect', 'no_permission');

            return redirect()->route('posts')
                ->with('error', 'You do not have permission to connect accounts in this workspace.');
        }

        /**
         * A reconnect targets one specific account, but the provider will
         * authorize whoever is logged in over there. Carrying the expected
         * sid through the state lets the callback catch the mismatch instead
         * of silently connecting a different profile while the flagged
         * account stays broken. A stale or foreign id downgrades to a plain
         * connect rather than blocking.
         */
        $reconnectSid = $request->filled('reconnect')
            ? $space->accounts()
                ->where('social', $social)
                ->find($request->integer('reconnect'))
                ?->sid
            : null;

        /**
         * A registered driver may be unavailable for new connections while an
         * existing account may still reconnect. Resolve the target first so a
         * stale or foreign account id cannot open a new connection.
         */
        $canConnect = $reconnectSid === null
            ? $manager->connectableBy($user, $social)
            : $manager->reconnectableBy($user, $social);

        if (! $canConnect) {
            $this->recordConnectFailure($social, 'redirect', 'not_enabled');

            return redirect()->to(SettingsPanel::accounts())
                ->with('oauth_error', $this->platformName($social).' is not available yet.');
        }

        $quotaUser = $space->isOwnedBy($user) ? $user : $space->user;
        $isOwnerActing = $quotaUser->is($user);

        /**
         * Resolved before the quota gate on purpose: a reconnect reuses the
         * existing row, so it takes no new plan slot. Since disconnected
         * accounts keep counting toward the limit, gating it would strand a
         * user at capacity with a dead account they cannot repair and no way
         * out but upgrading. Only genuinely new connections have to clear it.
         */
        if ($reconnectSid === null && $quota->requiresUpgradeToConnect($quotaUser)) {
            $plan = $quota->currentPlan($quotaUser);
            $limit = $plan->isPaid()
                ? "the {$plan->label()} plan limit of {$plan->accountLimit()} connected accounts"
                : "the free limit of {$plan->accountLimit()} connected accounts";

            /**
             * Split by who is acting: the space runs on the owner's plan, so a
             * member asking for capacity is asking the owner to spend it.
             */
            $message = match (true) {
                $plan === Plan::None && $isOwnerActing => 'Choose a plan to connect accounts.',
                $plan === Plan::None => 'The workspace owner has no plan. Ask them to choose one to connect accounts.',
                $isOwnerActing => "You've reached {$limit}. Upgrade to connect more.",
                default => "The workspace owner has reached {$limit}. Ask them to upgrade to connect more.",
            };

            $this->recordConnectFailure($social, 'redirect', 'quota_exceeded');

            return redirect()->route('settings.subscription')->with('error', $message);
        }

        $state = OAuthState::encode($social, $space->id, $user->id, $request->input('redirect_to'), null, $reconnectSid);

        $url = $manager->driver($social)->getAuthUrl($state);

        return redirect()->away($url);
    }

    public function callback(Request $request, OAuthManager $manager, AvatarUploader $avatarUploader, AccountQuota $quota, CaptureProductEvent $events): RedirectResponse
    {
        /**
         * Cast rather than default: a provider that refuses the authorize
         * request bounces back with `state` empty or absent, and
         * ConvertEmptyStringsToNull turns the empty one into null — which
         * used to reach decode()'s string parameter and 500 the callback.
         */
        $rawState = (string) $request->input('state');

        try {
            $stateData = OAuthState::decode($rawState);
        } catch (\InvalidArgumentException) {
            $this->recordConnectFailure(null, 'callback', 'invalid_state', [
                'error' => $request->input('error'),
                'error_description' => $request->input('error_description'),
            ]);

            /**
             * A state we cannot read alongside a provider error is a refused
             * authorization, not a tampered request; saying "invalid state"
             * there sends people hunting for a problem on our side.
             */
            $message = $request->filled('error')
                ? 'Connection was cancelled or not authorized.'
                : 'Invalid OAuth state.';

            /**
             * Nobody to attribute it to: a signed-in visitor is taken for a
             * member, anyone else for a client, whose provider handoff may
             * have landed in a browser with no session at all.
             */
            return $request->user() !== null
                ? redirect()->to(SettingsPanel::accounts())->with('oauth_error', $message)
                : redirect()->route('connect.done')->with('connect_error', $message);
        }

        $stateData['state'] = $rawState;

        $social = $stateData['social'];

        $context = $this->resolveContext($request, $stateData);

        if ($context instanceof RedirectResponse) {
            return $context;
        }

        $space = $context->space;

        /**
         * Same carve-out as the redirect: reconnecting an account the space
         * already holds reuses its row, so capacity is irrelevant. The sid is
         * only trusted when it still matches a live account here, and
         * reconnectMismatch() below rejects the flow if the provider ends up
         * authorizing a different profile — so this cannot smuggle in a new
         * account over the limit.
         */
        $isReconnect = $stateData['reconnect_sid'] !== null && $space->accounts()
            ->where('social', $social)
            ->where('sid', $stateData['reconnect_sid'])
            ->exists();

        /**
         * Check again at callback time because the rollout can change during
         * the provider round trip, and the reconnect target may be removed.
         */
        $canConnect = $isReconnect
            ? $manager->reconnectableBy($context->gateUser(), $social)
            : $manager->connectableBy($context->gateUser(), $social);

        if (! $canConnect) {
            $this->recordConnectFailure($social, 'callback', 'not_enabled');

            return $context->fail($this->platformName($social).' is not available yet.');
        }

        $quotaUser = $space->user;

        /**
         * A client on a general link carries no reconnect target, yet is often
         * re-sharing an account the space already holds — which takes no new
         * slot. Their gate waits until the provider says which account it is
         * (guestOverQuota below); a member's stays here, before the code is
         * spent, so it remains retryable.
         */
        $guestOverQuota = fn (string $sid): bool => $context->isGuest()
            && ! $isReconnect
            && ! $space->accounts()->where('social', $social)->where('sid', $sid)->exists()
            && $quota->requiresUpgradeToConnect($quotaUser);

        if (! $isReconnect && ! $context->isGuest() && $quota->requiresUpgradeToConnect($quotaUser)) {
            $this->recordConnectFailure($social, 'callback', 'quota_exceeded');

            /**
             * Capacity ran out while the user was away at the provider, so the
             * redirect gate's message has to be given again on the way back,
             * split by acting role exactly like the redirect's. The person
             * coming back is usually the owner, and the third-person copy on
             * its own told them to go and ask themselves.
             */
            $isOwnerActing = $quotaUser->is($context->member);

            $message = $isOwnerActing
                ? 'Workspace is at capacity. Upgrade to connect more.'
                : 'Workspace is at capacity. Ask the owner to upgrade to connect more.';

            return $context->fail($message);
        }

        if (! $request->filled('code')) {
            $this->recordConnectFailure($social, 'callback', 'cancelled', [
                'error' => $request->input('error'),
                'error_reason' => $request->input('error_reason'),
                'error_description' => $request->input('error_description'),
            ]);

            return $context->fail('Connection was cancelled or not authorized.');
        }

        /**
         * An authorization code may be spent once. A callback URL that gets
         * requested a second time — the back button, or a mobile browser
         * restoring its last navigation — would otherwise replay the whole
         * exchange, and the provider answers a code it already redeemed with
         * invalid_grant: a red "failed to connect" painted over an account
         * that connected perfectly well on the first pass.
         *
         * The guard sits here and not at the top of the method so that every
         * check above it stays retryable — an unreadable state, a session
         * mismatch, a missing permission, a full workspace, a cancelled
         * authorization: none of them has spent the code yet. Past this line
         * the code is gone whatever happens next, so a retry has to start
         * again from /oauth/redirect.
         */
        $spentCode = 'oauth_code:'.hash('sha256', $social.':'.$request->input('code', ''));

        if (! Cache::add($spentCode, true, now()->addMinutes(10))) {
            $this->recordConnectFailure($social, 'callback', 'code_replayed');

            /**
             * No flash in either direction: the first pass may have connected
             * the account or refused it, and this request cannot tell which.
             * The accounts list shows whichever it was.
             */
            return $context->landing();
        }

        try {
            $driver = $manager->driver($social);
            $tokens = $driver->exchange($request->input('code', ''), $stateData);
            $profile = $driver->getUserProfile($tokens['access_token']);
        } catch (OAuthScopeDeniedException $e) {
            $this->recordConnectFailure($social, 'callback', 'scope_denied', [
                'missing' => $e->missingScopes,
            ]);

            return $context->fail($this->scopeDenialMessage($social, $e->missingScopes));
        } catch (OAuthConnectRefusedException $e) {
            /**
             * The driver refused for a reason the person who started the
             * connect can act on and worded it for them, so it is shown
             * verbatim. Without this branch the catch-all below replaces it
             * with "Failed to connect account." — which is what a Google
             * account with no YouTube channel, the likeliest failure on that
             * flow, used to get.
             */
            $this->recordConnectFailure($social, 'callback', 'driver_refused');

            return $context->fail($e->getMessage());
        } catch (OAuthNoPagesGrantedException) {
            $this->recordConnectFailure($social, 'callback', 'no_pages_granted');

            $platform = $this->platformName($social);

            return $context->fail([
                'title' => "No {$platform} Pages were shared with Zilfu.",
                'description' => "Reconnect and tick every {$platform} Page you want to manage.",
            ]);
        } catch (\Throwable $e) {
            $response = $e instanceof RequestException ? $e->response->body() : null;

            Log::error('OAuth callback failed', [
                'social' => $social,
                'message' => $e->getMessage(),
                'response' => $response,
            ]);

            \Sentry\withScope(function (\Sentry\State\Scope $scope) use ($e, $social, $response): void {
                $scope->setTag('oauth.social', $social);
                $scope->setContext('oauth', [
                    'social' => $social,
                    'response' => $response,
                ]);

                \Sentry\captureException($e);
            });

            return $context->fail('Failed to connect account.');
        }

        if (isset($tokens['pages'])) {
            $authorizedSids = collect($tokens['pages'])->pluck('id')->all();

            if ($reboundSid = $this->rebindLinkedInPersonForAppMigration($space, $social, $stateData, $tokens['pages'])) {
                /**
                 * The row now carries the new app-scoped person id. Treat that
                 * id as the reconnect target for the normal mismatch guard and
                 * for the import screen that follows when organizations were
                 * returned alongside the member profile.
                 */
                $stateData['reconnect_sid'] = $reboundSid;
            }

            if ($mismatch = $this->reconnectMismatch($context, $social, $stateData, $authorizedSids)) {
                return $mismatch;
            }

            $onlySid = count($tokens['pages']) === 1 ? $tokens['pages'][0]['id'] : null;

            if ($onlySid !== null) {
                if ($guestOverQuota($onlySid)) {
                    $this->recordConnectFailure($social, 'callback', 'quota_exceeded');

                    return $context->fail(ConnectLinkController::fullMessage($space));
                }

                if (Account::isConnectedElsewhere($onlySid, $social, $space->id)) {
                    $this->recordConnectFailure($social, 'callback', 'connected_elsewhere');

                    return $context->fail('This account is already connected to another workspace. Disconnect it there before connecting it here.');
                }

                $imported = app(ImportOAuthPages::class)->handle($request, $context, $social, $tokens['pages'], [$onlySid]);

                ConnectLinkController::notifyUse($context, $imported);

                return $context->succeed('Account connected successfully.', $stateData['redirect_to'] ?? null, $imported);
            }

            $importToken = Str::random(40);

            Cache::put("oauth_import:{$importToken}", [
                'user_id' => $context->member?->id,
                'link_id' => $context->link?->id,
                'space_id' => $space->id,
                'social' => $social,
                'pages' => $tokens['pages'],
                'redirect_to' => $stateData['redirect_to'] ?? null,
            ], now()->addMinutes(10));

            return redirect()->route('oauth.import.show', $importToken);
        }

        if ($mismatch = $this->reconnectMismatch($context, $social, $stateData, [$profile['id']], $profile['username'])) {
            return $mismatch;
        }

        if ($guestOverQuota($profile['id'])) {
            $this->recordConnectFailure($social, 'callback', 'quota_exceeded');

            return $context->fail(ConnectLinkController::fullMessage($space));
        }

        if (Account::isConnectedElsewhere($profile['id'], $social, $space->id)) {
            $this->recordConnectFailure($social, 'callback', 'connected_elsewhere');

            return $context->fail('This account is already connected to another workspace. Disconnect it there before connecting it here.');
        }

        $avatar = $avatarUploader->upload($profile['avatar_url']);

        $hadAccounts = $space->user->accounts()->exists();

        $accountValues = [
            /**
             * The handle is the fallback, not the source: a YouTube channel
             * that never claimed one hands back its raw channel id as the
             * handle, and naming the account UCxxxxxxxx… in the roster, the
             * picker and every refusal message is no way to show it.
             */
            'display_name' => $profile['display_name'] ?? $profile['username'],
            'handler' => $profile['username'],
            'avatar' => $avatar,
            'session' => json_encode(array_filter([
                'access_token' => $tokens['access_token'],
                'expires_at' => now()->addSeconds($tokens['expires_in'])->toIso8601String(),
                'refresh_token' => $tokens['refresh_token'] ?? null,
            ])),
            'is_active' => true,
            'disconnected_at' => null,
            // Whoever just authorized holds the login from now on.
            'client_connected_at' => $context->isGuest() ? now() : null,
        ];

        if ($manager->reconnectOnly($social)) {
            $account = DB::transaction(function () use ($space, $social, $stateData, $profile, $accountValues): ?Account {
                $account = $space->accounts()
                    ->where('social', $social)
                    ->where('sid', $stateData['reconnect_sid'])
                    ->lockForUpdate()
                    ->first();

                if (! $account || $account->sid !== $profile['id']) {
                    return null;
                }

                $account->update($accountValues);

                return $account;
            });

            if ($account === null) {
                $this->recordConnectFailure($social, 'callback', 'not_enabled');

                return $context->fail($this->platformName($social).' is not available yet.');
            }
        } else {
            $account = $space->accounts()->updateOrCreate(
                ['sid' => $profile['id'], 'social' => $social],
                $accountValues,
            );
        }

        /**
         * Every recorded metric failure was caused by the token this connect
         * just replaced, so none of them can still be true.
         */
        app(MetricHealthRecorder::class)->reset($account);

        /**
         * Same reasoning for scope refusals — then record what this token was
         * actually granted. Platforms that report nothing (Threads) leave the
         * account Unknown, which is the honest state and reads as "let them
         * try" everywhere downstream.
         */
        $scopes = app(AccountScopes::class);
        $scopes->reset($account);
        $scopes->recordGranted($account, $tokens['granted_scopes'] ?? null);

        if ($account->social === 'instagram') {
            SubscribeInstagramWebhooks::dispatch($account);
        }

        app(WebhookDispatcher::class)->dispatch(WebhookEvent::AccountConnected, $space, [
            'account_id' => $account->id,
            'social' => $account->social,
            'display_name' => $account->display_name,
        ]);

        if (! $context->isGuest()) {
            $events->handle($request, 'account_connected', [
                'social' => $account->social,
                'first' => ! $hadAccounts && $account->wasRecentlyCreated,
            ]);
        }

        ConnectLinkController::notifyUse($context, [$account]);

        return $context->succeed('Account connected successfully.', $stateData['redirect_to'] ?? null, [$account]);
    }

    /**
     * Establish who this callback is for, or the response that refuses it.
     *
     * A member flow needs the session that started it — the callback sits
     * outside the auth middleware so a client with no login can reach it, so
     * the member half sends a signed-out visitor to log in itself. A link flow
     * needs the link to still be usable and to belong to the state's space.
     *
     * @param  array{social: string, space_id: int, user_id: int|null, link_id: int|null}  $stateData
     */
    private function resolveContext(Request $request, array $stateData): ConnectContext|RedirectResponse
    {
        $social = $stateData['social'];

        if ($stateData['link_id'] !== null) {
            $link = ConnectLink::with(['space.user', 'creator'])->find($stateData['link_id']);

            if (! $link || $link->space_id !== $stateData['space_id'] || ! $link->isUsable()) {
                $this->recordConnectFailure($social, 'callback', 'link_unusable');

                return redirect()->route('connect.done')
                    ->with('connect_error', 'This link has expired. Ask for a new one.');
            }

            return ConnectContext::link($link);
        }

        $user = $request->user();

        if (! $user) {
            return redirect()->guest(route('login'));
        }

        if ($stateData['user_id'] !== $user->id) {
            $this->recordConnectFailure($social, 'callback', 'session_mismatch');

            return redirect()->to(SettingsPanel::accounts())->with('oauth_error', 'Session mismatch.');
        }

        $space = Space::find($stateData['space_id']);

        if (! $space || ! $space->isAccessibleBy($user)) {
            $this->recordConnectFailure($social, 'callback', 'space_not_found');

            return redirect()->to(SettingsPanel::accounts())->with('oauth_error', 'Space not found.');
        }

        if (! $space->hasPermission($user, SpacePermission::ManageAccounts)) {
            $this->recordConnectFailure($social, 'callback', 'no_permission');

            return redirect()->route('posts')
                ->with('error', 'You do not have permission to connect accounts in this workspace.');
        }

        return ConnectContext::member($space, $user);
    }

    /**
     * Rebind one disconnected LinkedIn personal profile while deliberately
     * migrating between developer applications.
     *
     * LinkedIn person ids are scoped to a developer application, so the same
     * member cannot satisfy reconnectMismatch() after the client id changes.
     * Organization ids do remain stable and continue through the exact-match
     * path. The temporary migration flag, an existing disconnected row, and a
     * matching returned display name are all required before changing the id;
     * every ordinary reconnect therefore keeps the stricter mismatch guard.
     *
     * @param  array{reconnect_sid: string|null}  $stateData
     * @param  array<int, array<string, mixed>>  $pages
     */
    private function rebindLinkedInPersonForAppMigration(Space $space, string $social, array $stateData, array $pages): ?string
    {
        if ($social !== 'linkedin' || ! config('services.linkedin.app_migration_mode')) {
            return null;
        }

        $oldSid = $stateData['reconnect_sid'] ?? null;

        if (! is_string($oldSid) || ! str_starts_with($oldSid, 'urn:li:person:')) {
            return null;
        }

        $account = $space->accounts()
            ->where('social', 'linkedin')
            ->where('sid', $oldSid)
            ->whereNotNull('disconnected_at')
            ->first();

        if (! $account) {
            return null;
        }

        $personPages = collect($pages)
            ->filter(fn ($page): bool => is_array($page)
                && is_string($page['id'] ?? null)
                && str_starts_with($page['id'], 'urn:li:person:'))
            ->values();

        if ($personPages->count() !== 1) {
            return null;
        }

        $person = $personPages->first();
        $newSid = $person['id'];

        if ($newSid === $oldSid || ! $this->sameLinkedInDisplayName($account, $person['name'] ?? null)) {
            return null;
        }

        $alreadyInSpace = $space->accounts()
            ->where('social', 'linkedin')
            ->where('sid', $newSid)
            ->where('id', '!=', $account->id)
            ->exists();

        if ($alreadyInSpace || Account::isConnectedElsewhere($newSid, 'linkedin', $space->id)) {
            return null;
        }

        $account->update(['sid' => $newSid]);

        Log::info('LinkedIn personal account rebound for developer app migration', [
            'account_id' => $account->id,
            'space_id' => $space->id,
            'old_sid' => $oldSid,
            'new_sid' => $newSid,
        ]);

        return $newSid;
    }

    private function sameLinkedInDisplayName(Account $account, mixed $authorizedName): bool
    {
        if (! is_string($authorizedName) || trim($authorizedName) === '') {
            return false;
        }

        $normalize = fn (string $name): string => Str::lower(Str::squish($name));
        $authorized = $normalize($authorizedName);

        return collect([$account->display_name, $account->handler])
            ->filter(fn ($name): bool => is_string($name) && trim($name) !== '')
            ->map($normalize)
            ->contains($authorized);
    }

    /**
     * A reconnect that authorizes a different profile must fail loudly: the
     * provider authenticates whoever is logged in over there, so completing
     * the connect would add a second account while the flagged one stays
     * broken — a success flash next to an untouched "reconnect required"
     * badge. For page-based providers the wrong login also shrinks the
     * returned page list, which the import reconciliation would read as lost
     * access and soft-disconnect every other page in the space.
     *
     * @param  array{reconnect_sid: string|null}  $stateData
     * @param  list<string>  $authorizedSids
     */
    private function reconnectMismatch(ConnectContext $context, string $social, array $stateData, array $authorizedSids, ?string $authorizedName = null): ?RedirectResponse
    {
        $space = $context->space;
        $expectedSid = $stateData['reconnect_sid'] ?? null;

        if ($expectedSid === null || in_array($expectedSid, $authorizedSids, true)) {
            return null;
        }

        $expected = $space->accounts()
            ->where('social', $social)
            ->where('sid', $expectedSid)
            ->first();

        if (! $expected) {
            return null;
        }

        $this->recordConnectFailure($social, 'callback', 'reconnect_mismatch', [
            'expected_sid' => $expectedSid,
            'authorized_sids' => $authorizedSids,
        ]);

        $platform = $this->platformName($social);
        $authorized = $authorizedName ? "@{$authorizedName}" : 'a different account';

        return $context->fail([
            'title' => "That was {$authorized}, not @{$expected->handler}.",
            'description' => "You were reconnecting @{$expected->handler}, but {$platform} authorized {$authorized}. Switch accounts on {$platform} and try again.",
        ]);
    }

    /**
     * Every connect failure lands here as one structured warning (ships to
     * Sentry Logs) tagged with the step it died at and why: a silent drop-off
     * is otherwise indistinguishable from a happy path, and the provider
     * round-trip leaves no other trace.
     *
     * @param  array<string, mixed>  $context
     */
    private function recordConnectFailure(?string $social, string $step, string $reason, array $context = []): void
    {
        Log::warning('OAuth connect failed', [
            'social' => $social,
            'step' => $step,
            'reason' => $reason,
            ...$context,
        ]);
    }

    /**
     * Name the declined permissions: "reconnect and approve everything" is
     * useless when the consent screen remembers the earlier choice and the
     * user cannot tell which toggle to flip.
     *
     * @param  list<string>  $missingScopes
     * @return array{title: string, description: string}
     */
    private function scopeDenialMessage(string $social, array $missingScopes): array
    {
        /** @var array<string, string> $scopeLabels */
        $scopeLabels = config('oauth.scope_labels', []);

        $labels = collect($missingScopes)
            ->map(fn (string $scope): string => $scopeLabels[$scope] ?? $scope)
            ->unique()
            ->implode(', ');

        $platform = $this->platformName($social);
        $permission = str('permission')->plural(count($missingScopes));

        return [
            'title' => "{$platform} didn't grant every permission Zilfu needs.",
            'description' => "Missing {$permission}: {$labels}. Reconnect and keep every permission checked on the {$platform} screen.",
        ];
    }

    private function platformName(string $social): string
    {
        /** @var array<string, string> $names */
        $names = config('oauth.platform_names', []);

        return $names[$social] ?? ucfirst($social);
    }
}
