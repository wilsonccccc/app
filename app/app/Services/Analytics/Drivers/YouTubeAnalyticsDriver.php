<?php

namespace App\Services\Analytics\Drivers;

use App\Contracts\AccountAnalyticsDriver;
use App\Contracts\AnalyticsDriver;
use App\Contracts\DescribesMetrics;
use App\Enums\Analytics\MetricAccumulation;
use App\Enums\Analytics\MetricRole;
use App\Enums\Analytics\MetricScope;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Enums\Analytics\MetricUnit;
use App\Models\Account;
use App\Services\Analytics\Metrics\InteractionsDefinition;
use App\Services\Analytics\Metrics\MetricDefinition;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\Analytics\Metrics\MetricSet;
use App\Services\Analytics\Metrics\RateDefinition;
use App\Services\Analytics\ReportsAnalyticsFailures;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * YouTube analytics from the Data API alone.
 *
 * The connection is granted youtube.readonly and youtube.upload and nothing
 * else, so everything here comes from `videos.list?part=statistics` and
 * `channels.list?part=statistics`. Watch time, average view duration,
 * impressions, click-through rate, retention, traffic sources and demographics
 * all live behind the separate YouTube Analytics API (yt-analytics.readonly),
 * which this integration deliberately does not request — so none of them is
 * declared, rather than declared and left empty.
 */
class YouTubeAnalyticsDriver implements AccountAnalyticsDriver, AnalyticsDriver, DescribesMetrics
{
    use ReportsAnalyticsFailures;

    /**
     * YouTube's video statistics renamed to Zilfu's canonical spelling.
     *
     * favoriteCount and dislikeCount are absent on purpose: the first has been
     * deprecated since 2015 and is documented as always zero, and the second
     * has been owner-only since 2021, so neither can be reported honestly for
     * every account. Declaring either would put a structural zero into
     * cross-platform totals.
     */
    private const METRIC_MAP = [
        'viewCount' => 'views',
        'likeCount' => 'likes',
        'commentCount' => 'comments',
    ];

    /**
     * The channel statistics, renamed. `viewCount` is stored as
     * `channel_views` rather than `views` because the post catalogue already
     * owns the bare key — a shared key would make one scope's health flag
     * speak for the other's.
     */
    private const ACCOUNT_METRIC_MAP = [
        'subscriberCount' => 'subscribers',
        'viewCount' => 'channel_views',
        'videoCount' => 'videos',
    ];

    /**
     * Google reasons that describe a condition the next four-hourly run clears
     * on its own — the daily quota, rate limiting and Google's own outages.
     *
     * These arrive as HTTP 403, the same status as a withdrawn permission, so
     * the status alone cannot tell them apart. Flagging one would tell the user
     * to reconnect a connection that is perfectly healthy.
     *
     * @var list<string>
     */
    private const TRANSIENT_REASON_CODES = [
        'quotaExceeded',
        'rateLimitExceeded',
        'userRateLimitExceeded',
        'dailyLimitExceeded',
        'backendError',
    ];

    /**
     * Google reasons that mean the token cannot read statistics at all. Every
     * declared post metric comes off one call, so a refusal is never partial
     * and never resolves without a reconnect.
     *
     * @var list<string>
     */
    private const SCOPE_REFUSAL_REASON_CODES = [
        'insufficientPermissions',
        'authorizationRequired',
        'forbidden',
    ];

    /**
     * The largest number of video ids sent in one `videos.list` call.
     *
     * A call costs one quota unit however many ids it carries, so batching is
     * the difference between a dozen units a day and one per published video.
     * 50 is the API-wide page ceiling and is used here as the safe assumption;
     * the documented maximum for the `id` filter is not stated.
     */
    private const ID_CHUNK = 50;

    public function __construct(private readonly MetricHealthRecorder $health) {}

