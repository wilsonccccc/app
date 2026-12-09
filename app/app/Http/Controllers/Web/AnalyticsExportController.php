<?php

namespace App\Http\Controllers\Web;

use App\Enums\Analytics\MetricScope;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\AnalyticsRange;
use App\Services\Analytics\Metrics\MetricDefinition;
use App\Services\Analytics\Metrics\MetricSet;
use App\Services\Analytics\Reporting\CollectionStatus;
use App\Services\Analytics\Reporting\SelectsReportAccount;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The analytics CSV, one account at a time.
 *
 * It used to default to every account in the space and build its columns from
 * the union of whatever keys turned up in the rows, which put Instagram likes
 * and Facebook's Like-reaction-only count under one "likes" heading. The
 * columns are the account's declared post metrics now, so a header means
 * exactly one thing and the file has the same shape whether or not a given
 * metric happened to be collected in the range.
 *
 * The numbers pass the same health gate as every other surface. This file is
 * the one that leaves the product: a Facebook Page whose `reach` is flagged
 * metric_deprecated reads "—" on its KPI tile and null over REST, and the
 * export beside them used to read the stale figure straight out of the stored
 * blob — so the one artefact a customer forwards as the source of truth was
 * the only one quoting numbers Meta no longer reports.
 */
class AnalyticsExportController extends Controller
{
    use SelectsReportAccount;

