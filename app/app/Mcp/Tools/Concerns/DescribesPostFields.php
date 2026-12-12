<?php

namespace App\Mcp\Tools\Concerns;

use App\Http\Requests\Posts\PostFieldRules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * The fields a post is made of, described once for the tools that create a
 * post and the ones that change it.
 */
trait DescribesPostFields
{
    private function mediaSchema(JsonSchema $schema): Type
    {
        return $schema->array()
            ->items($schema->object([
                'url' => $schema->string()->required()->description('Public URL returned by /media/sign after the file was uploaded directly to storage.'),
                'type' => $schema->string()->enum(['image', 'video'])->required()->description('Media type.'),
            ]))
            ->description('Media attachments referenced by direct-upload URLs returned from /media/sign.');
    }

    private function metadataSchema(JsonSchema $schema): Type
    {
        return $schema->object([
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
    }

    private function childrenSchema(JsonSchema $schema): Type
    {
        $child = $schema->object([
            'content' => $schema->string()->required()->description('Reply content. Per-platform length limit: x 280, threads/pinterest 500, instagram/tiktok 2200, linkedin 3000, youtube 5000, facebook 63206.'),
            'media' => $this->mediaSchema($schema),
        ]);

        return $schema->array()->items($child)->description('Thread reply posts in order.');
    }
}
