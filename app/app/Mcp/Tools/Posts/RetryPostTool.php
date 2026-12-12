<?php

namespace App\Mcp\Tools\Posts;

use App\Enums\PostStatus;
use App\Http\Resources\PostResource;
use App\Mcp\Tools\Concerns\ChargesPublishBudget;
use App\Mcp\Tools\Concerns\FindsPostInSpace;
use App\Services\Posts\PostRetrier;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Description('Publish a failed post again, right away. Works on posts with the status Error, and only for the person who wrote the post. Thread replies that already went out are skipped.')]
class RetryPostTool extends Tool
{
    use ChargesPublishBudget;
    use FindsPostInSpace;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request, PostRetrier $retrier): Response
    {
        if (($retryAfter = $this->chargePublishBudget($request)) !== null) {
            return Response::error("Too many posts published. Try again in {$retryAfter} seconds.");
        }

        [$space, $post] = $this->findPostInSpace($request);

        if (! Gate::allows('publishPosts', $space)) {
            return Response::error('You cannot publish posts in this space.');
        }

        if (! $space->accounts()->whereKey($post->account_id)->exists()) {
            return Response::error('Post does not belong to this space.');
        }

        if ($post->user_id !== $request->user()->id) {
            return Response::error('Only the person who wrote a post can retry it.');
        }

        if ($post->parent_id !== null) {
            return Response::error('This is a thread reply. Retry the first post of the thread instead.');
        }

        if ($post->status !== PostStatus::Error) {
            return Response::error("Only failed posts can be retried. This post is {$post->status->name}.");
        }

        try {
            $retrier->retry($post);
        } catch (HttpException $e) {
            return Response::error($e->getMessage());
        }

        $post->load(['account', 'children.media', 'media']);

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
                ->description('The ID of the failed post.'),
        ];
    }
}
