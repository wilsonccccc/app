<?php

namespace App\Mcp\Tools\Accounts;

use App\Http\Resources\AccountResource;
use App\Models\Space;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('List all connected social accounts for a space, ordered by display name.')]
class ListAccountsTool extends Tool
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

        $accounts = $space->accounts()->orderBy('display_name')->get();

        return Response::text(json_encode([
            'data' => AccountResource::collection($accounts)->resolve(),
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
                ->description('The ID of the space to list accounts for.'),
        ];
    }
}
