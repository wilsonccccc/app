<?php

namespace App\Mcp\Tools\Comments;

use App\Enums\ScheduledCommentStatus;
use App\Mcp\Tools\Concerns\FindsPostInSpace;
use App\Services\Posts\FollowUpComments;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Description('Cancel the follow-up comment of a post before it is posted. The post itself is not changed. A comment that already went out stays on the social network.')]
class DeletePostCommentTool extends Tool
{
    use FindsPostInSpace;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request, FollowUpComments $comments): Response
    {
        [$space, $post] = $this->findPostInSpace($request);

        if (! Gate::allows('editPosts', $space)) {
            return Response::error('You cannot edit posts in this space.');
        }

        if (! $space->accounts()->whereKey($post->account_id)->exists()) {
            return Response::error('Post does not belong to this space.');
        }

        $comment = $post->scheduledComments()
            ->whereNotIn('status', [ScheduledCommentStatus::Cancelled, ScheduledCommentStatus::Error])
            ->first();

        if ($comment === null) {
            return Response::error('This post has no follow-up comment.');
        }

        if ($comment->user_id !== $request->user()->id) {
            return Response::error('Only the person who wrote a comment can cancel it.');
        }

        try {
            $comments->cancel($comment);
        } catch (HttpException $e) {
            return Response::error($e->getMessage());
        }

        return Response::text('Comment cancelled.');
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
                ->description('The ID of the post whose comment to cancel.'),
        ];
    }
}
