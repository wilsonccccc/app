<?php

namespace App\Mcp\Tools\Analytics;

use App\Http\Resources\Analytics\AccountReportResource;
use App\Models\Space;
use App\Services\Analytics\AnalyticsRange;
use App\Services\Analytics\Reporting\AccountReport;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description(
    "Get one connected account's full analytics report for a date range: the platform's metric ".
    'catalogue, totals against the previous window, the interaction score, rates, the daily series '.
    'and audience history. Analytics are per-account and per-platform: '.
    'metric names differ between platforms — Threads counts `views`, Instagram counts `reach` — so '.
    'read the `definition`, `unit` and `scope` each metric carries in the payload rather than '.
    'assuming what a name means, and never sum or compare metrics across accounts. Check '.
    '`collection.state` before trusting a number, and treat a null value as "not collected", not zero. '.
    'This report describes the account, not its individual posts: for the posts themselves — every one '.
    'in the range, paginated and sortable by any metric, which is how you now get the top posts — call '.
    'list-account-posts-tool. Call list-account-analytics-tool first to discover the accounts in a '.
    'space. Defaults to the last 7 days in the organization timezone.'
)]
class GetAccountAnalyticsTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request, AccountReport $report): Response
    {
        $data = $request->validate(
            [
                'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
                'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')],
                'from' => ['sometimes', 'date'],
                'to' => ['sometimes', 'date'],
            ],
            [
                'space_id.exists' => 'Space not found.',
                'account_id.exists' => 'Account not found.',
                'from.date' => 'The from parameter must be a date, for example 2026-07-01.',
                'to.date' => 'The to parameter must be a date, for example 2026-07-31.',
            ],
        );

        $space = Space::find($data['space_id']);

        if (! Gate::allows('view', $space)) {
            return Response::error('You do not have access to this space.');
        }

        $account = $space->accounts()->whereKey($data['account_id'])->first();

        if ($account === null) {
            return Response::error('Account does not belong to this space.');
        }

        $timezone = $space->timezone ?? 'UTC';

        [$from, $to] = AnalyticsRange::parse($data['from'] ?? null, $data['to'] ?? null, $timezone);

        $resource = new AccountReportResource($report->cached($account, $from, $to, $timezone));

        return Response::text(json_encode([
            'data' => $resource->resolve(),
        ]));
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'space_id' => $schema->integer()
                ->required()
                ->description('The ID of the space the account belongs to.'),
            'account_id' => $schema->integer()
                ->required()
                ->description('The ID of the connected account to report on. Must belong to the space. Discover it with list-account-analytics-tool.'),
            'from' => $schema->string()
                ->description('Start of the reporting window as a date, e.g. 2026-07-01. Resolved in the organization timezone. Defaults to 6 days ago.'),
            'to' => $schema->string()
                ->description('End of the reporting window as a date, e.g. 2026-07-31. Resolved in the organization timezone. Defaults to today.'),
        ];
    }
}
