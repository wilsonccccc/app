<?php

namespace App\Http\Middleware;

use App\Enums\AccountCapability;
use App\Enums\InboxCommentStatus;
use App\Enums\OrganizationRole;
use App\Enums\Plan;
use App\Enums\PostStatus;
use App\Enums\SpacePermission;
use App\Features\AssistantChat;
use App\Http\Resources\AccountResource;
use App\Http\Resources\SlotResource;
use App\Http\Resources\WebhookResource;
use App\Models\Account;
use App\Models\ConnectLink;
use App\Models\InboxComment;
use App\Models\OrganizationMember;
use App\Models\PostReview;
use App\Models\Space;
use App\Models\User;
use App\Services\AccountQuota;
use App\Services\Billing;
use App\Services\FreeTrial;
use App\Services\Media\MediaLimits;
use App\Services\OAuth\AccountScopes;
use App\Services\OAuth\OAuthManager;
use App\Services\PlatformStatus;
use App\Services\PostQuota;
use App\Services\Posts\FreeSlots;
use App\Support\ApiSettingsProps;
use App\Support\Branding;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Laravel\Pennant\Feature;

class HandleInertiaRequests extends Middleware
{
    /**
     * @var string
     */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? array_merge(
                    $request->user()->toArray(),
                    [
                        'is_admin' => $request->user()->isAdmin(),
                    ]
                ) : null,
                'spaces' => function () use ($request) {
                    $user = $request->user();

                    if (! $user) {
                        return null;
                    }

                    /**
                     * The organization comes along because this list can span
                     * several of them: someone who owns their own and sits on
                     * two agencies' teams gets all three organizations' spaces
                     * here, and the switcher has to be able to tell them apart.
                     */
                    $spaces = $user->accessibleSpaces()->with('organization:id,user_id,name,timezone')->get();

                    /**
                     * The viewer's own memberships, read once. Permissions are
                     * held per organization, so eager-loading each space's
                     * roster asked for the same rows again per space and
                     * hydrated every teammate to reach a single pivot. Spaces
                     * the viewer owns need no lookup at all, so someone working
                     * alone pays for no query here.
                     */
                    $memberOrganizationIds = $spaces
                        ->where('user_id', '!=', $user->id)
                        ->pluck('organization_id')
                        ->filter()
                        ->unique()
                        ->all();

                    $permissionsByOrganization = $memberOrganizationIds === []
                        ? collect()
                        : OrganizationMember::query()
                            ->where('user_id', $user->id)
                            ->whereNull('quota_suspended_at')
                            ->whereIn('organization_id', $memberOrganizationIds)
                            ->get()
                            ->mapWithKeys(fn (OrganizationMember $member): array => [
                                $member->organization_id => $member->permissions?->pluck('value')->all() ?? [],
                            ]);

                    return $spaces->map(function ($space) use ($user, $permissionsByOrganization) {
                        $isOwner = $space->user_id === $user->id || $space->organization?->user_id === $user->id;
                        $permissions = $isOwner
                            ? SpacePermission::values()
                            : ($permissionsByOrganization[$space->organization_id] ?? []);
                        $role = $isOwner
                            ? OrganizationRole::Owner
                            : OrganizationRole::fromPermissions($permissions);

                        return array_merge(
                            $space->only(['id', 'name', 'timezone', 'user_id', 'created_at', 'updated_at']),
                            [
                                'is_owner' => $isOwner,
                                'role' => $role?->value,
                                'permissions' => $permissions,
                                'organization_id' => $space->organization_id,
                                'organization_name' => $space->organization?->name,
                            ]
                        );
                    })->values();
                },
                /**
                 * Suspended memberships stay visible in the space switcher as
                 * disabled context, but never join `spaces`: that collection is
                 * the application's access boundary and feeds cookies, routing,
                 * permissions, and every current-space feature.
                 */
                'paused_organizations' => function () use ($request): array {
                    $user = $request->user();

                    if (! $user) {
                        return [];
                    }

                    return OrganizationMember::query()
                        ->where('user_id', $user->id)
                        ->whereNotNull('quota_suspended_at')
                        ->with([
                            'organization:id,name',
                            'organization.spaces' => fn ($query) => $query
                                ->orderBy('name')
                                ->select(['id', 'organization_id', 'name']),
                        ])
                        ->get()
                        ->filter(fn (OrganizationMember $membership): bool => $membership->organization !== null)
                        ->sortBy(fn (OrganizationMember $membership): string => $membership->organization->name)
                        ->map(fn (OrganizationMember $membership): array => [
                            'id' => $membership->organization_id,
                            'name' => $membership->organization->name,
                            'spaces' => $membership->organization->spaces
                                ->map(fn ($space): array => $space->only(['id', 'name']))
                                ->values(),
                        ])
                        ->values()
                        ->all();
                },
            ],
            'flash' => [
                'new_token' => $request->session()->get('new_token'),
                'new_space_id' => $request->session()->get('new_space_id'),
                'oauth_success' => $request->session()->get('oauth_success'),
                'oauth_error' => $request->session()->get('oauth_error'),
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'new_webhook_secret' => $request->session()->get('new_webhook_secret'),
                'ph_events' => $request->session()->get('ph_events'),
            ],
            'current_space_id' => function () use ($request): ?int {
                $user = $request->user();

                if (! $user) {
                    return null;
                }

                $resolved = $request->attributes->get('space');
                if ($resolved !== null) {
                    return $resolved->id;
                }

                $cookieId = $request->cookie('space_id');
                if ($cookieId && $user->accessibleSpaces()->whereKey($cookieId)->exists()) {
                    return (int) $cookieId;
                }

                return $user->accessibleSpaces()->value('id');
            },
            /**
             * The open Settings section rides the current page response. This
             * keeps the page pathname stable while still giving the sheet the
             * real data formerly loaded by /slots, /settings/api, and
             * /webhooks. The closure costs nothing while Settings is closed.
             */
            'settings_panel' => fn (): ?array => $this->settingsPanel($request),
            /**
             * The organization the current space belongs to, for everyone in it.
             *
             * Read off the space rather than off the viewer, so a member sees
             * the agency whose workspace they are in rather than the one they
             * happen to own themselves. Unlike the plan beside it, this is not
             * owner-only: whose workspace this is is not billing information.
             *
             * The organization's own logo, not the space's effective one: a
             * client space may override the brand, and showing that override in
             * a header that names the agency would label the agency with its
             * client's mark.
             *
             * Nothing renders this value directly — the switcher reads `.name`
             * — but a page prop of the same name would still shadow it, so keep
             * `organization` reserved app-wide.
             */
            'organization' => function () use ($request): ?array {
                $organization = $request->attributes->get('space')?->organization;

                if ($organization === null) {
                    return null;
                }

                /**
                 * The team and the space count belong here rather than on each
                 * space: membership is organization-wide, so hanging the same
                 * roster off every space repeated it as many times as the user
                 * had spaces and still could not answer "how many spaces does
                 * this organization have" for someone who is in two of them.
                 *
                 * Owner and members are read together rather than as two
                 * queries — both are simply users of this organization. The
                 * owner is sorted back to the front because the avatar strip
                 * shows only the first few.
                 *
                 * Names, not addresses. This prop rides every response to
                 * everyone in the organization — read-only members included,
                 * who are kept off the team page entirely — and the strip it
                 * feeds draws initials, so shipping each teammate's email
                 * handed out the team's address book to render nothing.
                 * Addresses belong to the team page, which asks for them.
                 */
                $people = User::query()
                    ->where('id', $organization->user_id)
                    ->orWhereIn('id', OrganizationMember::query()
                        ->where('organization_id', $organization->id)
                        ->whereNull('quota_suspended_at')
                        ->select('user_id'))
                    ->get(['id', 'name'])
                    ->sortByDesc(fn (User $person): bool => $person->id === $organization->user_id)
                    ->map(fn (User $person): array => ['id' => $person->id, 'name' => $person->name])
                    ->values();

                return [
                    'id' => $organization->id,
                    'name' => $organization->name,
                    'logo_url' => Branding::urlFor($organization->branding['logo'] ?? null),
                    'people' => $people,
                    'space_count' => $organization->spaces()->count(),
                ];
            },
            /**
             * The compact account roster beside the primary navigation.
             *
             * This deliberately is not AccountResource: the shell needs only
             * identity, connection state and a link out to the platform, while
             * the resource also resolves capability gaps. Those ride
             * `account_alerts` instead, which already computes them for the
             * banner — the roster reads per-account gaps off that rather than
             * paying for the same scan twice.
             */
            'sidebar_accounts' => function () use ($request): array {
                $space = $request->attributes->get('space');

                if ($space === null) {
                    return [];
                }

                return $space->accounts()
                    ->orderBy('display_name')
                    ->get([
                        'id',
                        'sid',
                        'social',
                        'display_name',
                        'handler',
                        'avatar',
                        'is_active',
                        'quota_parked_at',
                        'disconnected_at',
                    ])
                    ->map(fn (Account $account): array => [
                        'id' => $account->id,
                        'social' => $account->social,
                        'display_name' => $account->display_name,
                        'handler' => $account->handler,
                        'avatar' => $account->avatar,
                        'is_active' => $account->is_active,
                        'quota_parked_at' => $account->quota_parked_at?->toIso8601String(),
                        'disconnected_at' => $account->disconnected_at?->toIso8601String(),
                        'profile_url' => $account->profile_url,
                    ])
                    ->all();
            },
            'account_alerts' => fn (): array => $this->accountAlerts($request->attributes->get('space')),
            'platform_incidents' => fn (): array => app(PlatformStatus::class)
                ->incidentsFor($request->attributes->get('space')),
            'inbox_unanswered' => fn (): int => $this->unansweredComments(
                $request->attributes->get('space'),
                $request->user(),
            ),
            'approval_waiting' => fn (): int => (int) ($request->attributes->get('space')?->id
                ? PostReview::query()
                    ->where('space_id', $request->attributes->get('space')->id)
                    ->whereNull('decision')
                    ->count()
                : 0),
            'failed_posts' => fn (): bool => (bool) $request->attributes->get('space')
                ?->accounts()
                ->whereHas('posts', fn ($query) => $query->where('status', PostStatus::Error))
                ->exists(),
            'features' => fn (): array => [
                'assistant' => $request->user() !== null && Feature::for($request->user())->active(AssistantChat::class),
            ],
            'impersonating' => $request->session()->has('impersonate_admin_id'),
            /** False on an install with no Stripe key: everyone is uncapped and the billing screens are hidden. */
            'billing_enabled' => Billing::enabled(),
            /**
             * The free trial, for an owner EnsurePlanAccess let in so they can
             * start it: the shell shows it as an offer they cannot dismiss.
             * Its plan rides along so the offer lists what the trial includes
             * off the same catalog the paywall and pricing page use.
             */
            'trial_offer' => fn (): ?array => $this->trialOffer($request->user()),
            /**
             * The plan picker, for whoever has a plan to choose: an owner with
             * none, who cannot dismiss it, or a trialist upgrading, who opens
             * it from an Upgrade button. Null for everyone else, and while the
             * trial offer is showing instead.
             */
            'plan_picker' => fn (): ?array => $this->planPicker($request->user()),
            /**
             * Whether the product tour still owes this user its one showing.
             * A derived boolean: `metadata` stays hidden on the model so its
             * flags do not ride `auth.user` on every response.
             */
            'product_tour' => fn (): bool => (bool) $request->user()?->needsProductTour(),
            /**
             * Local development only: turns on the dev command menu (⌘K),
             * whose actions 404 everywhere else.
             */
            'dev_tools' => fn (): bool => app()->environment('local'),
            /**
             * The connect gate, straight off the server's own answer, so the
             * connect grid offers exactly what OAuthController will accept.
             *
             * Shared rather than restated in the frontend registry: a
             * hand-synced second list drifts silently in both directions — a
             * platform enabled here but missing there is invisible to
             * everyone, and one enabled there but not here renders a tile that
             * 302s back with "is not available yet". It is every social whose
             * OAuth keys are set in the environment (OAuthManager::enabled).
             */
            'connect_socials' => fn (): array => app(OAuthManager::class)->enabled(),
            'media' => [
                'transform' => (bool) config('media.transform.enabled'),
                'host' => config('filesystems.disks.s3.url'),
                /** What the composer flags an attachment against, off the same definition the server enforces. */
                'limits' => app(MediaLimits::class)->toArray(),
            ],
            /**
             * Usage for the *space owner*, whoever is looking. A space runs on its
             * owner's plan — both gates enforce against `$space->user` (OAuthController
             * for accounts, PostQuota for posts) — so resolving these against the viewer
             * would show a member their own numbers while the server judged someone
             * else's. Both pools are cumulative across every space the owner owns.
             */
            'quota' => function () use ($request) {
                $user = $request->user();

                if (! $user) {
                    return null;
                }

                $owner = $request->attributes->get('space')?->user ?? $user;

                $quota = app(AccountQuota::class);
                $postQuota = app(PostQuota::class);
                $plan = $quota->currentPlan($owner);
                /** With billing off, a subscription left from when it was on drives no trial or payment banner. */
                $subscription = Billing::enabled() ? $owner->subscription('default') : null;
                $accountsUsed = $quota->accountsUsed($owner);

                return [
                    'subscribed' => Billing::enabled() && $owner->onPaidPlan(),
                    'is_gifted' => $owner->hasGiftedPlan(),
                    'plan' => $plan->value,
                    'plan_label' => $plan->label(),
                    'accounts_used' => $accountsUsed,
                    'max_connectable_accounts' => $quota->maxConnectableAccounts($owner),
                    'posts_used_this_month' => $postQuota->postsUsedThisMonth($owner),
                    'monthly_post_limit' => $postQuota->monthlyLimit($owner),
                    /**
                     * Trial and dunning state ride along because both are read
                     * far from the subscription page. The trial banner counts
                     * down to `trial_ends_at` while `has_payment_method` is
                     * false — a trial with a card on file converts by itself —
                     * and `past_due` raises the payment-failed banner, which is
                     * the only in-product symptom a lapsing card has, since
                     * keepPastDueSubscriptionsActive() leaves `subscribed` true
                     * for the whole of Stripe's retry window.
                     *
                     * `past_due` is pastDue() and nothing broader, matching
                     * SubscriptionController::payload() — which records why
                     * `incomplete` and `unpaid` are left out.
                     *
                     * Owner-scoped like everything above, so a member sees the
                     * owner's state. Both banners' CTAs have to be
                     * ownership-gated on top of that: /settings/subscription
                     * bounces anyone who is not the owner.
                     */
                    'on_trial' => $subscription?->onTrial() ?? false,
                    /** Not once cancelled: a card no longer carries a cancelled trial on. */
                    'trial_ends_at' => $subscription?->onTrial() && ! $subscription->onGracePeriod()
                        ? $subscription->trial_ends_at?->toIso8601String()
                        : null,
                    'has_payment_method' => Billing::enabled() && $owner->hasDefaultPaymentMethod(),
                    'past_due' => $subscription?->pastDue() ?? false,
                ];
            },
        ];
    }

    /**
     * @return array{days: int, plan: array<string, mixed>}|null
     */
    private function trialOffer(?User $user): ?array
    {
        return once(function () use ($user): ?array {
            if ($user === null || app(AccountQuota::class)->mayUseApp($user) || ! app(FreeTrial::class)->offerable($user)) {
                return null;
            }

            return [
                'days' => FreeTrial::DAYS,
                'plan' => collect(Plan::catalog())->firstWhere('key', Plan::Pro->value),
            ];
        });
    }

    /**
     * @return array{required: bool, trial_ended: bool, plans: list<array<string, mixed>>, stripe_key: ?string}|null
     */
    private function planPicker(?User $user): ?array
    {
        if ($user === null || ! Billing::enabled() || $this->trialOffer($user) !== null) {
            return null;
        }

        $upgrading = $user->subscription('default')?->onTrial() ?? false;

        if (! $upgrading && app(AccountQuota::class)->mayUseApp($user)) {
            return null;
        }

        return [
            'required' => ! $upgrading,
            'trial_ended' => ! $upgrading && app(FreeTrial::class)->endedWithoutConverting($user),
            'plans' => array_values(array_filter(Plan::catalog(), fn (array $plan): bool => Plan::from($plan['key'])->isPaid())),
            'stripe_key' => config('cashier.key'),
        ];
    }

    /**
     * Conversations in this space still waiting on a reply — the sidebar badge.
     *
     * Deliberately the same query as the inbox's own "Needs reply" tab (lead
     * comments still Open), so the badge and the tab can never disagree. A
     * lazy closure, so it costs nothing on the partial reloads that skip it.
     */
    private function unansweredComments(?Space $space, ?User $user): int
    {
        if ($space === null || $user === null || ! $space->hasPermission($user, SpacePermission::EditPosts)) {
            return 0;
        }

        return InboxComment::query()
            ->whereIn('account_id', $space->accounts()->select('accounts.id'))
            ->conversationLeads()
            ->where('status', InboxCommentStatus::Open)
            ->count();
    }

    /**
     * Data for the real screens embedded in the Settings sheet.
     *
     * @return array{section: string, props: array<string, mixed>}|null
     */
    private function settingsPanel(Request $request): ?array
    {
        if ($request->query('panel') !== 'settings') {
            return null;
        }

        $user = $request->user();

        if ($user === null) {
            return null;
        }

        /**
         * Unknown sections, including the retired `general` (the timezone now
         * lives in organization settings), open the default instead of an
         * empty sheet.
         */
        $section = $request->query('settings');
        $section = in_array($section, ['accounts', 'posting-times', 'ai-agents', 'api', 'webhooks'], true)
            ? $section
            : 'accounts';

        if (in_array($section, ['ai-agents', 'api'], true)) {
            return [
                'section' => $section,
                'props' => ApiSettingsProps::for($user),
            ];
        }

        $space = $request->attributes->get('space');

        if (! $space instanceof Space) {
            $spaceId = $request->cookie('space_id');
            $space = $spaceId
                ? Space::query()->whereKey($spaceId)->accessibleBy($user)->first()
                : null;
            $space ??= $user->accessibleSpaces()->first();
        }

        if (! $space instanceof Space) {
            return null;
        }

        if ($section === 'accounts' && ! $space->hasPermission($user, SpacePermission::ManageAccounts)) {
            return [
                'section' => 'ai-agents',
                'props' => ApiSettingsProps::for($user),
            ];
        }

        if (in_array($section, ['posting-times', 'webhooks'], true)
            && ! $space->canManageSettingsBy($user)) {
            return [
                'section' => 'ai-agents',
                'props' => ApiSettingsProps::for($user),
            ];
        }

        if ($section === 'accounts') {
            /**
             * AccountResource rather than the lean `sidebar_accounts` beside
             * it: this is the management surface, so it needs the profile URLs
             * and capability gaps the roster acts on.
             */
            return [
                'section' => $section,
                'props' => [
                    'space' => $space->only('id', 'name'),
                    'accounts' => [
                        'data' => AccountResource::collection($space->accounts)->resolve($request),
                    ],
                    /**
                     * Accounts whose login the client holds, so the roster can
                     * mark them: only the client can reconnect them, through
                     * the link. Kept out of AccountResource, which is the
                     * public API's shape.
                     */
                    'client_account_ids' => $space->accounts
                        ->whereNotNull('client_connected_at')
                        ->pluck('id')
                        ->values()
                        ->all(),
                    'connect_links' => [
                        'available' => app(AccountQuota::class)->allowsConnectLinks($space->user),
                        /** The plan is the owner's, so only they can act on an upgrade prompt. */
                        'can_upgrade' => $space->isOwnedBy($user),
                        /**
                         * Usable, not merely live: a link whose creator lost
                         * access is dead to the client, and showing it as
                         * active would hide the button that makes a new one.
                         */
                        'active' => ($active = ConnectLink::query()
                            ->where('space_id', $space->id)
                            ->live()
                            ->latest('id')
                            ->first()) && $active->isUsable() ? [
                                'id' => $active->id,
                                'url' => $active->url(),
                                'expires_at' => $active->expires_at->toIso8601String(),
                            ] : null,
                    ],
                ],
            ];
        }

        if ($section === 'posting-times') {
            return [
                'section' => $section,
                'props' => [
                    'space' => $space->only('id', 'name', 'timezone'),
                    'slots' => [
                        'data' => SlotResource::collection(
                            $space->slots()->orderBy('day_of_week')->orderBy('time')->get()
                        )->resolve($request),
                    ],
                    'availableSlots' => app(FreeSlots::class)->upcoming($space),
                ],
            ];
        }

        return [
            'section' => $section,
            'props' => [
                'space' => $space->only('id', 'name'),
                'webhooks' => [
                    'data' => WebhookResource::collection($space->webhooks)->resolve($request),
                ],
            ],
        ];
    }

    /**
     * What is wrong with this space's connections, as ids rather than counts.
     *
     * Ids, because one account can lose several capabilities at once: the
     * caller has to de-duplicate `degraded` by account before it can say how
     * many accounts are affected, and a count arrives too late to do that.
     *
     * `degraded` is resolved in PHP because "missing" is a tri-state the JSON
     * column cannot answer alone. The space's account count is small and the
     * whole thing is a lazy closure, so it costs nothing until Inertia asks.
     *
     * @return array{disconnected: list<string>, degraded: list<string>}
     */
    private function accountAlerts(?Space $space): array
    {
        if ($space === null) {
            return ['disconnected' => [], 'degraded' => []];
        }

        $accounts = $space->accounts()->get();
        $scopes = app(AccountScopes::class);

        return [
            'disconnected' => $accounts
                ->whereNotNull('disconnected_at')
                ->map(fn (Account $account): string => (string) $account->id)
                ->values()
                ->all(),

            'degraded' => $accounts
                ->whereNull('disconnected_at')
                ->flatMap(fn (Account $account): array => array_map(
                    fn (AccountCapability $capability): string => $account->id.':'.$capability->value,
                    $scopes->unavailableCapabilities($account),
                ))
                ->values()
                ->all(),
        ];
    }
}
