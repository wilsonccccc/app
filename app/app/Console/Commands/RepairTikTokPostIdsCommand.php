<?php

namespace App\Console\Commands;

use App\Enums\PostStatus;
use App\Jobs\FetchPostAnalytics;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\ReportCache;
use App\Support\TikTokPublishId;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Resolves the video id of TikTok posts that were published without one.
 *
 * Two kinds of post qualify. Posts published before TikTokPublishDriver stopped
 * passing a publish id off as a video id carry `v_pub_url~v2…` under
 * `platform_id`, which /v2/video/query/ rejects with `invalid_params` — taking
 * the whole 20-post chunk it travelled in down with it. Posts
 * published since carry no `platform_id` at all, only the publish id, because
 * TikTok had not named the video by the time the publish poll resolved.
 *
 * The status endpoint answers for a publish id inside TikTok's retention window
 * and hands back the video id once moderation has approved a public post. A
 * private post never earns one. Anything still unresolved after the grace
 * period is retired from collection rather than retried forever.
 */
class RepairTikTokPostIdsCommand extends Command
{
    protected $signature = 'posts:repair-tiktok-ids
        {--account= : Limit to one account ID}
        {--include-unavailable : Recheck posts previously marked unavailable}
        {--fetch-analytics : Queue analytics for accounts repaired by this run}
        {--dry-run : Report what would change without writing}';

    protected $description = 'Resolve the real video id for TikTok posts published without one';

    /**
     * How long a post is left alone before an unresolved video id is treated as
     * one that will never arrive. TikTok moderation is measured in hours, so a
     * week is generous — but retiring a post still in review would cost it its
     * analytics permanently, which is the one mistake worth padding against.
     */
    private const GRACE_DAYS = 7;

    public function handle(): int
    {
        $posts = $this->candidates();

        if ($posts->isEmpty()) {
            $this->info('No TikTok posts are missing a video id.');

            return self::SUCCESS;
        }

        $this->info("Found {$posts->count()} post(s) to inspect.");

        $repaired = 0;
        $pending = 0;
        $unavailable = 0;
        $repairedAccounts = [];
        $requestedAccounts = [];

        foreach ($posts as $post) {
            $token = $this->tokenFor($post->account);

            if (! $token) {
                $this->warn("Post #{$post->id}: account {$post->account_id} has no usable token, skipped.");

                continue;
            }

            $publishId = $post->metadata['tiktok_publish_id'] ?? $post->metadata['platform_id'];

            if (isset($requestedAccounts[$post->account_id])) {
                Sleep::for(2)->seconds();
            }

            $requestedAccounts[$post->account_id] = true;

            try {
                $status = Http::withToken($token)
                    ->timeout(20)
                    ->post('https://open.tiktokapis.com/v2/post/publish/status/fetch/', [
                        'publish_id' => $publishId,
                    ])
                    ->throw()
                    ->json();
            } catch (\Throwable $e) {
                $this->warn("Post #{$post->id} ({$publishId}): TikTok will not answer for this publish id — {$e->getMessage()}");

                if ($e instanceof RequestException && $e->response->json('error.code') === 'invalid_publish_id') {
                    $this->settle($post, $pending, $unavailable);
                } else {
                    $pending++;
                }

                continue;
            }

            $errorCode = $status['error']['code'] ?? 'ok';

            if ($errorCode !== 'ok') {
                $this->warn("Post #{$post->id}: TikTok refused the status lookup ({$errorCode}).");

                if ($errorCode === 'invalid_publish_id') {
                    $this->settle($post, $pending, $unavailable);
                } else {
                    $pending++;
                }

                continue;
            }

            $videoId = TikTokPublishId::videoId($status);

            if ($videoId === null) {
                $state = $status['data']['status'] ?? 'unknown status';

                $this->warn("Post #{$post->id} ({$publishId}): TikTok names no public video ({$state}).");

                $this->settle($post, $pending, $unavailable);

                continue;
            }

            $this->line("Post #{$post->id}: {$publishId} -> {$videoId}");

            if (! $this->option('dry-run')) {
                $post->update([
                    'platform_unavailable_at' => null,
                    'metadata' => array_merge($post->metadata ?? [], [
                        'platform_id' => $videoId,
                        'tiktok_publish_id' => $publishId,
                    ]),
                ]);

                $repairedAccounts[$post->account_id] = $post->account;
            }

            $repaired++;
        }

        if ($repairedAccounts !== []) {
            ReportCache::bust();

            if ($this->option('fetch-analytics')) {
                foreach ($repairedAccounts as $account) {
                    FetchPostAnalytics::dispatch($account);
                }

                $this->info('Queued analytics for '.count($repairedAccounts).' account(s).');
            }
        }

        $this->info($this->option('dry-run')
            ? "Dry run: {$repaired} would be repaired, {$unavailable} marked unavailable, {$pending} left pending."
            : "Repaired {$repaired} post(s), marked {$unavailable} unavailable, left {$pending} pending.");

        return self::SUCCESS;
    }

    /**
     * TikTok posts carrying no video id: either none at all, or a publish id
     * standing in for one.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Post>
     */
    private function candidates()
    {
        return Post::query()
            ->with('account')
            ->where('status', PostStatus::Published)
            ->where(fn ($query) => $query
                ->whereNotNull('metadata->platform_id')
                ->orWhereNotNull('metadata->tiktok_publish_id'))
            ->when(! $this->option('include-unavailable'), fn ($query) => $query->whereNull('platform_unavailable_at'))
            ->whereRelation('account', 'social', 'tiktok')
            ->when($this->option('account'), fn ($query, $account) => $query->where('account_id', $account))
            ->get()
            ->filter(function (Post $post): bool {
                $platformId = $post->metadata['platform_id'] ?? null;

                return $platformId === null
                    ? filled($post->metadata['tiktok_publish_id'] ?? null)
                    : TikTokPublishId::matches($platformId);
            });
    }

    /**
     * Decide what an unresolved post deserves: another chance while moderation
     * could still be running, retirement from collection once it cannot be.
     */
    private function settle(Post $post, int &$pending, int &$unavailable): void
    {
        if ($post->published_at?->gt(now()->subDays(self::GRACE_DAYS))) {
            $this->line('  left pending, published less than '.self::GRACE_DAYS.' days ago.');

            $pending++;

            return;
        }

        $this->line('  marked unavailable.');

        if (! $this->option('dry-run')) {
            $post->forceFill(['platform_unavailable_at' => now()])->save();
        }

        $unavailable++;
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
