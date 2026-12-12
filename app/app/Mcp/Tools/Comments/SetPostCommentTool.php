<?php

namespace App\Mcp\Tools\Comments;

use App\Enums\ScheduledCommentStatus;
use App\Http\Resources\ScheduledCommentResource;
use App\Mcp\Tools\Concerns\ChargesPublishBudget;
use App\Mcp\Tools\Concerns\FindsPostInSpace;
use App\Rules\CommentContentLength;
use App\Services\Posts\FollowUpComments;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Description('Add a follow-up comment to a post, or change the one it has. The comment is posted under the post some minutes after it goes live. A post has one follow-up comment. Works on Threads, Instagram, Facebook, and LinkedIn, and only for the person who wrote the post.')]
class SetPostCommentTool extends Tool
{
    use ChargesPublishBudget;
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

        $user = $request->user();
        $current = $post->scheduledComments()
            ->whereIn('status', [ScheduledCommentStatus::Pending, ScheduledCommentStatus::Scheduled])
            ->first();

        $length = new CommentContentLength(CommentContentLength::for($post->account->social));
        $input = [
            'content' => $request->get('content'),
            'delay_minutes' => $request->get('delay_minutes'),
        ];

        if ($current !== null) {
            if ($current->user_id !== $user->id) {
                return Response::error('Only the person who wrote a comment can change it.');
            }

            $changes = validator(array_filter($input, fn ($value) => $value !== null), [
                'content' => ['sometimes', 'string', $length],
                'delay_minutes' => ['sometimes', 'integer', 'min:1', 'max:10080'],
            ])->validate();

            if ($changes === []) {
                return Response::error('Send the content or the delay to change.');
            }

            return $this->respond($comments->edit($current, $changes));
        }

        if ($post->user_id !== $user->id) {
            return Response::error('Only the person who wrote a post can add a comment to it.');
        }

        $validated = validator($input, [
            'content' => ['required', 'string', $length],
            'delay_minutes' => ['required', 'integer', 'min:1', 'max:10080'],
        ])->validate();

        // REST adds a comment behind `throttle:publish`, and changes one without it.
        if (($retryAfter = $this->chargePublishBudget($request)) !== null) {
            return Response::error("Too many comments added. Try again in {$retryAfter} seconds.");
        }

        try {
            return $this->respond($comments->attach($post, $user, $validated['content'], $validated['delay_minutes']));
        } catch (HttpException $e) {
            return Response::error($e->getMessage());
        }
    }

    private function respond(mixed $comment): Response
    {
        return Response::text(json_encode([
            'data' => (new ScheduledCommentResource($comment))->resolve(),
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
                ->description('The ID of the post the comment goes under.'),
            'content' => $schema->string()
                ->description('The comment text. Required for a new comment. Leave it out to change only the delay.'),
            'delay_minutes' => $schema->integer()
                ->min(1)
                ->max(10080)
                ->description('Minutes to wait after the post goes live, from 1 to 10080 (seven days). Required for a new comment. Leave it out to change only the text.'),
        ];
    }
}
