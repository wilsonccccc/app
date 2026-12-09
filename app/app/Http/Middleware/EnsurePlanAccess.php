<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AccountQuota;
use App\Services\FreeTrial;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The paywall: a user with no plan of their own may look, not act.
 *
 * Plan access is a paid subscription (a trial included), a gift or the legacy
 * Free plan. A user without one still passes while an active membership puts
 * them in a workspace whose owner has a plan, because members never pay: the
 * workspace runs on its owner's plan. Their own workspaces stay at the None
 * plan's zero limits.
 *
 * Anyone else still gets the app in the browser, read-only: page loads and
 * other safe requests go through, so the app can render behind the dialog it
 * shows them (HandleInertiaRequests shares `trial_offer` or `plan_picker`),
 * while anything that would change state is refused until they have a plan.
 * The zero limits would refuse most of it anyway; this keeps the rule simple.
 * API and MCP calls carry no session and are refused outright, and an owner
 * who still has to confirm their email for the trial is sent to do that.
 *
 * The billing routes stay open so there is a way through, along with the
 * session endpoint the CLI uses to report who is signed in.
 */
class EnsurePlanAccess
{
    /** @var list<string> */
    private const EXEMPT_ROUTES = [
        'paywall',
        'paywall.*',
        'settings.subscription',
        'access.suspended',
        'subscription.*',
        'api.subscription.*',
        'session.show',
        'api.session.show',
    ];

    public function __construct(private AccountQuota $quota, private FreeTrial $trial) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User
            || $request->routeIs(...self::EXEMPT_ROUTES)
            || $this->quota->mayUseApp($user)) {
            return $next($request);
        }

        $browsing = $request->hasSession() && $request->isMethodSafe();

        if ($browsing && ! $this->trial->mustVerifyForTrial($user)) {
            return $next($request);
        }

        $message = 'Choose a plan to keep using Zilfu.';

        if ($request->expectsJson() || ! $request->hasSession()) {
            abort(402, "{$message} Subscribe at ".route('paywall').'.');
        }

        return redirect()->route('paywall');
    }
}
