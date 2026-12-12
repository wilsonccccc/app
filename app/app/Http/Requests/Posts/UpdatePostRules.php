<?php

namespace App\Http\Requests\Posts;

use App\Enums\MediaType;
use App\Enums\PostStatus;
use App\Models\Post;
use App\Models\User;
use App\Rules\PlatformContentLength;
use App\Rules\TikTokPhotoTitle;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Validator;

class UpdatePostRules
{
    /**
     * The update payload is flat — no `items`, no `social` — so
     * App\Rules\YouTubePostShape cannot fire here and a rule written for the
     * create path would silently no-op. The platform is derived from the post
     * instead.
     *
     * The update payload is also partial: every base rule is `sometimes`, and
     * the controller writes a field only when the request carried its key. So
     * the title requirement is armed only for a request that carries a
     * `metadata` bag — the one shape that can blank the stored title. An
     * unconditional `required` would fire on the absent key too and take down
     * every partial update of a YouTube post, calendar drag-to-reschedule (a
     * bare `{at}`) first among them.
     *
     * `$input` is the raw payload, because which keys it carries decides which
     * rules apply. `$post` is null only when the API contract is exported, which
     * reads the rules without a post to judge them against.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public static function rules(?Post $post, array $input): array
    {
        $social = $post?->account?->social;
        $isPhoto = $social === 'tiktok' && (array_key_exists('media', $input)
            ? data_get($input, 'media.0.type') === 'image'
            : ($post !== null && $post->media()->orderBy('order')->first()?->type === MediaType::Image));

        // The same per-network ceiling the create path applies, from the post's
        // account rather than from a `social` in the body. A flat cap here was
        // wrong in both directions: it let a 280-character X post be edited to
        // 3000 and refused only by X, hours later, as a driver failure — and it
        // refused a Facebook post at 5000 that the create path takes to 63206.
        //
        // `max:63206` behind it is a backstop for a social this rule has no
        // limit for, which no connected account can currently be. Kept as `//`
        // rather than a docblock for the reason PostFieldRules::metadata gives:
        // Scramble publishes what it finds next to a rule.
        $content = ['sometimes', 'string', 'max:63206', new PlatformContentLength($social, $isPhoto)];

        $rules = array_merge(
            [
                // When to publish, as a Unix timestamp in milliseconds.
                'at' => ['sometimes', 'nullable', 'integer'],
                // `true` turns the post back into a draft. `false` schedules it, or publishes it now without `at`.
                'is_draft' => ['sometimes', 'boolean'],
                'content' => $content,
            ],
            PostFieldRules::media('media', ['sometimes', 'nullable', 'array']),
            PostFieldRules::children('children', new PlatformContentLength($social), ['sometimes', 'nullable', 'array']),
            PostFieldRules::metadata('metadata', ['sometimes', 'nullable', 'array']),
        );

        if ($social === 'tiktok') {
            $rules['metadata.title'][] = new TikTokPhotoTitle($social, $isPhoto);
        }

        if ($social === 'pinterest' && array_key_exists('metadata', $input)) {
            $rules['metadata.board_id'] = ['required', 'string'];
        }

        if (in_array($social, ['pinterest', 'instagram', 'tiktok'], true) && array_key_exists('media', $input)) {
            $rules['media'] = ['required', 'array'];
        }

        if ($social === 'youtube') {
            $rules['content'] = [...$content, 'not_regex:/[<>]/'];

            /**
             * A present-but-empty or null bag counts as carried as well, which
             * is deliberate: the controller replaces every setting in the bag,
             * so any of those three shapes would leave the video without a
             * title.
             * `required` inside the bag then catches both an omitted title key
             * and one blanked to an empty string.
             */
            if (array_key_exists('metadata', $input)) {
                $rules['metadata.title'] = ['required', 'string', 'max:100', 'not_regex:/[<>]/'];
            }

            /**
             * The same partial-payload reasoning applies to the attachments:
             * an absent `media` key means "leave the media alone", so the
             * shape is only judged for a request that carries one.
             *
             * Exactly one entry, and a video. The driver has one video slot
             * and nowhere to put anything else, so a second attachment would
             * be dropped on the way out with nothing said about it.
             */
            if (array_key_exists('media', $input)) {
                $rules['media'] = ['required', 'array', 'size:1'];
                $rules['media.*.type'] = ['required', 'in:video'];
            }

