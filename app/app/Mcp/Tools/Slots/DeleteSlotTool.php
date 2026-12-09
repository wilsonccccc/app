<?php

namespace App\Mcp\Tools\Slots;

use App\Models\Space;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Delete a recurring scheduling slot from a space.')]
class DeleteSlotTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $data = $request->validate(
            [
                'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
                'slot_id' => ['required', 'integer'],
            ],
            ['space_id.exists' => 'Space not found.'],
        );

        $space = Space::find($data['space_id']);

        if (! Gate::allows('update', $space)) {
            return Response::error('You do not have access to this space.');
        }

        $slot = $space->slots()->find($data['slot_id']);

        if ($slot === null) {
            return Response::error('Slot not found in this space.');
        }

        $slot->delete();

        return Response::text('Slot deleted.');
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
                ->description('The ID of the space the slot belongs to.'),
            'slot_id' => $schema->integer()
                ->required()
                ->description('The ID of the slot to delete.'),
        ];
    }
}
