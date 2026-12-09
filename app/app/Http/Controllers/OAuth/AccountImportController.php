<?php

namespace App\Http\Controllers\OAuth;

use App\Actions\ImportOAuthPages;
use App\Enums\SpacePermission;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ConnectLink;
use App\Models\Space;
use App\Services\AccountQuota;
use App\Services\OAuth\ConnectContext;
use App\Support\SettingsPanel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AccountImportController extends Controller
{
    public function show(Request $request, string $token, AccountQuota $quota): Response|SymfonyResponse
    {
        if ($finished = $this->finishedImport($token)) {
            return $finished;
        }

        $payload = Cache::get("oauth_import:{$token}");
        $context = $this->resolveContext($payload, $request);

        if ($context instanceof RedirectResponse) {
            return $context;
        }

        $space = $context->space;

        $pageSids = collect($payload['pages'])->pluck('id')->all();

        /**
         * Narrowed to the pages on screen: the page needs nothing else, and a
         * client on a connect link has no business seeing which other pages
         * the space holds.
         */
        $alreadyImportedSids = $space->accounts()
            ->where('social', $payload['social'])
            ->whereIn('sid', $pageSids)
            ->whereNull('disconnected_at')
            ->pluck('sid')
            ->all();
        $unavailableSids = Account::sidsConnectedElsewhere($pageSids, $payload['social'], $space->id);

        $page = Inertia::render($context->isGuest() ? 'connect/import' : 'accounts/import', [
            'social' => $payload['social'],
            'token' => $token,
            // Internal to the agency; the client's picker has no use for it.
            'space' => $context->isGuest() ? null : $space->only('id', 'name'),
            'organization_name' => $space->organization?->name ?? $space->name,
            'pages' => collect($payload['pages'])->map(fn (array $page) => [
                'sid' => $page['id'],
                'name' => $page['name'],
                'picture' => $page['picture'] ?? null,
                'missing_scopes' => $this->scopeLabels($page['missing_scopes'] ?? []),
            ])->values()->all(),
            'already_imported_sids' => $alreadyImportedSids,
            'unavailable_sids' => $unavailableSids,
            'existing_sids' => $this->existingSids($space, $payload['social'], $pageSids),
            /**
             * The agency's plan room is none of the client's business; store()
             * still refuses a selection that does not fit, with copy for them.
             */
            'remaining_quota' => $context->isGuest() ? null : $quota->remainingConnectableAccounts($space->user),
            'connect_error' => $request->session()->get('connect_error'),
        ]);

        /** The import token in this URL is a credential for the client too. */
        return $context->isGuest() ? ConnectLinkController::protect($page, $request) : $page;
    }

    public function store(Request $request, string $token, ImportOAuthPages $importer, AccountQuota $quota): RedirectResponse
    {
        if ($finished = $this->finishedImport($token)) {
            return $finished;
        }

        $payload = Cache::get("oauth_import:{$token}");
        $context = $this->resolveContext($payload, $request);

        if ($context instanceof RedirectResponse) {
            return $context;
        }

        $space = $context->space;

        $request->validate([
            'selected_sids' => ['array'],
            'selected_sids.*' => ['string'],
        ]);

        $social = $payload['social'];
        $pageSids = collect($payload['pages'])->pluck('id')->all();
        $selected = array_values(array_intersect((array) $request->input('selected_sids', []), $pageSids));

        $newSids = array_diff(
            $selected,
            $this->existingSids($space, $social, $selected),
            Account::sidsConnectedElsewhere($selected, $social, $space->id),
        );

        $remaining = $quota->remainingConnectableAccounts($space->user);

        if ($remaining !== null && count($newSids) > $remaining && $context->isGuest()) {
            $this->recordImportFailure($social, 'quota_exceeded');

            return redirect()->route('oauth.import.show', $token)
                ->with('connect_error', ConnectLinkController::fullMessage($space));
        }

        if ($remaining !== null && count($newSids) > $remaining) {
            $slots = str('slot')->plural($remaining);

            /**
             * The plan is the owner's; a member can only ask for more, so they
             * are told to, as the callback does.
             */
            $isOwnerActing = $space->isOwnedBy($context->member);

            $message = match (true) {
                ! $isOwnerActing && $remaining === 0 => "The workspace owner's plan is at its account limit. Ask them to upgrade to connect more.",
                ! $isOwnerActing => "The workspace owner's plan has {$remaining} account {$slots} left. Deselect some, or ask them to upgrade.",
                $remaining === 0 => 'Your plan is at its account limit. Upgrade to connect more.',
                default => "Your plan has {$remaining} account {$slots} left. Deselect some or upgrade.",
            };

            $this->recordImportFailure($social, 'quota_exceeded');

            return redirect()->route('oauth.import.show', $token)->with('oauth_error', $message);
        }

        /**
         * Claimed atomically before the import: a double submit (a double tap
         * on mobile) would otherwise run the import, and the agency email,
         * twice. Checks above stay retryable; past here the token is spent.
         */
        if (! Cache::add("oauth_import_claimed:{$token}", true, now()->addMinutes(10))) {
            return $context->landing();
        }

        try {
            $imported = $importer->handle($request, $context, $social, $payload['pages'], $selected);
        } catch (\Throwable $e) {
            // Nothing was finished, so the import stays retryable.
            Cache::forget("oauth_import_claimed:{$token}");

            throw $e;
        }

        /**
         * Everything selected became unavailable (connected to another
         * workspace) between the page loading and the submit. Saying
         * "imported" over an empty result would be a lie; the picker stays
         * open for another choice.
         */
        if ($imported === [] && $selected !== []) {
            Cache::forget("oauth_import_claimed:{$token}");
            $this->recordImportFailure($social, 'nothing_imported');

            $message = 'Those accounts are already connected to another workspace. Choose others, or disconnect them there first.';

            return redirect()->route('oauth.import.show', $token)
                ->with($context->isGuest() ? 'connect_error' : 'oauth_error', $message);
        }

        $response = $context->succeed('Accounts imported.', $payload['redirect_to'] ?? null, $imported);

        /**
         * The claim now remembers where the import landed, so a repeat of this
         * request — a double tap that arrives after the first finished — goes
         * there too instead of reading as an expired page. A client's landing
         * holds their link's raw token, so only the link id is kept and the
         * landing is rebuilt from the link on a repeat.
         */
        Cache::put("oauth_import_claimed:{$token}", $context->isGuest()
            ? ['link_id' => $context->link->id]
            : ['url' => $response->getTargetUrl()], now()->addMinutes(10));
        Cache::forget("oauth_import:{$token}");

        // After the import is settled, so a mail failure cannot undo it.
        ConnectLinkController::notifyUse($context, $imported);

        return $response;
    }

    /**
     * Where an already-finished import landed, for a repeat request.
     */
    private function finishedImport(string $token): ?RedirectResponse
    {
        if (Cache::has("oauth_import:{$token}")) {
            return null;
        }

        $claim = Cache::get("oauth_import_claimed:{$token}");

        if (isset($claim['url']) && is_string($claim['url'])) {
            return redirect()->to($claim['url']);
        }

        if (isset($claim['link_id'])) {
            $link = ConnectLink::find($claim['link_id']);

            return $link ? ConnectContext::link($link)->landing() : redirect()->route('connect.done');
        }

        return null;
    }

    /**
     * Same shape as the connect failures in OAuthController: the import screen
     * is the last step of the connect flow, so a drop-off here has to be as
     * visible in the logs as one on the provider round-trip.
     */
    private function recordImportFailure(?string $social, string $reason): void
    {
        Log::warning('OAuth connect failed', [
            'social' => $social,
            'step' => 'import',
            'reason' => $reason,
        ]);
    }

    /**
     * Human wording for permissions a page did not grant, so the import
     * screen can warn before the account is added rather than after it fails.
     *
     * @param  array<int, string>  $scopes
     * @return list<string>
     */
    private function scopeLabels(array $scopes): array
    {
        /** @var array<string, string> $labels */
        $labels = config('oauth.scope_labels', []);

        return collect($scopes)
            ->map(fn (string $scope): string => $labels[$scope] ?? $scope)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Account rows already occupying a plan slot for these sids, whether
     * active or soft-disconnected — re-importing them consumes no quota.
     *
     * @param  array<int, string>  $sids
     * @return array<int, string>
     */
    private function existingSids(Space $space, string $social, array $sids): array
    {
        return $space->accounts()
            ->where('social', $social)
            ->whereIn('sid', $sids)
            ->pluck('sid')
            ->all();
    }

    /**
     * Resolve the cached import against who may still finish it. Access,
     * permissions and the link itself can all change while the person is
     * away at the provider or on this screen, so it is checked on every hit.
     *
     * A member's import is bound to their session. A client's is bound to
     * the import token in the URL alone — it is unguessable and lives ten
     * minutes — because a mobile provider handoff can land them in another
     * browser with none of the session they started in.
     *
     * @param  mixed  $payload
     */
    private function resolveContext($payload, Request $request): ConnectContext|RedirectResponse
    {
        if (! is_array($payload)) {
            $this->recordImportFailure(null, 'session_expired');

            /**
             * Nothing cached to say who this was. Same rule as the callback:
             * signed in is a member, anyone else a client.
             */
            return $request->user() !== null
                ? redirect()->to(SettingsPanel::accounts())->with('oauth_error', 'Import session expired.')
                : redirect()->route('connect.done')
                    ->with('connect_error', 'This page has expired. Open your link again to retry.');
        }

        if (isset($payload['link_id'])) {
            $link = ConnectLink::with(['space.user', 'creator'])->find($payload['link_id']);

            if (! $link || $link->space_id !== $payload['space_id'] || ! $link->isUsable()) {
                $this->recordImportFailure($payload['social'], 'link_unusable');

                return redirect()->route('connect.done')
                    ->with('connect_error', 'This link has expired. Ask for a new one.');
            }

            return ConnectContext::link($link);
        }

        $user = $request->user();

        if (! $user) {
            return redirect()->guest(route('login'));
        }

        if (($payload['user_id'] ?? null) !== $user->id) {
            $this->recordImportFailure(null, 'session_expired');

            return redirect()->to(SettingsPanel::accounts())->with('oauth_error', 'Import session expired.');
        }

        $space = Space::find($payload['space_id']);

        if ($space === null || ! $space->hasPermission($user, SpacePermission::ManageAccounts)) {
            $this->recordImportFailure($payload['social'], 'space_not_found');

            return redirect()->to(SettingsPanel::accounts())->with('oauth_error', 'Space not found.');
        }

        return ConnectContext::member($space, $user);
    }
}
