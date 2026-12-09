<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Resources\AccountResource;
use App\Http\Resources\Analytics\AccountPostsResource;
use App\Models\Account;
use App\Models\SharedReport;
use App\Services\Analytics\AnalyticsRange;
use App\Services\Analytics\Reporting\AccountReport;
use App\Services\Analytics\Reporting\PostList;
use App\Services\Analytics\Reporting\SelectsReportAccount;
use App\Services\Analytics\Reporting\SharedReportList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The analytics page, one account at a time.
 *
 * Previously an inline route closure that pooled every selected account into
 * one chart. It is a controller now because the same report is served over
 * REST and MCP, and because the closure could not be reused: the API copy of
 * the shared routes has no `space` middleware, so the request attribute the
 * closure read is null there.
 */
class AnalyticsPageController extends Controller
{
    use SelectsReportAccount;

    public function __invoke(
        Request $request,
        AccountReport $report,
        PostList $posts,
        SharedReportList $reports,
    ): Response|RedirectResponse {
        $space = $request->attributes->get('space');
        Gate::authorize('view', $space);

        if ($legacy = $this->legacyRedirect($request)) {
            return $legacy;
        }

        $accounts = $this->reportableAccounts($space);
        $account = $this->selectAccount($accounts, $request->query('account_id'));

        $timezone = $space->timezone ?? 'UTC';
        [$from, $to] = AnalyticsRange::parse($request->query('from'), $request->query('to'), $timezone);

        /**
         * Sharing sits in a panel on this page rather than behind a route of
         * its own: it is the same act as the CSV export beside it — handing
         * these numbers to someone outside the app — and a second page for one
         * form and one list was more navigation than the feature is worth.
         */
        $canShare = Gate::allows('create', [SharedReport::class, $space]);

        return Inertia::render('analytics', [
            'accounts' => AccountResource::collection($accounts),
            'account_id' => $account?->id,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'timezone' => $timezone,
            'space_name' => $space->name,
            'can_share' => $canShare,
            /**
             * Deferred because the panel is closed on arrival: the reader came
             * for the numbers, and a list nobody has asked to see should not be
             * on the critical path of the page that renders them.
             */
            'shared_reports' => $canShare
                ? Inertia::defer(fn (): array => $reports->forSpace($space))
                : null,
            'report' => $account === null
                ? null
                : Inertia::defer(fn (): array => $report->cached($account, $from, $to, $timezone)),
            /**
             * The table's own state — which column it is sorted by, which way,
             * and where in the list it is — lives in the URL and comes back
             * inside the payload's own `sort` and `meta` blocks. It gets no
             * props of its own: a second copy at the top level is a second
             * source of truth that a partial reload can leave disagreeing with
             * the rows beside it.
             */
            'posts' => $account === null
                ? null
                : Inertia::defer(fn (): array => (new AccountPostsResource($posts->for(
                    $account,
                    $from,
                    $to,
                    $timezone,
                    $this->sortKey($request, $posts, $account),
                    (string) $request->string('dir', 'desc'),
                    $request->integer('per_page', PostList::DEFAULT_PER_PAGE),
                    $request->integer('page', 1),
                )))->resolve()),
        ]);
    }

    /**
     * A URL outlives a metric catalogue: a bookmark, a shared link or a switch
     * to an account on another platform all carry a sort key the account may
     * not declare. REST answers that with a 422, but a page whose deferred prop
     * 422s shows the reader an error instead of their posts, so an unsortable
     * key falls back to the default and the payload's `sort` block says which
     * key was actually applied.
     */
    private function sortKey(Request $request, PostList $posts, Account $account): string
    {
        $sort = (string) $request->string('sort', PostList::DEFAULT_SORT);

        return in_array($sort, $posts->sortableKeys($account), true) ? $sort : PostList::DEFAULT_SORT;
    }

    /**
     * The page used to take repeated `account_ids[]`. A bookmarked multi-select
     * URL collapses to its first account rather than 404ing or silently
     * showing something the link did not ask for.
     */
    private function legacyRedirect(Request $request): ?RedirectResponse
    {
        $legacy = collect((array) $request->query('account_ids', []))->filter()->values();

        if ($legacy->isEmpty()) {
            return null;
        }

        return redirect()->route('analytics', [
            ...$request->except('account_ids'),
            'account_id' => (int) $legacy->first(),
        ]);
    }
}
