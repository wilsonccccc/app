<?php

namespace App\Mcp\Tools\Media;

use App\Enums\MediaUploadSessionStatus;
use App\Models\MediaUploadSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Create an upload session and return a one-time URL the user can open to drag-and-drop media. Share the URL with the user, then call get-upload with the returned token after they confirm.')]
class RequestUploadTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $session = MediaUploadSession::create([
            'user_id' => $request->user()->id,
            'status' => MediaUploadSessionStatus::Pending,
            'items' => [],
            'expires_at' => now()->addHour(),
        ]);

        return Response::text(json_encode([
            'data' => [
                'token' => $session->id,
                'url' => route('uploads.show', ['session' => $session->id]),
                'expires_at' => $session->expires_at->toIso8601String(),
            ],
        ]));
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