    /**
     * YouTube's statistics are lifetime counters, so every post metric is
     * Cumulative — nothing here is a rolling window, and declaring one would
     * make the page print the rolling-window caveat as fact.
     *
     * `views` is deliberately not stored as `reach`: a view is a play, not a
     * de-duplicated person, and the unified `reach` key is contractually a
     * count of people.
     */
    public function metricSet(Account $account): MetricSet
    {
        return new MetricSet(
            social: 'youtube',
            metrics: [
                MetricDefinition::post(
                    key: 'views',
                    label: 'Views',
                    definition: 'Times this video was played. The same person watching twice counts twice, so this is not a count of people.',
                    unit: MetricUnit::Events,
                    role: MetricRole::Audience,
                    headline: true,
                    accumulation: MetricAccumulation::Cumulative,
                ),
                MetricDefinition::post(
                    key: 'likes',
                    label: 'Likes',
                    definition: 'Accounts that liked this video.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
                    headline: true,
                    accumulation: MetricAccumulation::Cumulative,
                ),
                MetricDefinition::post(
                    key: 'comments',
                    label: 'Comments',
                    definition: 'Comments left on this video. A video with comments turned off reports nothing rather than zero.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
                    headline: true,
                    accumulation: MetricAccumulation::Cumulative,
                ),
                MetricDefinition::account(
                    key: 'subscribers',
                    label: 'Subscribers',
                    definition: 'Accounts subscribed to this channel, as of each daily snapshot. A channel that hides its subscriber count reports nothing here.',
                    unit: MetricUnit::People,
                    headline: true,
                ),
                MetricDefinition::account(
                    key: 'channel_views',
                    label: 'Channel views',
                    definition: 'Times any video on this channel was played, counted over the life of the channel and including anything published outside Zilfu.',
                    unit: MetricUnit::Events,
                    role: MetricRole::Audience,
                    accumulation: MetricAccumulation::Cumulative,
                ),
                MetricDefinition::account(
                    key: 'videos',
                    label: 'Videos',
                    definition: 'Public videos on this channel, including anything published outside Zilfu.',
                    unit: MetricUnit::Count,
                ),
            ],
            interactions: InteractionsDefinition::components(
                keys: ['likes', 'comments'],
                label: 'Interactions',
                definition: 'Likes and comments added together. YouTube reports no total of its own, so this is summed from the parts.',
            ),
            rates: [
                new RateDefinition(
                    key: 'engagement_rate',
                    label: 'Engagement rate',
                    definition: 'Interactions divided by views — the share of times this video was played that ended in someone interacting with it. Because YouTube views count plays rather than people, this reads lower than published benchmarks.',
                    numeratorKey: RateDefinition::INTERACTIONS,
                    denominatorKey: 'views',
                ),
            ],
        );
    }

    /**
     * Statistics for every post whose stored `platform_id` names a video.
     *
     * The ids are batched because `videos.list` costs one quota unit per call
     * regardless of how many ids it carries, and the whole project shares
     * 10,000 units a day with every other endpoint.
     *
     * Every field is written only when YouTube sent it. A video with comments
     * disabled omits commentCount entirely and a video with likes hidden omits
     * likeCount, and writing a zero there is a fabrication that survives
     * forever — the collection job merges each run into the stored blob, so a
     * false zero is never overwritten by an absence.
     *
     * @return array<int, array<string, int>>
     */
    public function fetch(Account $account, Collection $posts): array
    {
        $token = $this->tokenFor($account);

        if ($token === null) {
            return [];
        }

        /**
         * Post ids per video id, not one post id: two rows can name the same
         * video — a retried publish, or the same clip scheduled to the channel
         * twice — and keying one deep would leave every row but the last
         * showing no views, likes or comments forever. Nothing flags a video
         * this call did not answer for, so that absence reads on the page as a
         * measured zero rather than as something uncollected.
         *
         * @var array<string, array<int, int>>
         */
        $postIdsByVideoId = [];

        foreach ($posts as $post) {
            $platformId = $post->metadata['platform_id'] ?? null;

            if (! filled($platformId)) {
                continue;
            }

            $postIdsByVideoId[$platformId][] = $post->id;
        }

        if ($postIdsByVideoId === []) {
            return [];
        }

        $results = [];

        foreach (array_chunk(array_keys($postIdsByVideoId), self::ID_CHUNK) as $chunk) {
            try {
                $response = Http::withToken($token)
                    ->get('https://www.googleapis.com/youtube/v3/videos', [
                        'part' => 'statistics',
                        'id' => implode(',', $chunk),
                    ])
                    ->throw()
                    ->json();
            } catch (\Throwable $e) {
                $verdict = $this->classify($e);

                if ($verdict === 'permission') {
                    $this->flagScopeRefusal($account, $e);

                    return $results;
                }

                if ($verdict === 'transient') {
                    Log::warning('YouTube analytics: video statistics temporarily refused, chunk skipped', [
                        'account_id' => $account->id,
                        'reason' => $this->reasonCode($e),
                    ]);

                    continue;
                }

                $this->reportFailure($e);

                continue;
            }

            foreach ($response['items'] ?? [] as $item) {
                $postIds = $postIdsByVideoId[$item['id'] ?? ''] ?? [];

                if ($postIds === []) {
                    continue;
                }

                $statistics = $item['statistics'] ?? [];
                $metrics = [];

                /**
                 * A key one video omits is a property of that video, not of the
                 * account, so nothing is flagged here — only an outright
                 * refusal of the call says a metric cannot be collected.
                 */
                foreach (self::METRIC_MAP as $field => $key) {
                    if (isset($statistics[$field])) {
                        $metrics[$key] = (int) $statistics[$field];
                    }
                }

                if ($metrics !== []) {
                    foreach ($postIds as $postId) {
                        $results[$postId] = $metrics;
                    }
                }
            }
        }

        return $results;
    }

