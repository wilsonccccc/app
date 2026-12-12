<?php

namespace App\Mcp\Tools\Posts;

use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Models\Space;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Get a single post by ID, including its account, thread replies, and media.')]
class GetPostTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $data = $request->validate(
            [
                'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
                'post_id' => ['required', 'integer', Rule::exists('posts', 'id')],
            ],
            [
                'space_id.exists' => 'Space not found.',
                'post_id.exists' => 'Post not found.',
            ],
        );

        $space = Space::find($data['space_id']);

        if (! Gate::allows('view', $space)) {
            return Response::error('You do not have access to this space.');
        }

        $post = Post::find($data['post_id']);

        if (! Gate::allows('view', $post)) {
            return Response::error('You do not have access to this post.');
        }

        if (! $space->accounts()->whereKey($post->account_id)->exists()) {
            return Response::error('Post does not belong to this space.');
        }

        $post->load(['account', 'children.media', 'scheduledComments', 'media']);

        return Response::text(json_encode([
            'data' => (new PostResource($post))->resolve(),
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
                ->description('The ID of the space the post belongs to.'),
            'post_id' => $schema->integer()
                ->required()
                ->description('The ID of the post to fetch.'),
        ];
    }
}
