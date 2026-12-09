<?php

namespace App\Services\Analytics\Drivers;

use App\Contracts\AccountAnalyticsDriver;
use App\Contracts\AnalyticsDriver;
use App\Contracts\DescribesMetrics;
use App\Enums\Analytics\MetricRole;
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

class XAnalyticsDriver implements AccountAnalyticsDriver, AnalyticsDriver, DescribesMetrics
{
    use ReportsAnalyticsFailures;

    private const ACCOUNT_METRIC_MAP = [
        'followers_count' => 'followers',
        'following_count' => 'following',
        'tweet_count' => 'posts',
    ];

    private const METRIC_MAP = [
        'impression_count' => 'impressions',
        'like_count' => 'likes',
        'reply_count' => 'replies',
        'retweet_count' => 'reposts',
        'quote_count' => 'quotes',
        'bookmark_count' => 'bookmarks',
    ];

    public function __construct(private readonly MetricHealthRecorder $health) {}

    /**
     * X collection ships switched off — config('analytics.disabled_socials')
     * defaults to `x`, partly because the fetch asks for non_public_metrics
     * and organic_metrics, which need an API tier most accounts do not have.
     * The catalogue is still declared in full: a paused platform has to be
     * able to describe every stored number so the page can show the last
     * values and say collection is paused, rather than show nothing at all.
     * Whether a metric is paused is decided by the report layer, never here.
     */
    public function metricSet(Account $account): MetricSet
    {
        return new MetricSet(
            social: 'x',
            metrics: [
                MetricDefinition::post(
                    key: 'impressions',
                    label: 'Impressions',
                    definition: 'Times this post was shown on a screen. The same person seeing it twice counts twice, so this is not a count of people.',
                    unit: MetricUnit::Events,
                    role: MetricRole::Audience,
                    headline: true,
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
                    key: 'replies',
                    label: 'Replies',
                    definition: 'Replies left on this post, including replies to other replies.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'reposts',
                    label: 'Reposts',
                    definition: 'Times this post was reposted as-is. Reposts with added commentary are counted separately under Quotes.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Amplification,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'quotes',
                    label: 'Quotes',
                    definition: 'Times someone reposted this post with their own commentary added.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Amplification,
                ),
                MetricDefinition::post(
                    key: 'bookmarks',
                    label: 'Bookmarks',
                    definition: 'Times this post was saved to a private bookmark list. Nobody else sees a bookmark, so it is private interest rather than public engagement.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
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
                    definition: 'Total posts on this profile, including anything published outside Zilfu.',
                    unit: MetricUnit::Count,
                ),
            ],
            interactions: InteractionsDefinition::components(
                keys: ['likes', 'replies', 'reposts', 'quotes', 'bookmarks'],
                label: 'Interactions',
                definition: 'Likes, replies, reposts, quotes and bookmarks added together. X reports no total of its own, so this is summed from the parts.',
            ),
            rates: [
                new RateDefinition(
                    key: 'engagement_rate',
                    label: 'Engagement rate',
                    definition: 'Interactions divided by impressions — the share of times this post was shown that ended in someone interacting with it. Because X impressions count deliveries rather than people, this reads lower than published benchmarks.',
                    numeratorKey: RateDefinition::INTERACTIONS,
                    denominatorKey: 'impressions',
                ),
            ],
        );
    }

