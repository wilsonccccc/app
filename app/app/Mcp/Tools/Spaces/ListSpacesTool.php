<?php

namespace App\Mcp\Tools\Spaces;

use App\Http\Resources\SpaceResource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('List all spaces accessible to the authenticated user (owned and member-of), ordered by name.')]
class ListSpacesTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $spaces = $request->user()->accessibleSpaces()->with('organization')->orderBy('name')->get();

        return Response::text(json_encode([
            'data' => SpaceResource::collection($spaces)->resolve(),
        ]));
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, \Illuminate\Contracts\JsonSchema\JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
