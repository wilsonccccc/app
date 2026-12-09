<?php

namespace App\Http\Controllers\OAuth;

use App\Http\Controllers\Controller;
use App\Mail\Workspace\ConnectLinkUsedMail;
use App\Models\Account;
use App\Models\ConnectLink;
use App\Models\Space;
use App\Services\AccountQuota;
use App\Services\OAuth\ConnectContext;
use App\Services\OAuth\OAuthManager;
use App\Services\OAuth\OAuthState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Client connect links: an agency member mints one, sends it to their client,
 * and the client connects their own accounts into the space through the
 * platform's consent screen — no Zilfu login, no shared password.
 *
 * The provider round trip itself is OAuthController's: this only starts it
 * with a link-bound state, and the callback and page picker take it from
 * there through ConnectContext.
 */
class ConnectLinkController extends Controller
{
    /** Mint the space's link, replacing whichever one was out. */
    public function store(Request $request, Space $space, AccountQuota $quota): JsonResponse
    {
        Gate::authorize('manageAccounts', $space);

        if (! $quota->allowsConnectLinks($space->user)) {
            return response()->json(['message' => 'Client links are available on paid plans.'], 403);
        }

        [$link, $raw] = ConnectLink::mint($space, $request->user());

        return response()->json([
            'id' => $link->id,
            'url' => route('connect.show', $raw),
            'expires_at' => $link->expires_at->toIso8601String(),
        ], 201);
    }

    public function destroy(Space $space, ConnectLink $connectLink): JsonResponse
    {
        Gate::authorize('manageAccounts', $space);

        abort_unless($connectLink->space_id === $space->id, 404);

        $connectLink->revoke();

        return response()->json(null, 204);
    }

    /**
     * The page the client opens, and where every connect sends them back to.
     * Every outcome renders the same page so an invalid token and a revoked
     * one look alike from outside.
     */
    public function show(Request $request, string $token, OAuthManager $manager): Response
    {
        $link = ConnectLink::findByRawToken($token)?->load(['space.user', 'space.organization', 'creator']);
        $connected = $this->presentAccounts($request->session()->get('connect_accounts', []));

        if (! $link || ! $link->isUsable()) {
            /**
             * A result in the flash means the connect went through and the
             * link died while the client was at the provider. That outcome
             * is theirs to see; "expired" alone would read as a failure.
             */
            $hasResult = $request->session()->has('connect_success') || $request->session()->has('connect_error');

            return $this->page($request, [
                'status' => $hasResult ? 'done' : 'invalid',
                'connected' => $connected,
            ]);
        }

        return $this->page($request, [
            'status' => 'valid',
            'token' => $token,
            'organization_name' => $link->space->organization?->name ?? $link->space->name,
            'inviter_name' => $link->creator->name,
            'expires_at' => $link->expires_at->toIso8601String(),
            'socials' => $this->offeredSocials($link, $manager),
            'connected' => $connected,
        ]);
    }

    /**
     * Where a client lands when the connect cannot be tied back to a link:
     * an unreadable state or an expired picker.
     */
    public function done(Request $request): Response
    {
        return $this->page($request, [
            'status' => 'done',
            'connected' => $this->presentAccounts($request->session()->get('connect_accounts', [])),
        ]);
    }

    /**
     * The accounts a client just connected, as their success screen shows
     * them. The ids only ever come from this server's own flash.
     *
     * @return list<array{name: string, handle: string, social: string, avatar: string|null}>
     */
    private function presentAccounts(mixed $ids): array
    {
        if (! is_array($ids) || $ids === []) {
            return [];
        }

        return Account::query()
            ->whereIn('id', $ids)
            ->get()
            ->map(fn (Account $account): array => [
                'name' => $account->display_name,
                'handle' => $account->handler,
                'social' => $account->social,
                'avatar' => $account->avatar,
            ])
            ->values()
            ->all();
    }

