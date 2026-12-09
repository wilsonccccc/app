<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\AnalyticsPostsRequest;
use App\Http\Requests\Analytics\AnalyticsReportRequest;
use App\Http\Resources\Analytics\AccountPostsResource;
use App\Http\Resources\Analytics\AccountReportResource;
use App\Http\Resources\Analytics\AccountReportSummaryResource;
use App\Models\Account;
use App\Models\Space;
use App\Services\Analytics\AnalyticsRange;
use App\Services\Analytics\Reporting\AccountReport;
use App\Services\Analytics\Reporting\PostList;
use App\Services\Analytics\Reporting\SelectsReportAccount;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Analytics over REST, one account at a time.
 *
 * Every number comes from AccountReport, the same service the Inertia page and
 * the MCP tools read, so the three surfaces cannot drift. There is no
 * cross-account roll-up here and no `include` parameter: the index lists each
 * account's own summary row and the show endpoint returns that account's whole
 * report, which is what makes pooling two platforms' incompatible metrics
 * impossible rather than merely discouraged.
 *
 * Read-only members can call both. Analytics is a read surface, so these routes
 * sit outside the `writer` group deliberately.
 */
class AnalyticsController extends Controller
{
    use SelectsReportAccount;

    /**
     * List analytics summaries.
     *
     * One compact row per account in the space — never merged — so a caller can
     * see each account's collection health before drilling into one of them.
     * Defaults to the last 7 days in the organization timezone.
     */
    public function index(AnalyticsReportRequest $request, Space $space, AccountReport $report): AnonymousResourceCollection
    {
        Gate::authorize('view', $space);

        [$from, $to, $timezone] = $this->window($request, $space);

        $summaries = $report->summaries($this->reportableAccounts($space), $from, $to, $timezone);

        return AccountReportSummaryResource::collection($summaries);
    }

    /**
     * Get an account's analytics report.
     *
     * The full report for one connected account: its metric catalogue, totals,
     * interaction score, rates, publish-date series, audience history and best
     * times. Individual posts have their own endpoint. Defaults to the last 7
     * days in the organization timezone.
     */
    public function show(AnalyticsReportRequest $request, Space $space, Account $account, AccountReport $report): AccountReportResource
    {
        Gate::authorize('view', $space);

        $account = $space->accounts()->findOrFail($account->id);

        [$from, $to, $timezone] = $this->window($request, $space);

        return new AccountReportResource($report->cached($account, $from, $to, $timezone));
    }

    /**
     * List an account's posts with their metrics.
     *
     * Every post the account published in the range, paginated, one row per
     * post, with a column for each metric the platform declares. Order it by
     * `sort` — `published_at`, `interactions` or any declared metric key — and
     * `dir`; a key this account does not declare is a 422 naming the ones it
     * does. Defaults to the last 7 days in the organization timezone, newest first,
     * 20 per page.
     */
    public function posts(AnalyticsPostsRequest $request, Space $space, Account $account, PostList $posts): AccountPostsResource
    {
        Gate::authorize('view', $space);

        $account = $space->accounts()->findOrFail($account->id);

        [$from, $to, $timezone] = $this->window($request, $space);

        $validated = $request->validated();

        return new AccountPostsResource($posts->for(
            $account,
            $from,
            $to,
            $timezone,
            $validated['sort'] ?? PostList::DEFAULT_SORT,
            $validated['dir'] ?? 'desc',
            (int) ($validated['per_page'] ?? PostList::DEFAULT_PER_PAGE),
            (int) ($validated['page'] ?? 1),
        ));
    }

    /**
     * The reporting window, resolved in the organization timezone so "today" means the
     * same day here as it does on the page and in the CSV.
     *
     * @return array{0: \Carbon\Carbon, 1: \Carbon\Carbon, 2: string}
     */
    private function window(AnalyticsReportRequest $request, Space $space): array
    {
        $validated = $request->validated();
        $timezone = $space->timezone ?? 'UTC';

        [$from, $to] = AnalyticsRange::parse($validated['from'] ?? null, $validated['to'] ?? null, $timezone);

        return [$from, $to, $timezone];
    }
}
