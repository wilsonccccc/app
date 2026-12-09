<?php

namespace App\Mcp\Tools\Analytics;

use App\Http\Resources\Analytics\AccountPostsResource;
use App\Models\Space;
use App\Services\Analytics\AnalyticsRange;
use App\Services\Analytics\Reporting\PostList;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description(
    'List every post one connected account published in a date range, one page at a time, sorted by '.
    'any metric that account reports. This replaces the report\'s old `top_posts` block: to rank, ask '.
    'for the ranking you want — the top posts by likes are the first rows of `sort=likes`, and '.
    '`per_page` bounds the page. Metric names are per-platform, so read `columns` in the payload for '.
    'the keys this account actually has and what each one counts, rather than assuming a name means '.
    'the same thing here as elsewhere. A null value means "not collected" — never zero — and each '.
    'column and cell carries its own status saying why. `sort` accepts only the keys listed in '.
    '`sort.options`; an option marked `sortable: false` is declared by the platform but has no values '.
    'to order by right now. Call list-account-analytics-tool first to discover the accounts in a space '.
    'and get-account-analytics-tool for the account-level totals. Defaults to the last 7 days in the '.
    'organization timezone, 20 posts a page, newest first — pass `sort` to rank them.'
)]
class ListAccountPostsTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request, PostList $posts): Response
    {
        $data = $request->validate(
            [
                'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
                'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')],
                'from' => ['sometimes', 'date'],
                'to' => ['sometimes', 'date'],
                'sort' => ['sometimes', 'string'],
                'dir' => ['sometimes', Rule::in(['asc', 'desc'])],
                'per_page' => ['sometimes', 'integer', 'between:'.PostList::MIN_PER_PAGE.','.PostList::MAX_PER_PAGE],
                'page' => ['sometimes', 'integer', 'min:1'],
            ],
            [
                'space_id.exists' => 'Space not found.',
                'account_id.exists' => 'Account not found.',
                'from.date' => 'The from parameter must be a date, for example 2026-07-01.',
                'to.date' => 'The to parameter must be a date, for example 2026-07-31.',
                'dir.in' => 'The dir parameter must be asc or desc.',
                'per_page.between' => 'The per_page parameter must be between 10 and 100.',
                'page.min' => 'The page parameter must be 1 or higher.',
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

        $sort = $data['sort'] ?? PostList::DEFAULT_SORT;

        /**
         * Which keys can be sorted on belongs to the account's platform, not to
         * the request, so it cannot be a validation rule. The service throws a
         * ValidationException the REST layer renders as a 422; MCP has to hand
         * the agent a sentence it can act on, naming the keys it can retry with.
         */
        $sortable = $posts->sortableKeys($account);

        if (! in_array($sort, $sortable, true)) {
            return Response::error(
                'Unknown sort key ['.$sort.']. This account sorts by: '.implode(', ', $sortable).'.'
            );
        }

        $resource = new AccountPostsResource($posts->for(
            $account,
            $from,
            $to,
            $timezone,
            $sort,
            $data['dir'] ?? 'desc',
            $data['per_page'] ?? PostList::DEFAULT_PER_PAGE,
            $data['page'] ?? 1,
        ));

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
                ->description('The ID of the connected account to list posts for. Must belong to the space. Discover it with list-account-analytics-tool.'),
            'from' => $schema->string()
                ->description('Start of the window as a date, e.g. 2026-07-01. Resolved in the organization timezone. Defaults to 6 days ago.'),
            'to' => $schema->string()
                ->description('End of the window as a date, e.g. 2026-07-31. Resolved in the organization timezone. Defaults to today.'),
            'sort' => $schema->string()
                ->description('What to order by: `published_at`, `interactions`, or any post metric key this account declares. The accepted keys come back in `sort.options`. Defaults to published_at, so pass this to rank by performance.'),
            'dir' => $schema->string()
                ->description('Order direction, `asc` or `desc`. Defaults to desc.'),
            'per_page' => $schema->integer()
                ->description('Posts per page, between 10 and 100. Defaults to 20.'),
            'page' => $schema->integer()
                ->description('Which page to return, 1-based. Defaults to 1. A page past the end returns no posts and a truthful `meta`.'),
        ];
    }
}
