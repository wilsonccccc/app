<?php

namespace App\Http\Requests\Posts;

use App\Rules\AccountInSpace;
use App\Rules\CommentContentLength;
use App\Rules\MatchesAccountSocial;
use App\Rules\PlatformContentLength;
use App\Rules\SupportedSocial;
use App\Rules\YouTubePostShape;
use Illuminate\Validation\Rule;

class CreatePostsRules
{
    /**
     * Scramble publishes the comment above a rule as that field's description,
     * so the ones inside the array are written for API clients.
     *
     * `items.*.main.content` is `required_unless` rather than a rule object
     * because Laravel resolves the sibling wildcard index for a rule's
     * parameters, which an object on another key cannot see. YouTube is exempt
     * because a Short is usually posted with a title and no description.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return array_merge(
            [
                'space_id' => ['required', 'integer', Rule::exists('spaces', 'id')->whereNull('deleted_at')],
                // When to publish, as a Unix timestamp in milliseconds. Leave out to publish immediately.
                'at' => ['nullable', 'integer'],
                // Save the posts as drafts. Nothing is scheduled or published.
                'is_draft' => ['boolean'],
                // One entry per account to post to.
                'items' => ['required', 'array', 'min:1'],
                'items.*.account_id' => ['required', 'integer', 'exists:accounts,id', new AccountInSpace],
                'items.*.social' => ['required', 'string', new SupportedSocial, new MatchesAccountSocial, new YouTubePostShape],
                // The caption. Required on every network except YouTube, where it is the optional video description.
                'items.*.main.content' => ['required_unless:items.*.social,youtube', 'nullable', 'string', new PlatformContentLength],
                // A follow-up comment, added after the post goes live.
                'comment' => ['nullable', 'array'],
                'comment.content' => ['required_with:comment', 'string', new CommentContentLength],
                'comment.delay_minutes' => ['required_with:comment', 'integer', 'min:1', 'max:10080'],
            ],
            PostFieldRules::media('items.*.main.media'),
            PostFieldRules::children('items.*.children', new PlatformContentLength),
            PostFieldRules::metadata('items.*.metadata'),
            [
                'items.*.main.media' => ['required_if:items.*.social,pinterest,instagram,tiktok', 'nullable', 'array'],
                'items.*.metadata.board_id' => ['required_if:items.*.social,pinterest', 'nullable', 'string'],
            ],
        );
    }

    /**
     * Stock rules generate their wording from the payload key, so an untouched
     * refusal reads "The items.0.metadata.link field must be a valid URL." at a
     * writer who never typed the words `items` or `metadata`. Every rule a
     * writer can trip by hand is restated here; the composer prints these
     * verbatim in its header banner.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'space_id.exists' => 'Space not found.',
            'items.*.main.media.required_if' => 'This :Value post needs at least one image or video.',
            'items.*.metadata.board_id.required_if' => 'A Pinterest post needs a board ID.',
            'items.required' => 'Select at least one account.',
            'items.*.account_id.exists' => 'Account not found.',
            'items.*.main.content.required_unless' => 'Write something to post.',
            'items.*.metadata.title.max' => 'A title cannot be longer than 100 characters.',
            'items.*.metadata.link.url' => 'The link must be a full URL, starting with https://.',
            'items.*.metadata.cover_image_url.url' => 'The cover image must be a full URL, starting with https://.',
            'items.*.metadata.category_id.regex' => 'The category must be a YouTube category id, which is a number.',
            'comment.content.required_with' => 'Write the follow-up comment, or remove it.',
        ];
    }
}
