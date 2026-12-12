<?php

namespace App\Mcp\Tools\Posts;

use App\Mcp\Tools\Concerns\FindsPostInSpace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Delete a post from Zilfu, along with its thread replies. A scheduled post will not go out. A post that is already published stays on the social network. This cannot be undone.')]
class DeletePostTool extends Tool
{
    use FindsPostInSpace;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        [$space, $post] = $this->findPostInSpace($request);

        if (! Gate::allows('delete', $post)) {
            return Response::error('You cannot delete this post.');
        }

        if (! $space->accounts()->whereKey($post->account_id)->exists()) {
            return Response::error('Post does not belong to this space.');
        }

        $post->delete();

        return Response::text('Post deleted.');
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
                ->description('The ID of the post to delete.'),
        ];
    }
}
