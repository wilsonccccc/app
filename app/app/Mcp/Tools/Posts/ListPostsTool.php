<?php

namespace App\Mcp\Tools\Posts;

use App\Enums\PostStatus;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Models\Space;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('List posts in a space. Supports filtering by status, account, and date range, plus paginated results matching the HTTP API.')]
class ListPostsTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $statusNames = collect(PostStatus::cases())->pluck('name')->all();

        $data = $request->validate(
            [
                'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
                'status' => ['sometimes', 'string', Rule::in($statusNames)],
                'account_id' => ['sometimes', 'integer'],
                'from' => ['sometimes', 'integer'],
                'to' => ['sometimes', 'integer'],
                'page' => ['sometimes', 'integer', 'min:1'],
                'per_page' => ['sometimes', 'integer', 'min:1'],
            ],
            [
                'space_id.exists' => 'Space not found.',
                'status.in' => 'Status must be one of: '.implode(', ', $statusNames).'.',
            ],
        );

        $space = Space::find($data['space_id']);

        if (! Gate::allows('view', $space)) {
            return Response::error('You do not have access to this space.');
        }

        $accountIds = $space->accounts()->pluck('id');

        if (isset($data['account_id']) && ! $accountIds->contains($data['account_id'])) {
            return Response::error('Account does not belong to this space.');
        }

        $status = isset($data['status']) ? constant(PostStatus::class.'::'.$data['status'])->value : null;
        $from = isset($data['from']) ? Carbon::createFromTimestampMs($data['from']) : null;
        $to = isset($data['to']) ? Carbon::createFromTimestampMs($data['to']) : null;
        $perPage = min($data['per_page'] ?? 15, 200);
        $page = $data['page'] ?? 1;

        $paginator = Post::query()
            ->whereIn('account_id', $accountIds)
            ->whereNull('parent_id')
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->when(isset($data['account_id']), fn ($q) => $q->where('account_id', $data['account_id']))
            ->when($from !== null, fn ($q) => $q->where(function ($q) use ($from) {
                $q->where('scheduled_at', '>=', $from)->orWhere('published_at', '>=', $from);
            }))
            ->when($to !== null, fn ($q) => $q->where(function ($q) use ($to) {
                $q->where('scheduled_at', '<=', $to)->orWhere('published_at', '<=', $to);
            }))
            ->with(['account', 'children.media', 'media'])
            ->latest('scheduled_at')
            ->paginate($perPage, ['*'], 'page', $page);

        return Response::text(json_encode([
            'data' => PostResource::collection($paginator)->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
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
                ->description('The ID of the space to list posts for.'),
            'status' => $schema->string()
                ->enum(collect(PostStatus::cases())->pluck('name')->all())
                ->description('Filter by post status.'),
            'account_id' => $schema->integer()
                ->description('Filter to posts on a single account. Must belong to the space.'),
            'from' => $schema->integer()
                ->description('Lower bound (inclusive) for scheduled_at OR published_at, as a millisecond timestamp.'),
            'to' => $schema->integer()
                ->description('Upper bound (inclusive) for scheduled_at OR published_at, as a millisecond timestamp.'),
            'page' => $schema->integer()
                ->description('Page number (1-indexed). Defaults to 1.'),
            'per_page' => $schema->integer()
                ->description('Items per page. Defaults to 15, capped at 200.'),
        ];
    }
}