    /**
     * Every metric this run failed to bring back is recorded against the
     * account, because on disk a refused metric and a genuine zero are the same
     * absence: without a flag, impressions X declined to serve came back as a
     * measured 0 under an Ok status, and the engagement rate above it read "—"
     * because the pooled denominator was that same fabricated 0.
     *
     * Three paths abandon something, and only two of them lose a declared
     * metric:
     *
     * - A refused request loses every post metric for the whole run, since one
     *   call carries all six keys for a chunk of up to 100 tweets. Whether that
     *   is worth flagging depends on the failure, see below.
     * - A tweet X returns for an id no post claims is discarded; that can only
     *   happen if X echoes an id we did not ask for, and it costs no declared
     *   metric.
     * - A metric name outside METRIC_MAP is dropped. url_link_clicks and
     *   user_profile_clicks arrive on every elevated response and nothing
     *   declares them, so this is routine and flags nothing.
     *
     * A 403 is the one durable request failure and it aborts the run: X gates
     * non_public_metrics and organic_metrics behind the app's access level, so
     * the remaining chunks would be refused identically. Rate limits are the
     * opposite — X's are aggressive, a 429 says nothing about what this token
     * may read, and reportFailure() already keeps them out of Sentry — so a
     * non-403 failure is skipped without a flag and without poisoning the sweep
     * below.
     */
    public function fetch(Account $account, Collection $posts): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];

        $byPlatformId = $posts
            ->filter(fn ($post) => ! empty($post->metadata['platform_id'] ?? null))
            ->keyBy(fn ($post) => $post->metadata['platform_id']);

        if ($byPlatformId->isEmpty()) {
            return [];
        }

        $results = [];
        $supplied = [];
        $abandoned = false;

        foreach ($byPlatformId->keys()->chunk(100) as $chunk) {
            try {
                $response = Http::withToken($token)
                    ->get('https://api.x.com/2/tweets', [
                        'ids' => $chunk->implode(','),
                        'tweet.fields' => 'public_metrics,non_public_metrics,organic_metrics',
                    ])
                    ->throw()
                    ->json();
            } catch (\Throwable $e) {
                if ($this->isAccessDenied($e)) {
                    $missing = $this->undeliveredKeys($account, $supplied);

                    Log::warning('X analytics: metric fields refused by the API, aborting account fetch', [
                        'account_id' => $account->id,
                        'status' => $e->response->status(),
                        'metrics' => $missing,
                        'body' => mb_substr($e->response->body(), 0, 500),
                    ]);

                    $this->health->unavailable($account, $missing, MetricUnavailableReason::NotSupported);

                    return $results;
                }

                $this->reportFailure($e);

                $abandoned = true;

                continue;
            }

            foreach ($response['data'] ?? [] as $tweet) {
                $post = $byPlatformId->get($tweet['id']);

                if (! $post) {
                    continue;
                }

                $metrics = array_merge(
                    $tweet['public_metrics'] ?? [],
                    $tweet['non_public_metrics'] ?? [],
                    $tweet['organic_metrics'] ?? [],
                );

                $mapped = [];

                foreach ($metrics as $name => $value) {
                    $key = self::METRIC_MAP[$name] ?? null;

                    if (! $key) {
                        continue;
                    }

                    $mapped[$key] = (int) $value;
                }

                if ($mapped !== []) {
                    $results[$post->id] = $mapped;
                    $supplied = [...$supplied, ...array_keys($mapped)];
                }
            }
        }

        if (! $abandoned) {
            $this->flagOmittedMetrics($account, $supplied);
        }

        return $results;
    }

    public function fetchAccountMetrics(Account $account): array
    {
        $session = json_decode((string) $account->session, true);
        $token = $session['access_token'] ?? null;

        if (! $token) {
            return [];
        }

        try {
            $response = Http::withToken($token)
                ->get('https://api.x.com/2/users/me', [
                    'user.fields' => 'public_metrics',
                ])
                ->throw()
                ->json();
        } catch (\Throwable $e) {
            $this->reportFailure($e);

            return [];
        }

        $publicMetrics = $response['data']['public_metrics'] ?? [];

        $metrics = [];

        foreach (self::ACCOUNT_METRIC_MAP as $field => $key) {
            if (isset($publicMetrics[$field])) {
                $metrics[$key] = (int) $publicMetrics[$field];
            }
        }

        return $metrics;
    }

    /**
     * Record the metrics a successful run never delivered.
     *
     * X answers 200 with the fields it is willing to serve and silently omits
     * the rest, so a metric can be refused without a single error in sight —
     * the tier that gates non_public_metrics and organic_metrics also decides
     * whether impression_count reaches public_metrics, and a token without that
     * access returns the same trimmed payload on every run. Left unrecorded,
     * those keys were served as measured zeros.
     *
     * Judged across the whole run rather than per tweet, because one post
     * missing a key it never had proves nothing about the account: only a key no
     * tweet in the run carried was actually withheld. A run that brought nothing
     * back at all is not evidence either — no tweets, or every requested id
     * deleted, says nothing about field access — so it flags nothing and leaves
     * CollectionStatus to report that nothing has been collected yet.
     *
     * Flags here are safe to record optimistically because they self-heal: the
     * job clears the flag on every key that comes back, so a metric that returns
     * once the app's access level changes stops claiming to be unavailable on
     * that same run.
     *
     * @param  list<string>  $supplied
     */
    private function flagOmittedMetrics(Account $account, array $supplied): void
    {
        if ($supplied === []) {
            return;
        }

        $missing = $this->undeliveredKeys($account, $supplied);

        if ($missing === []) {
            return;
        }

        Log::warning('X analytics: metrics omitted from every tweet in the run, recorded as unavailable', [
            'account_id' => $account->id,
            'metrics' => $missing,
        ]);

        $this->health->unavailable($account, $missing, MetricUnavailableReason::NotSupported);
    }

    /**
     * The declared post metrics this run did not deliver — the narrowest honest
     * key set, so a chunk that came back before a later one was refused keeps
     * the keys it supplied.
     *
     * @param  list<string>  $supplied
     * @return list<string>
     */
    private function undeliveredKeys(Account $account, array $supplied): array
    {
        return array_values(array_diff($this->metricSet($account)->postKeys(), $supplied));
    }

    /**
     * Whether X refused the request outright rather than failing transiently.
     *
     * 403 is the only status that carries that meaning here: X answers 429 for
     * its rate limits, 5xx for its own outages and 401 for a token the OAuth
     * layer has to refresh or disconnect, none of which say anything about which
     * fields this app may read.
     *
     * The refusal is always recorded as NotSupported, never PermissionMissing,
     * and the driver deliberately does not try to tell the two apart. X spells
     * an app-tier gate and a token-scope shortfall as the same bare 403 on the
     * same request, and the gate is the one Zilfu actually hits: the elevated
     * fields are bound to the developer app's access level, which is identical
     * for every connected account and cannot be changed by reconnecting one.
     * PermissionMissing would offer exactly that — its remedy is "reconnect" —
     * and taking it resets the account's health, republishing the refused
     * metrics as confident zeros until the next fetch re-flags them, after which
     * the same useless button returns. Between a flag that promises a fix and
     * one that promises nothing, the honest answer for X is nothing.
     */
    private function isAccessDenied(\Throwable $e): bool
    {
        return $e instanceof RequestException && $e->response->status() === 403;
    }
}
