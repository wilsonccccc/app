<?php

namespace App\Mcp\Tools\Slots;

use App\Models\Space;
use App\Services\Posts\FreeSlots;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description("List the next free posting times in a space, soonest first, up to nine. A time is free when it is in the space's weekly slots and no scheduled post has taken it. Pass a `timestamp_ms` as `at` to create-posts-tool or update-post-tool to schedule a post in that slot. Empty when the space has no slots.")]
class ListFreeSlotsTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request, FreeSlots $slots): Response
    {
        $data = $request->validate(
            ['space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')]],
            ['space_id.exists' => 'Space not found.'],
        );

        $space = Space::find($data['space_id']);

        if (! Gate::allows('view', $space)) {
            return Response::error('You do not have access to this space.');
        }

        return Response::text(json_encode(['data' => $slots->upcoming($space)]));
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
                ->description('The ID of the space to list free posting times for.'),
        ];
    }
}
