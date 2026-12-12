<?php

namespace App\Mcp\Tools\Posts;

use App\Http\Requests\Posts\UpdatePostRules;
use App\Http\Resources\PostResource;
use App\Mcp\Tools\Concerns\ChargesPublishBudget;
use App\Mcp\Tools\Concerns\DescribesPostFields;
use App\Mcp\Tools\Concerns\FindsPostInSpace;
use App\Services\Posts\PostUpdater;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Description('Change a post that has not gone out yet: its content, media, thread replies, schedule, or per-platform metadata. Only the fields you send are changed. Works on drafts, scheduled posts, and posts that failed, and only for the person who wrote the post.')]
class UpdatePostTool extends Tool
{
    use ChargesPublishBudget;
    use DescribesPostFields;
    use FindsPostInSpace;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request, PostUpdater $updater): Response
    {
        if (($retryAfter = $this->chargePublishBudget($request)) !== null) {
            return Response::error("Too many posts changed. Try again in {$retryAfter} seconds.");
        }

        [$space, $post] = $this->findPostInSpace($request);

        if (! Gate::allows('editPosts', $space)) {
            return Response::error('You cannot edit posts in this space.');
        }

        if (! $space->accounts()->whereKey($post->account_id)->exists()) {
            return Response::error('Post does not belong to this space.');
        }

        $user = $request->user();

        if ($post->user_id !== $user->id) {
            return Response::error('Only the person who wrote a post can change it.');
        }

        if (! UpdatePostRules::editable($post, $user)) {
            return Response::error("This post is {$post->status->name} and can no longer be changed.");
        }

        $input = Arr::except($request->all(), ['space_id', 'post_id']);

        if ($input === []) {
            return Response::error('Send at least one field to change.');
        }

        $validated = Validator::make(
            $input,
            UpdatePostRules::rules($post, $input),
            UpdatePostRules::messages($post->account->social),
        )->after(UpdatePostRules::after($post, $input))->validate();

        try {
            $updater->update($post, $space, $user, $validated, array_key_exists('metadata', $input));
        } catch (AuthorizationException) {
            return Response::error('You cannot publish or schedule posts in this space. Change the post without is_draft, and ask a reviewer to approve it.');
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
                ->description('The ID of the post to change.'),
            'content' => $schema->string()
                ->description('New post content. Per-platform length limit: x 280, threads/pinterest 500, instagram/tiktok 2200, linkedin 3000, youtube 5000, facebook 63206.'),
            'at' => $schema->integer()
                ->description('New publish time as a millisecond timestamp. On its own it moves a scheduled post. Send it with is_draft=false to schedule a draft.'),
            'is_draft' => $schema->boolean()
                ->description('true turns the post back into a draft. false schedules it for `at`, or PUBLISHES IT IMMEDIATELY when `at` is left out. Leave it out to keep the current status.'),
            'media' => $this->mediaSchema($schema)
                ->description('Replaces every attachment on the post. Leave it out to keep the current media.'),
            'children' => $this->childrenSchema($schema)
                ->description('Replaces every thread reply, in order. Leave it out to keep the current replies.'),
            'metadata' => $this->metadataSchema($schema)
                ->description('Replaces every per-platform setting on the post, so send the ones to keep as well. Leave it out to keep the current settings.'),
        ];
    }
}
