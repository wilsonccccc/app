<?php

namespace App\Http\Requests\Posts;

use App\Rules\TikTokPhotoTitle;

class PostFieldRules
{
    /**
     * The audiences TikTok accepts on a post. Only TikTok reads
     * `privacy_level`, and it names these four exactly — anything else is
     * refused at publish time, hours after the request that introduced it, so
     * it is worth refusing here instead.
     *
     * @var list<string>
     */
    public const PRIVACY_LEVELS = [
        'PUBLIC_TO_EVERYONE',
        'MUTUAL_FOLLOW_FRIENDS',
        'FOLLOWER_OF_CREATOR',
        'SELF_ONLY',
    ];

    /**
     * The audiences YouTube accepts on an upload. Kept apart from
     * PRIVACY_LEVELS on purpose: `privacy_level` is TikTok's key, pinned to
     * those four SCREAMING_SNAKE values and applied to every item whatever its
     * social, so a lowercase 'public' under it is a 422. YouTube reads
     * `privacy_status` instead and names exactly these three.
     *
     * @var list<string>
     */
    public const YOUTUBE_PRIVACY_STATUSES = [
        'public',
        'unlisted',
        'private',
    ];

    /**
     * @param  array<int, mixed>  $rootRules
     * @return array<string, array<int, mixed>>
     */
    public static function media(string $key, array $rootRules = ['nullable', 'array']): array
    {
        return [
            $key => $rootRules,
            "{$key}.*.url" => ['required', 'string'],
            "{$key}.*.type" => ['required', 'in:image,video'],
        ];
    }

    /**
     * @param  array<int, mixed>  $rootRules
     * @return array<string, array<int, mixed>>
     */
    public static function metadata(string $key, array $rootRules = ['nullable', 'array']): array
    {
        return [
            $key => $rootRules,
            "{$key}.topic_tag" => ['nullable', 'string'],
            "{$key}.post_type" => ['nullable', 'string'],
            "{$key}.link" => ['nullable', 'url'],
            "{$key}.privacy_level" => ['nullable', 'string', 'in:'.implode(',', self::PRIVACY_LEVELS)],
            "{$key}.allow_comments" => ['nullable', 'boolean'],
            "{$key}.allow_duet" => ['nullable', 'boolean'],
            "{$key}.allow_stitch" => ['nullable', 'boolean'],
            "{$key}.branded_content" => ['nullable', 'boolean'],
            "{$key}.brand_organic" => ['nullable', 'boolean'],
            "{$key}.board_id" => ['nullable', 'string'],
            // Shared by the Pinterest pin title and the YouTube video title:
            // both cap at exactly 100 characters. Nothing narrower belongs
            // here — YouTube forbids < and > in a title and Pinterest does
            // not, so that refusal is worded per-platform instead
            // (App\Rules\YouTubePostShape on create, a conditional rule in
            // UpdatePostRequest on update).
            //
            // A `/** */` block here would not stay internal: Scramble reads
            // docblocks off rule entries and publishes them as the field's
            // description in openapi.json, and from there into the SDK.
            "{$key}.title" => ['nullable', 'string', 'max:100', new TikTokPhotoTitle],
            "{$key}.cover_image_url" => ['nullable', 'url'],
            "{$key}.privacy_status" => ['nullable', 'string', 'in:'.implode(',', self::YOUTUBE_PRIVACY_STATUSES)],
            "{$key}.made_for_kids" => ['nullable', 'boolean'],
            "{$key}.category_id" => ['nullable', 'string', 'regex:/^[0-9]+$/'],
        ];
    }

    /**
     * The metadata keys a request is allowed to write, read off the rules above
     * so the two cannot drift apart.
     *
     * The same column also carries what publishing put there — the error that
     * explains a failed post, its permalink, its platform id — and a writer's
     * bag never names any of those. Api\PostController@update tells them apart
     * by this list, and keeps everything absent from it.
     *
     * @return list<string>
     */
    public static function metadataKeys(): array
    {
        $keys = array_filter(
            array_keys(self::metadata('metadata')),
            fn (string $key): bool => str_starts_with($key, 'metadata.'),
        );

        return array_values(array_map(
            fn (string $key): string => substr($key, strlen('metadata.')),
            $keys,
        ));
    }

    /**
     * @param  array<int, mixed>  $rootRules
     * @return array<string, array<int, mixed>>
     */
    public static function children(string $key, mixed $contentRule, array $rootRules = ['nullable', 'array']): array
    {
        return array_merge(
            [
                $key => $rootRules,
                "{$key}.*.content" => ['required', 'string', $contentRule],
            ],
            self::media("{$key}.*.media"),
        );
    }
}
