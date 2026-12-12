<?php

namespace App\Mcp\Tools\Posts;

use App\Enums\PostCreatedWith;
use App\Enums\SpacePermission;
use App\Http\Requests\Posts\CreatePostsRules;
use App\Http\Requests\Posts\PostFieldRules;
use App\Models\Post;
use App\Models\Space;
use App\Services\PostQuota;
use App\Services\Posts\PostCreator;
use App\Services\Posts\PostReviewService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Description('Create one or more posts in a space as a cluster. Supports drafts, scheduled posts, immediate publishing, thread replies, media attachments, and per-platform metadata.')]
class CreatePostsTool extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request, PostCreator $creator, PostQuota $quota, PostReviewService $reviews): Response
    {
        if (($retryAfter = $this->chargePublishBudget($request)) !== null) {
            return Response::error("Too many posts created. Try again in {$retryAfter} seconds.");
        }

        $data = $request->validate(
            CreatePostsRules::rules(),
            CreatePostsRules::messages(),
        );

        $space = Space::find($data['space_id']);

        if (! Gate::allows('createPosts', $space)) {
            return Response::error('You do not have access to this space.');
        }

        $user = $request->user();
        $isDraft = $data['is_draft'] ?? false;
        $canPublish = $space->hasPermission($user, SpacePermission::PublishPosts);

        try {
            if (! $isDraft && ! $canPublish) {
                // Mirror PostController@store: a member who can't publish sends posts
                // into approval instead of going live. Create them as drafts (nothing
                // publishes), then submit each for its own approval carrying the
                // schedule the author chose.
                $created = $creator->create(array_merge($data, ['is_draft' => true]), $user, PostCreatedWith::Mcp);

                $at = $data['at'] ?? null;
                $scheduledAt = $at !== null ? Carbon::createFromTimestampMs($at) : null;

                foreach ($created as $post) {
                    $reviews->submit($space, $post, $user, $scheduledAt === null, $scheduledAt);
                }
            } else {
                // One post per targeted account, so a multi-account call has to fit whole.
                $needed = count($data['items']);

                if (! $isDraft && ! $quota->canCreatePosts($space->user, $needed)) {
                    return Response::error($quota->limitMessage($space->user, $needed));
                }

                $created = $creator->create($data, $user, PostCreatedWith::Mcp);
            }
        } catch (HttpException $e) {
            return Response::error($e->getMessage());
        }

        $posts = Post::query()
            ->whereIn('id', collect($created)->pluck('id'))
            ->get();

        $payload = $posts
            ->map(fn (Post $post): array => [
                'created_with' => $post->created_with?->value,
                'id' => $post->id,
                'cluster_id' => $post->cluster_id,
                'account_id' => $post->account_id,
                'content' => $post->content,
                'status' => $post->status->name,
                'scheduled_at' => $post->scheduled_at?->toIso8601String(),
            ])
            ->all();

        return Response::text(json_encode(['data' => $payload]));
    }

    /**
     * Counts this call against the `publish` limit, and returns the seconds to
     * wait when it is spent.
     *
     * REST creates posts behind `throttle:publish`. Every MCP tool shares one
     * route, so that middleware cannot single this one out. The call is counted
     * here instead, under the key the middleware builds, so a person has one
     * allowance across both surfaces rather than one for each.
     */
    private function chargePublishBudget(Request $request): ?int
    {
        // The limiter keys on the HTTP request's user, and that request has
        // none when a tool runs outside the HTTP kernel, as the tests do.
        $http = request()->duplicate();
        $http->setUserResolver(fn () => $request->user());

        $limit = RateLimiter::limiter('publish')($http);
        $key = md5('publish'.$limit->key);

        if (RateLimiter::tooManyAttempts($key, $limit->maxAttempts)) {
            return RateLimiter::availableIn($key);
        }

        RateLimiter::hit($key, $limit->decaySeconds);

        return null;
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        $media = $schema->array()
            ->items($schema->object([
                'url' => $schema->string()->required()->description('Public URL returned by /media/sign after the file was uploaded directly to storage.'),
                'type' => $schema->string()->enum(['image', 'video'])->required()->description('Media type.'),
            ]))
            ->description('Media attachments referenced by direct-upload URLs returned from /media/sign.');

        $metadata = $schema->object([
            'topic_tag' => $schema->string()->description('Threads topic tag.'),
            'post_type' => $schema->string()->description('Platform-specific post type.'),
            'link' => $schema->string()->description('URL attached to the post.'),
            'privacy_level' => $schema->string()->enum(PostFieldRules::PRIVACY_LEVELS)->description('TikTok audience for the post. Defaults to SELF_ONLY.'),
            'allow_comments' => $schema->boolean(),
            'allow_duet' => $schema->boolean(),
            'allow_stitch' => $schema->boolean(),
            'branded_content' => $schema->boolean(),
            'brand_organic' => $schema->boolean(),
            'board_id' => $schema->string(),
            'title' => $schema->string()->description('Title (max 100 chars). Optional on Pinterest, required on YouTube. Cannot contain < or >.'),
            'cover_image_url' => $schema->string()->description('Cover image URL.'),
            'privacy_status' => $schema->string()->enum(PostFieldRules::YOUTUBE_PRIVACY_STATUSES)->description('YouTube audience for the video. Defaults to private.'),
            'made_for_kids' => $schema->boolean()->description("YouTube's required child-directed audience declaration. Defaults to false."),
            'category_id' => $schema->string()->description('YouTube numeric category id. Defaults to 22 (People & Blogs).'),
        ])->description('Per-platform metadata for the parent post.');

        $child = $schema->object([
            'content' => $schema->string()->required()->description('Reply content. Per-platform length limit: x 280, threads/pinterest 500, instagram/tiktok 2200, linkedin 3000, youtube 5000, facebook 63206.'),
            'media' => $media,
        ]);

        $item = $schema->object([
            'account_id' => $schema->integer()->required()->description('Account ID to post to. Must belong to the given space.'),
            'social' => $schema->string()->required()->description("Social platform identifier, which must be the account's own: one of threads, x, instagram, linkedin, tiktok, facebook, pinterest, youtube. YouTube is in limited release — only accounts already connected to it can be posted to, and a YouTube item needs a video and metadata.title."),
            'main' => $schema->object([
                'content' => $schema->string()->description('Post content, required on every network except YouTube, where it is the optional video description and cannot contain < or >. Per-platform length limit: x 280, threads/pinterest 500, instagram/tiktok 2200, linkedin 3000, youtube 5000, facebook 63206.'),
                'media' => $media,
            ])->required()->description('The parent post content and media.'),
            'children' => $schema->array()->items($child)->description('Thread reply posts in order.'),
            'metadata' => $metadata,
        ]);

        return [
            'space_id' => $schema->integer()
                ->required()
                ->description('The ID of the space to create posts in.'),
            'at' => $schema->integer()
                ->description('Scheduled publish time as a millisecond timestamp. Omit with is_draft=false to publish immediately.'),
            'is_draft' => $schema->boolean()
                ->description('If true, the posts are saved as drafts and not scheduled.'),
            'items' => $schema->array()
                ->items($item)
                ->min(1)
                ->required()
                ->description('One item per account to post to. Posts in a single call share a cluster_id.'),
        ];
    }
}
