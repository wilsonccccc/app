<?php

namespace App\Services\Analytics\Drivers;

use App\Contracts\AccountAnalyticsDriver;
use App\Contracts\AnalyticsDriver;
use App\Contracts\DescribesMetrics;
use App\Enums\Analytics\MetricRole;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Enums\Analytics\MetricUnit;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\Metrics\InteractionsDefinition;
use App\Services\Analytics\Metrics\MetricDefinition;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\Analytics\Metrics\MetricSet;
use App\Services\Analytics\Metrics\RateDefinition;
use App\Services\Analytics\ReportsAnalyticsFailures;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InstagramAnalyticsDriver implements AccountAnalyticsDriver, AnalyticsDriver, DescribesMetrics
{
    use ReportsAnalyticsFailures;

    /** Keep account-level worker concurrency from becoming a Meta API burst. */
    private const POST_INSIGHTS_CONCURRENCY = 5;

    /**
     * Instagram's insights API already answers in Zilfu's canonical spelling,
     * so the requested names double as the stored keys.
     *
     * @var list<string>
     */
    private const POST_METRICS = [
        'views',
        'reach',
        'likes',
        'comments',
        'shares',
        'saved',
        'total_interactions',
    ];

    private const ACCOUNT_METRIC_MAP = [
        'followers_count' => 'followers',
        'follows_count' => 'following',
        'media_count' => 'posts',
    ];

    /**
     * Instagram reports `views` and `reach` for the same audience, so the two
     * are kept distinct rather than collapsed: views counts every play or
     * display, reach counts unique accounts. Reach is the rate denominator
     * because a per-person rate is the one that compares to published
     * benchmarks; views is the headline because it is the bigger, more
     * familiar number in the native app.
     */
    public function metricSet(Account $account): MetricSet
    {
        return new MetricSet(
            social: 'instagram',
            metrics: [
                MetricDefinition::post(
                    key: 'views',
                    label: 'Views',
                    definition: 'Times this post was played or displayed. The same person seeing it twice counts twice, so this is not a count of people.',
                    unit: MetricUnit::Events,
                    role: MetricRole::Audience,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'reach',
                    label: 'Reach',
                    definition: 'Accounts that saw this post at least once, counted once each however often it appeared.',
                    unit: MetricUnit::People,
                    role: MetricRole::Audience,
                ),
                MetricDefinition::post(
                    key: 'likes',
                    label: 'Likes',
                    definition: 'Accounts that liked this post.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'comments',
                    label: 'Comments',
                    definition: 'Comments left on this post.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'saved',
                    label: 'Saves',
                    definition: 'Accounts that saved this post to a collection.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
                ),
                MetricDefinition::post(
                    key: 'shares',
                    label: 'Shares',
                    definition: 'Times this post was sent on, including shares to stories and direct messages.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Amplification,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'total_interactions',
                    label: 'Interactions',
                    definition: "Instagram's own total of likes, comments, saves and shares on this post.",
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
                    chartable: false,
                ),
                MetricDefinition::account(
                    key: 'followers',
                    label: 'Followers',
                    definition: 'Accounts following this profile, as of each daily snapshot.',
                    unit: MetricUnit::People,
                    headline: true,
                ),
                MetricDefinition::account(
                    key: 'following',
                    label: 'Following',
                    definition: 'Accounts this profile follows.',
                    unit: MetricUnit::People,
                ),
                MetricDefinition::account(
                    key: 'posts',
                    label: 'Posts',
                    definition: 'Total media on this profile, including anything published outside Zilfu.',
                    unit: MetricUnit::Count,
                ),
            ],
            interactions: InteractionsDefinition::native(
                key: 'total_interactions',
                label: 'Interactions',
                definition: "Instagram's own total of likes, comments, saves and shares. Preferred over summing the parts so the figure matches the native app.",
                fallbackKeys: ['likes', 'comments', 'saved', 'shares'],
            ),
            rates: [
                new RateDefinition(
                    key: 'engagement_rate',
                    label: 'Engagement rate',
                    definition: 'Interactions divided by reach — the share of the people who saw the post that did something with it. Because Instagram reach counts people rather than deliveries, this is directly comparable to published benchmarks.',
                    numeratorKey: RateDefinition::INTERACTIONS,
                    denominatorKey: 'reach',
                ),
            ],
        );
    }

    public function fetch(Account $account, Collection $posts): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];

        $results = [];
        $posts = $posts
            ->filter(fn (Post $post): bool => (bool) ($post->metadata['platform_id'] ?? null))
            ->values();

        /** @var Post|null $first */
        $first = $posts->shift();

        if ($first === null) {
            return $results;
        }

        $platformId = (string) $first->metadata['platform_id'];

        // Probe once before starting the pool. A revoked token or account-wide
        // permission failure must still stop after one request, as it did when
        // the whole sweep was serial.
        if (! $this->collectInsightsResponse(
            $account,
            $first,
            $platformId,
            $this->requestInsights($platformId, $token),
            $results,
        )) {
            return $results;
        }

        if ($posts->isEmpty()) {
            return $results;
        }

        $responses = Http::pool(function (Pool $pool) use ($posts, $token): void {
            foreach ($posts as $post) {
                $platformId = (string) $post->metadata['platform_id'];

                $pool->as("post-{$post->id}")->get(
                    "https://graph.instagram.com/v22.0/{$platformId}/insights",
                    [
                        'metric' => implode(',', self::POST_METRICS),
                        'access_token' => $token,
                    ],
                );
            }
        }, self::POST_INSIGHTS_CONCURRENCY);

        foreach ($posts as $post) {
            $platformId = (string) $post->metadata['platform_id'];

            if (! $this->collectInsightsResponse(
                $account,
                $post,
                $platformId,
                $responses["post-{$post->id}"],
                $results,
            )) {
                return $results;
            }
        }

        return $results;
    }

    private function requestInsights(string $platformId, string $token): Response|\Throwable
    {
        try {
            return Http::get("https://graph.instagram.com/v22.0/{$platformId}/insights", [
                'metric' => implode(',', self::POST_METRICS),
                'access_token' => $token,
            ]);
        } catch (\Throwable $e) {
            return $e;
        }
    }

    /**
     * Fold one successful response into the result set or apply the same
     * failure policy used by the former serial loop. False means the failure
     * is account-wide and no later response should be consumed.
     *
     * @param  array<int, array<string, mixed>>  $results
     */
    private function collectInsightsResponse(
        Account $account,
        Post $post,
        string $platformId,
        Response|\Throwable $response,
        array &$results,
    ): bool {
        try {
            if ($response instanceof \Throwable) {
                throw $response;
            }

            $payload = $response->throw()->json();
            $metrics = [];

            foreach ($payload['data'] ?? [] as $item) {
                if (! isset($item['name'])) {
                    continue;
                }

                $metrics[$item['name']] = $item['values'][0]['value'] ?? 0;
            }

            if ($metrics !== []) {
                $results[$post->id] = $metrics;
            }

            return true;
        } catch (\Throwable $e) {
            if ($this->isTokenRevoked($e)) {
                $account->update(['disconnected_at' => now()]);

                Log::warning('Instagram analytics: access token revoked, account flagged for reconnection', [
                    'account_id' => $account->id,
                    'body' => mb_substr($e->response->body(), 0, 500),
                ]);

                return false;
            }

            if ($this->isPermissionError($e)) {
                Log::warning('Instagram analytics: token missing insights permission, aborting account fetch', [
                    'account_id' => $account->id,
                    'status' => $e->response->status(),
                    'body' => mb_substr($e->response->body(), 0, 500),
                ]);

                /**
                 * The abort is account-wide, so every post metric this
                 * account declares is uncollected — not just the ones on
                 * the post that happened to fail first.
                 */
                app(MetricHealthRecorder::class)->unavailable(
                    $account,
                    $this->metricSet($account)->postKeys(),
                    MetricUnavailableReason::PermissionMissing,
                );

                return false;
            }

            if ($this->isPostUnavailable($e)) {
                $post->update(['platform_unavailable_at' => now()]);

                Log::warning('Instagram analytics: post no longer available on platform, flagged and skipped', [
                    'post_id' => $post->id,
                    'platform_id' => $platformId,
                ]);

                return true;
            }

            $this->reportFailure($e);

            return true;
        }
    }

    public function fetchAccountMetrics(Account $account): array
    {
        $session = json_decode((string) $account->session, true);
        $token = $session['access_token'] ?? null;

        if (! $token) {
            return [];
        }

        try {
            $response = Http::get("https://graph.instagram.com/v22.0/{$account->sid}", [
                'fields' => implode(',', array_keys(self::ACCOUNT_METRIC_MAP)),
                'access_token' => $token,
            ])->throw()->json();
        } catch (\Throwable $e) {
            if ($this->isTokenRevoked($e)) {
                $account->update(['disconnected_at' => now()]);

                Log::warning('Instagram account metrics: access token revoked, account flagged for reconnection', [
                    'account_id' => $account->id,
                    'body' => mb_substr($e->response->body(), 0, 500),
                ]);

                return [];
            }

            if ($this->isPermissionError($e)) {
                Log::warning('Instagram account metrics: token missing permission, skipped until reconnect', [
                    'account_id' => $account->id,
                    'status' => $e->response->status(),
                ]);

                return [];
            }

            $this->reportFailure($e);

            return [];
        }

        $metrics = [];

        foreach (self::ACCOUNT_METRIC_MAP as $field => $key) {
            if (isset($response[$field])) {
                $metrics[$key] = (int) $response[$field];
            }
        }

        return $metrics;
    }

    /**
     * Accounts connected before the insights scope was added fail every
     * insights call until the user reconnects, so the whole account
     * fetch is aborted on the first permission error.
     */
    private function isPermissionError(\Throwable $e): bool
    {
        if (! $e instanceof RequestException) {
            return false;
        }

        if ($e->response->status() === 403) {
            return true;
        }

        $error = $e->response->json('error');

        if (! is_array($error) || ($error['type'] ?? null) !== 'OAuthException') {
            return false;
        }

        $code = (int) ($error['code'] ?? 0);

        return $code === 10 || ($code >= 200 && $code <= 299);
    }

    /**
     * Instagram returns a Graph "object does not exist" error (subcode 33)
     * when a post was deleted on the platform or is no longer accessible,
     * so the post is flagged and excluded from future fetches instead of
     * being reported on every cycle.
     */
    private function isPostUnavailable(\Throwable $e): bool
    {
        if (! $e instanceof RequestException || $e->response->status() !== 400) {
            return false;
        }

        $error = $e->response->json('error');

        if (! is_array($error)) {
            return false;
        }

        return ($error['error_subcode'] ?? null) === 33
            || str_contains((string) ($error['message'] ?? ''), 'does not exist');
    }
}
