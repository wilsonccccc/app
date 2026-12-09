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

#[Description('Create one or more recurring scheduling slots in a space for the given days of the week at the given time.')]
class CreateSlotsTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $data = $request->validate(
            [
                'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
                'days_of_week' => ['required', 'array', 'min:1'],
                'days_of_week.*' => ['integer', 'between:1,7'],
                'time' => ['required', 'string', 'date_format:H:i'],
            ],
            ['space_id.exists' => 'Space not found.'],
        );

        $space = Space::find($data['space_id']);

        if (! Gate::allows('update', $space)) {
            return Response::error('You do not have access to this space.');
        }

        $slots = collect($data['days_of_week'])
            ->map(fn (int $day) => $space->slots()->firstOrCreate([
                'day_of_week' => $day,
                'time' => $data['time'],
            ]));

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
                ->description('The ID of the space to add slots to.'),
            'days_of_week' => $schema->array()
                ->items($schema->integer()->min(1)->max(7))
                ->min(1)
                ->required()
                ->description('Days of the week (1 = Monday, 7 = Sunday).'),
            'time' => $schema->string()
                ->required()
                ->description('Time in HH:MM 24-hour format.'),
        ];
    }
}
