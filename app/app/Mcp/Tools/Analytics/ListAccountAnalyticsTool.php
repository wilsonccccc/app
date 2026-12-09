<?php

namespace App\Mcp\Tools\Analytics;

use App\Http\Resources\Analytics\AccountReportSummaryResource;
use App\Models\Space;
use App\Services\Analytics\AnalyticsRange;
use App\Services\Analytics\Reporting\AccountReport;
use App\Services\Analytics\Reporting\SelectsReportAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description(
    'List one analytics summary row per connected account in a space. This is the discovery call: '.
    'make it before asking for a full report, because analytics are per-account and per-platform and '.
    'you need an account_id. Rows are never merged — each carries its own collection state (ok, '.
    'partial, paused, disconnected, unsupported, never_collected), its own headline metric and its '.
    "own totals in that platform's vocabulary, so an account that is paused or disconnected is ".
    'visible instead of being folded into a number. Never add or compare metrics across rows; '.
    'drill into one account with get-account-analytics-tool for its full report, or with '.
    'list-account-posts-tool for the posts it published in the range, sortable by any metric. '.
    'Defaults to the last 7 days in the organization timezone.'
)]
class ListAccountAnalyticsTool extends Tool
{
    use SelectsReportAccount;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request, AccountReport $report): Response
    {
        $data = $request->validate(
            [
                'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
                'from' => ['sometimes', 'date'],
                'to' => ['sometimes', 'date'],
            ],
            [
                'space_id.exists' => 'Space not found.',
                'from.date' => 'The from parameter must be a date, for example 2026-07-01.',
                'to.date' => 'The to parameter must be a date, for example 2026-07-31.',
            ],
        );

        $space = Space::find($data['space_id']);

        if (! Gate::allows('view', $space)) {
            return Response::error('You do not have access to this space.');
        }

        $timezone = $space->timezone ?? 'UTC';

        [$from, $to] = AnalyticsRange::parse($data['from'] ?? null, $data['to'] ?? null, $timezone);

        $summaries = $report->summaries($this->reportableAccounts($space), $from, $to, $timezone);

        return Response::text(json_encode([
            'data' => AccountReportSummaryResource::collection($summaries)->resolve(),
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
                ->description('The ID of the space to list account analytics for.'),
            'from' => $schema->string()
                ->description('Start of the reporting window as a date, e.g. 2026-07-01. Resolved in the organization timezone. Defaults to 6 days ago.'),
            'to' => $schema->string()
                ->description('End of the reporting window as a date, e.g. 2026-07-31. Resolved in the organization timezone. Defaults to today.'),
        ];
    }
}
