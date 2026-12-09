<?php

namespace App\Console\Commands;

use App\Enums\ScheduledCommentStatus;
use App\Models\Account;
use App\Models\Post;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Rewrites the stored platform id of Facebook posts saved under something Graph
 * cannot address as a post. A post id carries the page id and an underscore,
 * which is what selects the candidates here, and there are two ways to land in
 * that state:
 *
 * A video id, from a /videos publish that could not resolve a post id while the
 * video was still transcoding. /{video}/insights answers no post_* metric and
 * `shares` is not a field on a video node, so these collect nothing.
 *
 * A post id stripped of its page prefix, which is how the video node sometimes
 * answers `post_id`. Graph refuses the bare form outright — "(#12) singular
 * statuses API is deprecated" — so first comments, comment sync and analytics
 * all fail against it. Re-qualifying it with the page id is the whole repair,
 * so that is tried before paying for a video lookup.
 */
class RepairFacebookPostIdsCommand extends Command
{
    protected $signature = 'posts:repair-facebook-ids
        {--account= : Limit to one account ID}
        {--dry-run : Report what would change without writing}';

    protected $description = 'Resolve the addressable post id for Facebook posts stored under an unqualified one';

    public function handle(): int
    {
        $posts = $this->candidates();

        if ($posts->isEmpty()) {
            $this->info('No Facebook posts are stored under an unqualified id.');

            return self::SUCCESS;
        }

        $this->info("Found {$posts->count()} post(s) to inspect.");

        $repaired = 0;
        $unavailable = 0;

        foreach ($posts as $post) {
            $token = $this->tokenFor($post->account);

            if (! $token) {
                $this->warn("Post #{$post->id}: account {$post->account_id} has no usable token, skipped.");

                continue;
            }

            $storedId = $post->metadata['platform_id'];
            $pageId = (string) $post->account->sid;

            if ($qualified = $this->qualifiedPostId($token, $pageId, $storedId)) {
                $this->line("Post #{$post->id}: {$storedId} -> {$qualified} (page prefix restored)");

                $this->rewrite($post, $qualified);

                $repaired++;

                continue;
            }

            try {
                $node = Http::get("https://graph.facebook.com/v22.0/{$storedId}", [
                    'fields' => 'post_id',
                    'access_token' => $token,
                ])->throw()->json();
            } catch (\Throwable $e) {
                $this->warn("Post #{$post->id} ({$storedId}): {$e->getMessage()}");

                continue;
            }

            $postId = $node['post_id'] ?? null;

            if (! is_string($postId)) {
                $this->warn("Post #{$post->id} ({$storedId}): Meta reports no post_id, marked unavailable.");

                if (! $this->option('dry-run')) {
                    $post->forceFill(['platform_unavailable_at' => now()])->save();
                }

                $unavailable++;

                continue;
            }

            $postId = str_contains($postId, '_') ? $postId : "{$pageId}_{$postId}";

            $this->line("Post #{$post->id}: {$storedId} -> {$postId}");

            $this->rewrite($post, $postId);

            $repaired++;
        }

        $this->info($this->option('dry-run')
            ? "Dry run: {$repaired} would be repaired, {$unavailable} marked unavailable."
            : "Repaired {$repaired} post(s), marked {$unavailable} unavailable.");

        return self::SUCCESS;
    }

    /**
     * Point the post at the repaired id, and any follow-up comment that already
     * snapshotted the broken one.
     *
     * A comment is armed with a copy of the parent's platform id, so a post
     * repaired on its own leaves an armed comment still aimed at an id Graph
     * refuses. Published ones are left alone: their target is history.
     */
    private function rewrite(Post $post, string $postId): void
    {
        if ($this->option('dry-run')) {
            return;
        }

        $post->update([
            'metadata' => array_merge($post->metadata ?? [], ['platform_id' => $postId]),
        ]);

        $post->scheduledComments()
            ->whereIn('status', [ScheduledCommentStatus::Pending, ScheduledCommentStatus::Scheduled])
            ->update(['reply_to_platform_id' => $postId]);
    }

    /**
     * The stored id re-qualified with the page, if that is all it was missing.
     *
     * Answers null on anything but a node Graph reads back, so a video id — for
     * which the page-prefixed form is meaningless — falls through to the lookup
     * rather than being rewritten into a second unaddressable id.
     */
    private function qualifiedPostId(string $token, string $pageId, string $storedId): ?string
    {
        $candidate = "{$pageId}_{$storedId}";

        try {
            $node = Http::get("https://graph.facebook.com/v22.0/{$candidate}", [
                'fields' => 'id',
                'access_token' => $token,
            ])->throw()->json();
        } catch (\Throwable) {
            return null;
        }

        return isset($node['id']) ? $candidate : null;
    }

    /**
     * Facebook posts whose stored id carries no page prefix.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Post>
     */
    private function candidates()
    {
        return Post::query()
            ->with('account')
            ->whereNotNull('metadata->platform_id')
            ->whereNull('platform_unavailable_at')
            ->whereRelation('account', 'social', 'facebook')
            ->when($this->option('account'), fn ($query, $account) => $query->where('account_id', $account))
            ->get()
            ->filter(fn (Post $post): bool => ! str_contains((string) $post->metadata['platform_id'], '_'));
    }

    private function tokenFor(?Account $account): ?string
    {
        if (! $account || $account->disconnected_at) {
            return null;
        }

        $token = json_decode((string) $account->session, true)['access_token'] ?? null;

        return is_string($token) ? $token : null;
    }
}