            /**
             * A thread cannot go to YouTube. The driver ignores $replyToId and
             * a child carries neither a video nor a title, so PublishPost would
             * publish the parent and then throw on the first child — and the
             * retry, finding the parent already Published, returns at the
             * status guard, so the job ends green with the child left sitting
             * in Processing forever.
             *
             * `max:0` rather than `prohibited` so that an explicit `[]` or null
             * — "this post has no thread" — is still accepted.
             */
            $rules['children'] = ['sometimes', 'nullable', 'array', 'max:0'];
        }

        return $rules;
    }

    /**
     * The create path words the YouTube refusals itself, in
     * App\Rules\YouTubePostShape. Here they come from stock rules, whose
     * generated wording ("The metadata.title field is required.") names a
     * payload key the writer never typed — so the same sentences are restated
     * by hand, matching App\Http\Requests\Posts\CreatePostsRules::messages().
     *
     * Every sentence that names YouTube belongs to a rule that only exists on
     * the YouTube branch of rules() — required, not_regex, and the media pair —
     * so it cannot reach a writer on another network.
     *
     * Two of them cannot be worded that way and are branched here instead.
     * `media.*.type` exists on *both* rule sets, so a Pinterest post carrying a
     * `gif` used to be told "YouTube publishes video only."; it now gets the
     * neutral sentence. `metadata.title.max` shares its key with the Pinterest
     * pin title — both cap at 100 — so it names neither platform.
     *
     * @return array<string, string>
     */
    public static function messages(?string $social): array
    {
        return [
            'metadata.board_id.required' => 'A Pinterest post needs a board ID.',
            'metadata.title.required' => 'A YouTube post needs a video title.',
            'metadata.title.max' => 'A title cannot be longer than 100 characters.',
            'metadata.title.not_regex' => 'A YouTube title cannot contain < or >.',
            'content.not_regex' => 'A YouTube description cannot contain < or >.',
            'media.required' => match ($social) {
                'pinterest' => 'A Pinterest post needs at least one image or video.',
                'instagram' => 'An Instagram post needs at least one image or video.',
                'tiktok' => 'A TikTok post needs at least one image or video.',
                default => 'A YouTube post needs a video.',
            },
            'media.size' => 'A YouTube post takes one video and nothing else.',
            'media.*.type.in' => $social === 'youtube'
                ? 'YouTube publishes video only.'
                : 'An attachment must be an image or a video.',
            'children.max' => 'A YouTube post cannot be a thread. Remove the extra parts, or take the YouTube account off this post.',
            'metadata.link.url' => 'The link must be a full URL, starting with https://.',
            'metadata.cover_image_url.url' => 'The cover image must be a full URL, starting with https://.',
            'metadata.category_id.regex' => 'The category must be a YouTube category id, which is a number.',
        ];
    }

    /**
     * Swapping a TikTok post between photo and video changes the limits the
     * fields left out of the request are held to, so the stored ones are
     * judged again.
     *
     * @param  array<string, mixed>  $input
     */
    public static function after(?Post $post, array $input): callable
    {
        return function (Validator $validator) use ($post, $input): void {
            if ($post?->account?->social !== 'tiktok' || ! array_key_exists('media', $input)) {
                return;
            }

            $isPhoto = data_get($input, 'media.0.type') === 'image';
            $stored = ValidatorFacade::make([
                ...(! array_key_exists('content', $input) ? ['content' => $post->content] : []),
                ...(! array_key_exists('metadata', $input) ? ['title' => $post->metadata['title'] ?? null] : []),
            ], [
                'content' => ['nullable', new PlatformContentLength('tiktok', $isPhoto)],
                'title' => ['nullable', new TikTokPhotoTitle('tiktok', $isPhoto)],
            ]);

            foreach ($stored->errors()->messages() as $field => $messages) {
                foreach ($messages as $message) {
                    $validator->errors()->add($field === 'title' ? 'metadata.title' : $field, $message);
                }
            }
        };
    }

    /**
     * Whether this person may change this post at all: it is theirs, and it
     * has not gone out yet.
     */
    public static function editable(Post $post, User $user): bool
    {
        if ($post->user_id !== $user->id) {
            return false;
        }

        return in_array($post->status, [PostStatus::Draft, PostStatus::Scheduled, PostStatus::Error], true);
    }
}