    public function __invoke(Request $request, AnalyticsManager $manager, CollectionStatus $collection): StreamedResponse
    {
        $space = $request->attributes->get('space');
        Gate::authorize('view', $space);

        $accounts = $this->reportableAccounts($space);
        $account = $this->selectAccountOrFail($accounts, $this->requestedAccountId($request));

        $timezone = $space->timezone ?? 'UTC';
        [$from, $to] = AnalyticsRange::parse($request->query('from'), $request->query('to'), $timezone);

        $set = $account === null ? null : $manager->metricSet($account);
        $metrics = $set?->postMetrics() ?? [];
        $health = $account === null ? [] : $this->health($collection, $account, $set, $metrics);

        $filename = $this->filename($account, $from, $to);

        return response()->streamDownload(function () use ($account, $metrics, $health, $from, $to, $timezone) {
            $out = fopen('php://output', 'w');

            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_merge(
                ["published_at ({$timezone})", 'account', 'platform', 'content'],
                array_map(fn (MetricDefinition $metric): string => $this->header($metric, $health), $metrics),
            ), escape: '\\');

            if ($account !== null) {
                $this->writeRows($out, $account, $metrics, $health, $from, $to, $timezone);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Each declared post metric's health, resolved once for the whole file.
     *
     * Once, not per row: writeRows() streams a lazy cursor that can cover
     * thousands of posts, and the answer is a property of the account rather
     * than of the post — every row would get the identical verdict at the cost
     * of a health lookup each.
     *
     * A Paused metric keeps serving its stored value here exactly as it does on
     * the page: collection is switched off, but what was already collected
     * genuinely happened. Blanking it would delete real history from the export
     * over a config flag.
     *
     * @param  list<MetricDefinition>  $metrics
     * @return array<string, array{serves: bool, reason: string|null}>
     */
    private function health(CollectionStatus $collection, Account $account, ?MetricSet $set, array $metrics): array
    {
        $state = $collection->for($account, $set)['state'];
        $health = [];

        foreach ($metrics as $metric) {
            $status = $collection->forMetric($account, $metric->key, $state, MetricScope::Post);

            $health[$metric->key] = [
                'serves' => $status['status']->servesValue(),
                'reason' => $status['reason'],
            ];
        }

        return $health;
    }

    /**
     * A gated column says so in its heading.
     *
     * A CSV has no room for the "—" plus reason the page puts in the cell, and
     * a bare empty cell is the one thing this whole layer exists to avoid: a
     * reader cannot tell "the platform never reported this" from "this was
     * zero". Naming the reason in the header — `Reach (unavailable:
     * metric_deprecated)` — costs nothing machine-readable, since the row stays
     * one field per column and the column count is unchanged, and it travels
     * with the file the way a banner on the page does not.
     *
     * @param  array<string, array{serves: bool, reason: string|null}>  $health
     */
    private function header(MetricDefinition $metric, array $health): string
    {
        $entry = $health[$metric->key] ?? null;

        if ($entry === null || $entry['serves']) {
            return $metric->label;
        }

        return sprintf('%s (unavailable: %s)', $metric->label, $entry['reason'] ?? 'unknown');
    }

    /**
     * The account is named in the filename because a download outlives the page
     * it came from. `analytics-2026-07-01-to-2026-07-31.csv` names no account,
     * so a space with five of them produces five indistinguishable files and
     * the wrong one is impossible to spot once forwarded.
     *
     * The display name is slugged to keep it safe on every filesystem, and
     * falls back to the id when it slugs to nothing — a handle written entirely
     * in a non-latin script.
     */
    private function filename(?Account $account, Carbon $from, Carbon $to): string
    {
        $token = $account === null
            ? ''
            : (Str::slug($account->display_name) ?: 'account-'.$account->id).'-';

        return sprintf('analytics-%s%s-to-%s.csv', $token, $from->toDateString(), $to->toDateString());
    }

    /**
     * @param  resource  $out
     * @param  list<MetricDefinition>  $metrics
     * @param  array<string, array{serves: bool, reason: string|null}>  $health
     */
    private function writeRows(
        mixed $out,
        Account $account,
        array $metrics,
        array $health,
        Carbon $from,
        Carbon $to,
        string $timezone,
    ): void {
        $posts = Post::query()
            ->where('account_id', $account->id)
            ->analyticsEligible()
            ->publishedBetween($from, $to)
            ->latest('published_at')
            ->lazy();

        foreach ($posts as $post) {
            fputcsv($out, array_merge(
                [
                    $post->published_at->copy()->setTimezone($timezone)->toDateTimeString(),
                    $this->sanitizeCell($account->display_name),
                    $account->social,
                    $this->sanitizeCell(str($post->content ?? '')->squish()->limit(200)->toString()),
                ],
                array_map(
                    fn (MetricDefinition $metric): int|float|string => $this->cell($post->analytics, $metric, $health),
                    $metrics,
                ),
            ), escape: '\\');
        }
    }

    /**
     * One metric's cell for one post.
     *
     * A metric whose health serves no value is written empty even when the
     * stored blob still holds the last number the platform gave: that figure is
     * the exact thing the page refuses to show, and a spreadsheet column full
     * of confident stale numbers is worse than a gap, because it is quotable.
     * A key the platform simply did not return for this post is empty too, so a
     * genuine zero remains the only thing written as `0`.
     *
     * @param  array<string, int|float|string>|null  $analytics
     * @param  array<string, array{serves: bool, reason: string|null}>  $health
     */
    private function cell(?array $analytics, MetricDefinition $metric, array $health): int|float|string
    {
        if (! ($health[$metric->key]['serves'] ?? false)) {
            return '';
        }

        return $analytics[$metric->key] ?? '';
    }

    /**
     * The page moved to a single `account_id`, but this URL is an `<a href>`
     * download: redirecting a bookmarked multi-select link the way the page
     * does would break the download, so its first account is read directly.
     *
     * Whatever comes out of here is resolved strictly — an id from another
     * space, or one deleted since the link was written, 404s instead of
     * exporting the space's default account under a filename that would now
     * name it correctly and still not be the account that was asked for.
     */
    private function requestedAccountId(Request $request): mixed
    {
        $legacy = collect((array) $request->query('account_ids', []))->filter()->values();

        return $request->query('account_id') ?? $legacy->first();
    }

    /**
     * Prefix cells that spreadsheet apps would evaluate as formulas
     * (=, +, -, @, tab, CR) so exported user content stays inert.
     */
    private function sanitizeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
