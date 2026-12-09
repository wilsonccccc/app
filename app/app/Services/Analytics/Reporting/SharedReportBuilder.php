<?php

namespace App\Services\Analytics\Reporting;

use App\Models\Account;
use App\Models\SharedReport;
use App\Support\Branding;

/**
 * Everything a shared report link renders, assembled from the surfaces that
 * already exist.
 *
 * There is no metric logic here, and there must never be. The page, REST, MCP
 * and the CSV all read {@see AccountReport} and {@see PostList}; a fifth
 * surface computing its own figures is how the one artefact that leaves the
 * product ends up disagreeing with the app it came from. This class chooses
 * accounts and a range, then hands both to the same two services.
 *
 * Sections are per account and are never summed. The whole analytics layer is
 * built on the position that an Instagram view and a Facebook reach are
 * different things, so a client report that added them up would be the one
 * place the product contradicts itself — in front of the client.
 */
class SharedReportBuilder
{
    use SelectsReportAccount;

    /**
     * Enough rows that a month of posting is visible without the page becoming
     * a database dump. The shared report has no pagination controls by design:
     * a client-facing artefact that hides its tail behind a Next button is one
     * the client will not click.
     */
    private const POSTS_PER_PAGE = PostList::MAX_PER_PAGE;

    public function __construct(
        private readonly AccountReport $report,
        private readonly PostList $posts,
    ) {}

    /**
     * @return array{
     *     report: SharedReport,
     *     branding: Branding,
     *     space: string,
     *     timezone: string,
     *     from: string,
     *     to: string,
     *     sections: list<array{account: Account, report: array<string, mixed>, posts: array<string, mixed>}>,
     * }
     */
    public function build(SharedReport $report): array
    {
        $space = $report->space;
        $timezone = $space->timezone ?? 'UTC';
        [$from, $to] = $report->range();

        $accounts = $report->selectAccounts($this->reportableAccounts($space));

        $sections = $accounts
            ->map(fn (Account $account): array => [
                'account' => $account,
                'report' => $this->report->cached($account, $from, $to, $timezone),
                'posts' => $this->posts->for(
                    $account,
                    $from,
                    $to,
                    $timezone,
                    PostList::DEFAULT_SORT,
                    'desc',
                    self::POSTS_PER_PAGE,
                    1,
                ),
            ])
            ->values()
            ->all();

        return [
            'report' => $report,
            'branding' => $space->effectiveBranding(),
            'space' => $space->name,
            'timezone' => $timezone,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'sections' => $sections,
        ];
    }
}