    /**
     * Start the provider round trip for a client. Mirrors the member gates in
     * OAuthController::redirect: platform availability is the link creator's,
     * capacity is the space owner's.
     */
    public function redirect(Request $request, string $token, string $social, OAuthManager $manager, AccountQuota $quota): RedirectResponse
    {
        $link = ConnectLink::findByRawToken($token)?->load(['space.user', 'creator']);

        if (! $link || ! $link->isUsable()) {
            return redirect()->route('connect.show', $token);
        }

        if (! $manager->connectableBy($link->creator, $social)) {
            $this->recordFailure($social, 'not_enabled');

            return redirect()->route('connect.show', $token)
                ->with('connect_error', 'That platform is not available on this link.');
        }

        /**
         * Stopped up front only when this must be a new account: with none on
         * the platform yet, nothing could be a re-share. Otherwise the client
         * may be re-sharing one the space already holds, which takes no slot,
         * so the callback decides once it knows which account it is.
         */
        $hasAccountOnPlatform = $link->space->accounts()->where('social', $social)->exists();

        if (! $hasAccountOnPlatform && $quota->requiresUpgradeToConnect($link->space->user)) {
            $this->recordFailure($social, 'quota_exceeded');

            return redirect()->route('connect.show', $token)
                ->with('connect_error', self::fullMessage($link->space));
        }

        $state = OAuthState::encodeForLink($social, $link->space_id, $link->id);

        return redirect()->away($manager->driver($social)->getAuthUrl($state));
    }

    /**
     * What a client is told when the space has no plan slot left. Addressed to
     * them: they cannot upgrade anything, only pass it on.
     */
    public static function fullMessage(Space $space): string
    {
        $who = $space->organization?->name ?? $space->name;

        return "{$who} has no room for more accounts right now. Let them know, and try again once they have made space.";
    }

    /**
     * Tell the agency a client used their link. One email per connect, listing
     * every account it wrote, to the member who minted the link.
     *
     * @param  list<Account>  $accounts
     */
    public static function notifyUse(ConnectContext $context, array $accounts): void
    {
        if (! $context->isGuest() || $accounts === []) {
            return;
        }

        $link = $context->link;

        /**
         * Sent after the accounts are written; a queue outage must not turn a
         * finished connect into an error page for the client.
         */
        try {
            Mail::to($link->creator)->queue(new ConnectLinkUsedMail($link->space, $accounts));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @return list<string>
     */
    private function offeredSocials(ConnectLink $link, OAuthManager $manager): array
    {
        return collect($manager->connectSupported())
            ->filter(fn (string $social): bool => $manager->connectableBy($link->creator, $social))
            ->values()
            ->all();
    }

    /**
     * Ready a client-facing page: kept out of search engines, sending no
     * Referer, with product telemetry and the support chat off. Sentry
     * redacts the token on both sides: app.tsx in the browser,
     * SentryFingerprint on the server. On these pages the URL is the
     * credential, and the visitor is the agency's client, not our user —
     * even when they happen to be signed in to Zilfu in the same browser.
     */
    public static function protect(InertiaResponse $page, Request $request): Response
    {
        return $page->withViewData('clientPage', true)
            ->toResponse($request)
            ->withHeaders([
                'Referrer-Policy' => 'no-referrer',
                'X-Robots-Tag' => 'noindex, nofollow',
            ]);
    }

    /**
     * Every outcome of the client flow renders one page.
     *
     * @param  array<string, mixed>  $props
     */
    private function page(Request $request, array $props): Response
    {
        return self::protect(Inertia::render('connect/show', [
            'status' => 'invalid',
            'token' => null,
            'organization_name' => null,
            'inviter_name' => null,
            'expires_at' => null,
            'socials' => [],
            'connected' => [],
            ...$props,
            'connect_success' => $request->session()->get('connect_success'),
            'connect_error' => $request->session()->get('connect_error'),
        ]), $request);
    }

    private function recordFailure(string $social, string $reason): void
    {
        Log::warning('OAuth connect failed', [
            'social' => $social,
            'step' => 'link_redirect',
            'reason' => $reason,
        ]);
    }
}