    /**
     * The channel's standing figures.
     *
     * A channel can hide its subscriber count, in which case YouTube either
     * omits subscriberCount or reports it as 0 while setting
     * hiddenSubscriberCount. Storing that 0 would draw a follower chart that
     * flatlines at nothing, so the metric is omitted and recorded as
     * NotSupported: no scope makes a channel un-hide its count, and offering a
     * reconnect that cannot work is worse than saying so plainly.
     *
     * @return array<string, int>
     */
    public function fetchAccountMetrics(Account $account): array
    {
        $token = $this->tokenFor($account);

        if ($token === null) {
            return [];
        }

        try {
            $response = Http::withToken($token)
                ->get('https://www.googleapis.com/youtube/v3/channels', [
                    'part' => 'statistics',
                    'mine' => 'true',
                ])
                ->throw()
                ->json();
        } catch (\Throwable $e) {
            $verdict = $this->classify($e);

            if ($verdict === 'permission') {
                $this->flagScopeRefusal($account, $e, MetricScope::Account);

                return [];
            }

            if ($verdict === 'transient') {
                Log::warning('YouTube analytics: channel statistics temporarily refused', [
                    'account_id' => $account->id,
                    'reason' => $this->reasonCode($e),
                ]);

                return [];
            }

            $this->reportFailure($e);

            return [];
        }

        $statistics = $response['items'][0]['statistics'] ?? [];

        $hidden = filter_var($statistics['hiddenSubscriberCount'] ?? false, FILTER_VALIDATE_BOOL);

        $metrics = [];

        foreach (self::ACCOUNT_METRIC_MAP as $field => $key) {
            if ($key === 'subscribers' && $hidden) {
                continue;
            }

            if (isset($statistics[$field])) {
                $metrics[$key] = (int) $statistics[$field];
            }
        }

        if ($hidden) {
            $this->health->unavailable(
                $account,
                ['subscribers'],
                MetricUnavailableReason::NotSupported,
                MetricScope::Account,
            );
        }

        return $metrics;
    }

    /**
     * What a failed call means for the account.
     *
     * `permission` is a property of the token and aborts the run, `transient`
     * clears itself and is only logged, and anything else is an anomaly worth a
     * Sentry report. Google nests the machine-readable verdict at
     * error.errors[0].reason; HTTP 401 is treated as a permission refusal on
     * its own, since a rejected token carries no useful reason.
     */
    private function classify(\Throwable $e): string
    {
        if (! $e instanceof RequestException) {
            return 'unknown';
        }

        $reason = $this->reasonCode($e);

        if ($e->response->status() === 401 || ($reason !== null && in_array($reason, self::SCOPE_REFUSAL_REASON_CODES, true))) {
            return 'permission';
        }

        if ($reason !== null && in_array($reason, self::TRANSIENT_REASON_CODES, true)) {
            return 'transient';
        }

        return 'unknown';
    }

    /**
     * Google's own reason string for a failure, e.g. `quotaExceeded`.
     */
    private function reasonCode(\Throwable $e): ?string
    {
        if (! $e instanceof RequestException) {
            return null;
        }

        $reason = $e->response->json('error.errors.0.reason');

        return is_string($reason) ? $reason : null;
    }

    /**
     * Record that the token cannot read this scope's statistics, and stop
     * asking.
     *
     * Every metric in a scope comes off that scope's one call, so the whole
     * catalogue for it is flagged rather than the chunk that happened to fail
     * first — without the flag the report cannot tell a refused metric from a
     * measured zero, and the failure is reported to Sentry every four hours
     * forever on a verdict only a reconnect can change.
     */
    private function flagScopeRefusal(Account $account, \Throwable $e, MetricScope $scope = MetricScope::Post): void
    {
        $set = $this->metricSet($account);

        Log::warning('YouTube analytics: token cannot read statistics, aborting fetch', [
            'account_id' => $account->id,
            'scope' => $scope->value,
            'status' => $e instanceof RequestException ? $e->response->status() : null,
            'reason' => $this->reasonCode($e),
        ]);

        $this->health->unavailable(
            $account,
            $scope === MetricScope::Account ? $set->accountKeys() : $set->postKeys(),
            MetricUnavailableReason::PermissionMissing,
            $scope,
        );
    }

    private function tokenFor(Account $account): ?string
    {
        $session = json_decode((string) $account->session, true);

        $token = is_array($session) ? ($session['access_token'] ?? null) : null;

        return is_string($token) && $token !== '' ? $token : null;
    }
}
