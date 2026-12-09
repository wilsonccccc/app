<?php

namespace App\Mcp\Tools\Media;

use App\Models\MediaUploadSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Retrieve the media items uploaded against a session token. Returns status and an items array of {url, type} ready to forward into create-posts.')]
class GetUploadTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
        ]);

        $session = MediaUploadSession::where('id', $data['token'])
            ->where('user_id', $request->user()->id)
            ->first();

        if ($session === null) {
            return Response::error('Upload session not found.');
        }

        return Response::text(json_encode([
            'data' => [
                'status' => $session->status->value,
                'expires_at' => $session->expires_at->toIso8601String(),
                'items' => $session->items,
            ],
        ]));
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'token' => $schema->string()
                ->required()
                ->description('Upload session token returned by request-upload.'),
        ];
    }
}
