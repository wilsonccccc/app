<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses a YouTube post that cannot possibly publish, at the moment it is
 * written rather than hours later when the queue reaches it.
 *
 * The driver carries the same refusals, but a RuntimeException thrown inside
 * PublishPost escapes the job entirely: it burns all three attempts and three
 * Sentry events on a verdict that cannot change between them — and in the case
 * of a thread it is worse than wasteful, because the retry returns at the
 * status guard and leaves the child in Processing with nothing said. YouTube is
 * no kinder — it answers a missing or malformed title with a 400, which the job
 * also retries. Catching it here costs one validation message instead.
 *
 * It hangs off `items.*.social` rather than the metadata or media keys because
 * `social` is `required` and therefore always present. A rule attached to
 * `items.*.metadata.title` never runs when the whole metadata bag is missing,
 * which is exactly the case worth refusing; and `required_if:items.*.social,
 * youtube` does not work either, since Laravel will not resolve the sibling
 * wildcard index.
 *
 * Length is not checked here. PlatformContentLength owns the 5000-character
 * description and `max:100` on `metadata.title` owns the title.
 */
class YouTubePostShape implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== 'youtube') {
            return;
        }

        if (! preg_match('/^items\.(\d+)\./', $attribute, $matches)) {
            return;
        }

        $index = $matches[1];

        $media = data_get($this->data, "items.{$index}.main.media");
        $media = is_array($media) ? $media : [];

        $videos = collect($media)
            ->filter(fn ($item) => is_array($item) && ($item['type'] ?? null) === 'video');

        if ($videos->isEmpty()) {
            $fail('A YouTube post needs a video.');
        } elseif (count($media) > 1) {
            /**
             * The driver uploads one video and has nowhere to put the rest, so
             * anything beyond it would be dropped without a word — an extra
             * clip that never publishes, or an image the composer accepted
             * because another network on the same post takes both.
             */
            $fail('A YouTube post takes one video and nothing else. Remove the other attachments, or take the YouTube account off this post.');
        }

        $title = data_get($this->data, "items.{$index}.metadata.title");
        $title = is_string($title) ? trim($title) : '';

        if ($title === '') {
            $fail('A YouTube post needs a video title.');
        } elseif (preg_match('/[<>]/', $title)) {
            $fail('A YouTube title cannot contain < or >.');
        }

        $content = data_get($this->data, "items.{$index}.main.content");

        if (is_string($content) && preg_match('/[<>]/', $content)) {
            $fail('A YouTube description cannot contain < or >.');
        }

        $children = data_get($this->data, "items.{$index}.children");

        if (is_array($children) && $children !== []) {
            /**
             * A thread cannot go to YouTube, and letting one through is worse
             * than a dropped attachment: the driver ignores $replyToId and a
             * child carries neither a video nor a title, so PublishPost
             * publishes the parent and then throws on the first child. The
             * retry finds the parent already Published and returns at the
             * status guard, so the job ends green — with the child left in
             * Processing forever, no error on it and no mail about it.
             */
            $fail('A YouTube post cannot be a thread. Remove the extra parts, or take the YouTube account off this post.');
        }
    }
}
