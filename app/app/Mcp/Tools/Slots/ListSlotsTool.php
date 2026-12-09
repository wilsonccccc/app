<?php

namespace App\Mcp\Tools\Slots;

use App\Http\Resources\SlotResource;
use App\Models\Space;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('List all recurring weekly scheduling slots for a space, ordered by day and time.')]
class ListSlotsTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $data = $request->validate(
            ['space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')]],
            ['space_id.exists' => 'Space not found.'],
        );

        $space = Space::find($data['space_id']);

        if (! Gate::allows('view', $space)) {
            return Response::error('You do not have access to this space.');
        }

        $slots = $space->slots()->orderBy('day_of_week')->orderBy('time')->get();

        return Response::text(json_encode([
            'data' => SlotResource::collection($slots)->resolve(),
        ]));
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\Contracts\JsonSchema\JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'space_id' => $schema->integer()
                ->required()
                ->description('The ID of the space to list slots for.'),
        ];
    }
}
