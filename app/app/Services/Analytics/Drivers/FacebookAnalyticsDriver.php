<?php

namespace App\Services\Analytics\Drivers;

use App\Contracts\AccountAnalyticsDriver;
use App\Contracts\AnalyticsDriver;
use App\Contracts\DescribesMetrics;
use App\Enums\Analytics\MetricRole;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Enums\Analytics\MetricUnit;
use App\Enums\ScopeGrant;
use App\Models\Account;
use App\Services\Analytics\Metrics\InteractionsDefinition;
use App\Services\Analytics\Metrics\MetricDefinition;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\Analytics\Metrics\MetricSet;
use App\Services\Analytics\Metrics\RateDefinition;
use App\Services\Analytics\ReportsAnalyticsFailures;
use App\Services\OAuth\AccountScopes;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FacebookAnalyticsDriver implements AccountAnalyticsDriver, AnalyticsDriver, DescribesMetrics
{
    use ReportsAnalyticsFailures;

    private const ACCOUNT_METRIC_MAP = [
        'followers_count' => 'followers',
        'fan_count' => 'likes',
    ];

    /**
     * The metrics only /insights can answer, and therefore the only ones that
     * need read_insights.
     *
     * post_impressions_unique used to sit here as the pair to its successor
     * post_total_media_view_unique. It was removed for all versions in June
     * 2026 and production confirms it: the probe rejects it, and nothing else,
     * on every four-hourly run for every Page. Keeping it cost one
     * guaranteed-failing combined call plus a full probe round — one request
     * per metric — per account per run, so it is gone.
     *
     * Reactions are NOT here on purpose. post_reactions_like_total and
     * post_reactions_love_total need read_insights; the /reactions edge answers
     * the same two numbers under pages_read_engagement, which every account
     * already carries. See fetch().
     */
    private const METRIC_MAP = [
        'post_total_media_view_unique' => 'reach',
        'post_clicks' => 'clicks',
    ];

    /**
     * The reaction types we count, as the field alias each is requested under.
     */
    private const REACTION_METRIC_MAP = [
        'like_reactions' => 'likes',
        'love_reactions' => 'loves',
    ];

    /** @var list<string> */
    private array $insightsMetrics;

    /**
     * Stored keys already flagged as deprecated during this run.
     *
     * A metric Meta has retired is also, trivially, a metric it never reports,
     * so the end-of-run sweep in fetch() would flag it a second time under a
     * vaguer reason and overwrite the accurate one. Deprecation has no remedy
     * and a missing permission has; the page says different things about them,
     * so the first, better answer wins.
     *
     * @var list<string>
     */
    private array $deprecated = [];

    public function __construct(
        private readonly MetricHealthRecorder $health,
        private readonly AccountScopes $scopes,
    ) {
        $this->insightsMetrics = array_keys(self::METRIC_MAP);
    }

    /**
     * `likes` is declared twice on purpose, and only the scope tells the two
     * apart: at post scope it is the Like reaction on one post, at account
     * scope it is the Page's lifetime fan count. They are unrelated numbers
     * that Meta happens to spell the same, which is the reason MetricScope
     * exists at all — so the labels differ too, and nothing downstream can
     * chart one as a continuation of the other.
     */
    public function metricSet(Account $account): MetricSet
    {
        return new MetricSet(
            social: 'facebook',
            metrics: [
                MetricDefinition::post(
                    key: 'reach',
                    label: 'Reach',
                    definition: 'People who saw this post at least once, counted once each however often it appeared.',
                    unit: MetricUnit::People,
                    role: MetricRole::Audience,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'likes',
                    label: 'Like reactions',
                    definition: 'Like reactions on this post. Other reactions such as Haha, Wow, Sad, Angry and Care are not included.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'loves',
                    label: 'Love reactions',
                    definition: 'Love reactions on this post, counted separately from Like reactions.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
                ),
                MetricDefinition::post(
                    key: 'comments',
                    label: 'Comments',
                    definition: 'Comments left on this post, including replies to other comments.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Interaction,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'shares',
                    label: 'Shares',
                    definition: 'Times someone shared this post to their own feed or a group.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Amplification,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'clicks',
                    label: 'Clicks',
                    definition: 'Clicks anywhere on this post, including links, photos and See more.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Click,
                ),
                MetricDefinition::account(
                    key: 'followers',
                    label: 'Followers',
                    definition: 'People following this Page, as of each daily snapshot.',
                    unit: MetricUnit::People,
                    headline: true,
                ),
                MetricDefinition::account(
                    key: 'likes',
                    label: 'Page likes',
                    definition: 'People who have liked this Page. Someone can follow the Page without liking it, so this differs from followers.',
                    unit: MetricUnit::People,
                ),
            ],
            interactions: InteractionsDefinition::components(
                keys: ['likes', 'loves', 'comments', 'shares'],
                label: 'Interactions',
                definition: 'Like reactions, Love reactions, comments and shares added together. Facebook reports no total of its own, and the reactions it does not report — Haha, Wow, Sad, Angry, Care — are left out.',
            ),
            rates: [
                new RateDefinition(
                    key: 'engagement_rate',
                    label: 'Engagement rate',
                    definition: 'Interactions divided by reach — the share of the people who saw the post that did something with it. Because Facebook reach counts people rather than deliveries, this is directly comparable to published benchmarks.',
                    numeratorKey: RateDefinition::INTERACTIONS,
                    denominatorKey: 'reach',
                ),
            ],
        );
    }

    /**
     * Three calls per post, deliberately separate.
     *
     * /insights needs read_insights, /reactions and shares need only
     * pages_read_engagement, and comments need pages_read_user_content. They
     * used to be two calls with reactions riding on the insights one and shares
     * on the comments one, which meant one missing scope took down metrics that
     * a different scope already paid for: a Page whose token predates
     * pages_read_user_content lost its share count too, and every Page alive
     * lost its reaction counts to a permission none of them have.
     *
     * `$reported` accumulates the insight keys Meta actually answered with,
     * across every post, so the flag at the end can tell "this Page reports no
     * reach at all" from "this one post has none". Flagging per post would mark
     * the whole account unavailable the first time Meta declined to describe a
     * single post — which it does routinely.
     *
     * `$answered` is the other half of that: the sweep only runs when Meta
     * actually answered an insights call. A run where every call 500s reports
     * nothing either, but that is an outage, not a hole in what the Page
     * publishes, and calling it one would blank the page on a bad afternoon.
     *
     * `$refused` is the third state, and it runs the sweep too. A Page that is
     * refused every insights call is not having a bad afternoon — Meta has
     * answered, definitively, that these numbers are not ours to read — and
     * leaving that unflagged is how reach and clicks came back as measured
     * zeroes with a fresh sync stamp over them.
     */
    public function fetch(Account $account, Collection $posts): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];

        $results = [];
        $reported = [];
        $answered = false;
        $refused = false;

        foreach ($posts as $post) {
            $platformId = $post->metadata['platform_id'] ?? null;

            if (! $platformId) {
                continue;
            }

            $metrics = [];

            if ($this->insightsMetrics !== []) {
                try {
                    $insights = Http::get("https://graph.facebook.com/v22.0/{$platformId}/insights", [
                        'metric' => implode(',', $this->insightsMetrics),
                        'access_token' => $token,
                    ])->throw()->json();

                    $answered = true;
                    $metrics = $this->mapInsights($insights, $metrics);
                } catch (\Throwable $e) {
                    if ($this->isTokenRevoked($e)) {
                        $this->disconnectForRevokedToken($account, $e);

                        return $results;
                    }

                    if ($this->isInvalidMetric($e)) {
                        // Meta rejects the whole call when ANY listed metric has
                        // been deprecated. Probe one by one, keep the survivors
                        // for the rest of the run, and continue with those.
                        $metrics = $this->probeInsightsMetrics($account, $platformId, $token, $metrics, $answered);
                    } elseif ($this->isPermissionRefusal($e)) {
                        // read_insights was never granted. That is an account-wide
                        // answer, so stop asking for the rest of the run rather
                        // than paying the same refusal once per post.
                        $this->flagInsightsUnavailable($account, array_values(self::METRIC_MAP));
                        $this->insightsMetrics = [];
                    } elseif ($this->isObjectRefusal($e)) {
                        Log::warning('Facebook analytics: insights refused for this post', [
                            'account_id' => $account->id,
                            'post_id' => $post->id,
                            'platform_id' => $platformId,
                            'message' => $e->getMessage(),
                        ]);

                        $refused = true;
                    } else {
                        // Insights unavailable; fall through and try the rest.
                        $this->reportFailure($e);
                    }
                }

                // $metrics held nothing before the insights call, so its keys
                // now are exactly what /insights answered for this post.
                $reported = [...$reported, ...array_keys($metrics)];
            }

            try {
                $engagement = Http::get("https://graph.facebook.com/v22.0/{$platformId}", [
                    'fields' => 'shares,'
                        .'reactions.type(LIKE).limit(0).summary(total_count).as(like_reactions),'
                        .'reactions.type(LOVE).limit(0).summary(total_count).as(love_reactions)',
                    'access_token' => $token,
                ])->throw()->json();

                $metrics['shares'] = $engagement['shares']['count'] ?? 0;

                foreach (self::REACTION_METRIC_MAP as $alias => $key) {
                    $metrics[$key] = $engagement[$alias]['summary']['total_count'] ?? 0;
                }
            } catch (\Throwable $e) {
                if ($this->isTokenRevoked($e)) {
                    $this->disconnectForRevokedToken($account, $e);

                    return $results;
                }

                if ($this->isPermissionRefusal($e)) {
                    Log::warning('Facebook analytics: reactions and shares refused', [
                        'account_id' => $account->id,
                        'post_id' => $post->id,
                        'message' => $e->getMessage(),
                    ]);

                    $this->health->unavailable(
                        $account,
                        ['shares', ...array_values(self::REACTION_METRIC_MAP)],
                        MetricUnavailableReason::PermissionMissing,
                    );
                } else {
                    $this->reportFailure($e);
                }
            }

            try {
                $comments = Http::get("https://graph.facebook.com/v22.0/{$platformId}", [
                    'fields' => 'comments.summary(true).limit(0)',
                    'access_token' => $token,
                ])->throw()->json();

                $metrics['comments'] = $comments['comments']['summary']['total_count'] ?? 0;
            } catch (\Throwable $e) {
                if ($this->isTokenRevoked($e)) {
                    $this->disconnectForRevokedToken($account, $e);

                    return $results;
                }

                // Page tokens minted before pages_read_user_content joined the
                // OAuth scopes lack it and 400 with code 10 until the page is
                // re-imported. Expected, so not worth a Sentry report — but it
                // silently drops comments, so it must stay visible in the logs.
                if ($this->isMissingPermission($e)) {
                    Log::warning('Facebook analytics: missing pages_read_user_content, comments not collected', [
                        'account_id' => $account->id,
                        'post_id' => $post->id,
                        'message' => $e->getMessage(),
                    ]);

                    $this->health->unavailable($account, ['comments'], MetricUnavailableReason::PermissionMissing);
                } else {
                    $this->reportFailure($e);
                }
            }

            if ($metrics !== []) {
                $results[$post->id] = $metrics;
            }
        }

        if ($answered || $refused) {
            $this->flagInsightsUnavailable($account, array_values(array_diff(
                array_unique(array_values(self::METRIC_MAP)),
                array_unique($reported),
                $this->deprecated,
            )));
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
            $response = Http::get("https://graph.facebook.com/v22.0/{$account->sid}", [
                'fields' => implode(',', array_keys(self::ACCOUNT_METRIC_MAP)),
                'access_token' => $token,
            ])->throw()->json();
        } catch (\Throwable $e) {
            if ($this->isTokenRevoked($e)) {
                $this->disconnectForRevokedToken($account, $e);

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
     * A row Meta describes but puts no value on is skipped rather than stored
     * as zero. The caller reads the keys this wrote to decide what was really
     * reported, and a manufactured zero would testify that a metric came back
     * when it did not — which is the whole failure this driver is guarding
     * against.
     *
     * @param  array<string, int>  $metrics
     * @return array<string, int>
     */
    private function mapInsights(array $insights, array $metrics): array
    {
        foreach ($insights['data'] ?? [] as $item) {
            if (! isset($item['name'])) {
                continue;
            }

            $key = self::METRIC_MAP[$item['name']] ?? null;
            $value = $item['values'][0]['value'] ?? null;

            if ($key === null || $value === null) {
                continue;
            }

            $metrics[$key] = $value;
        }

        return $metrics;
    }

    /**
     * Record that /insights answered for none of these keys.
     *
     * Meta does not error when a token lacks read_insights — it returns 200
     * with an empty `data` array. Nothing downstream can tell that apart from a
     * measured zero, because `MetricSet::value()` coalesces a missing key to 0
     * and `CollectionStatus` serves it as `ok` the moment any other metric
     * stamps the account as collected. That is how a Page with 17.8k followers
     * came to publish a screen of confident zeroes. So the absence is written
     * down here, at the only point that knows about it.
     *
     * The reason decides what the page offers. `reconnect` is only honest for
     * an account that could hold the scope and does not; read_insights is
     * app-owner-only until App Review approves it, so for everyone else the
     * metric genuinely is not available and there is nothing to click.
     *
     * @param  list<string>  $keys
     */
    private function flagInsightsUnavailable(Account $account, array $keys): void
    {
        if ($keys === []) {
            return;
        }

        $this->health->unavailable($account, $keys, $this->insightsReason($account));
    }

    private function insightsReason(Account $account): MetricUnavailableReason
    {
        if (! $account->space?->user?->isAppOwner()) {
            return MetricUnavailableReason::NotSupported;
        }

        return $this->scopes->state($account, 'read_insights') === ScopeGrant::Granted
            ? MetricUnavailableReason::NotSupported
            : MetricUnavailableReason::PermissionMissing;
    }

    /**
     * Whether Meta refused the call for want of a permission.
     *
     * Code 10 is the app-level refusal, code 200 the object-level one; Graph
     * uses both for a missing read_insights depending on how the Page is owned.
     */
    private function isPermissionRefusal(\Throwable $e): bool
    {
        return $e instanceof RequestException
            && in_array((int) $e->response->json('error.code'), [10, 200], true);
    }

    /**
     * Whether Meta declined to load the object at all.
     *
     * Graph's third dialect for the same refusal the two codes above cover:
     * code 100 with subcode 33, under one message — "does not exist, cannot be
     * loaded due to missing permissions, or does not support this operation" —
     * that never says which of the three it means. It was falling through to
     * Sentry, once per post and once per four-hourly run, for a Page whose
     * token is simply refused post data: production shows the same posts
     * answering the reactions and comments calls with codes 200 and 10, which
     * this driver has always classified.
     *
     * Unlike the Instagram and Threads drivers, this does not stamp
     * `platform_unavailable_at`. There the ambiguity is affordable because a
     * post is one call; here the same error arrives for every post of a live
     * Page, and that stamp is permanent, unset by nothing, and would take the
     * post out of comment sync as well as analytics.
     *
     * Insights are not switched off for the rest of the run either. A single
     * deleted post answers this way too, and one of those must not blank the
     * reach of every post behind it.
     */
    private function isObjectRefusal(\Throwable $e): bool
    {
        if (! $e instanceof RequestException || $e->response->status() !== 400) {
            return false;
        }

        $error = $e->response->json('error');

        if (! is_array($error)) {
            return false;
        }

        return (int) ($error['error_subcode'] ?? 0) === 33
            || str_contains((string) ($error['message'] ?? ''), 'does not exist');
    }

    /**
     * @param  array<string, int>  $metrics
     * @param  bool  $answered  Set when any single-metric call came back 200,
     *                          which is what tells the caller Meta spoke at all.
     * @return array<string, int>
     */
    private function probeInsightsMetrics(Account $account, string $platformId, string $token, array $metrics, bool &$answered): array
    {
        $valid = [];

        foreach ($this->insightsMetrics as $metric) {
            try {
                $insights = Http::get("https://graph.facebook.com/v22.0/{$platformId}/insights", [
                    'metric' => $metric,
                    'access_token' => $token,
                ])->throw()->json();
            } catch (\Throwable $e) {
                if (! $this->isInvalidMetric($e)) {
                    $this->reportFailure($e);
                }

                continue;
            }

            $valid[] = $metric;
            $answered = true;
            $metrics = $this->mapInsights($insights, $metrics);
        }

        $rejected = array_values(array_diff($this->insightsMetrics, $valid));

        Log::warning('Facebook insights metrics rejected by Meta, continuing without them', [
            'account_id' => $account->id,
            'platform_id' => $platformId,
            'invalid' => $rejected,
            'valid' => $valid,
        ]);

        $lost = $this->lostStoredKeys($rejected, $valid);

        $this->health->unavailable($account, $lost, MetricUnavailableReason::MetricDeprecated);

        $this->deprecated = array_values(array_unique([...$this->deprecated, ...$lost]));

        // Only narrow on a probe that proved something. A probe where every
        // metric failed is far more likely to be one odd post — a video node
        // that answers no post_* metric at all — than Meta retiring the entire
        // catalogue mid-run, and taking it at its word disabled insights for
        // every remaining post on the account.
        if ($valid !== []) {
            $this->insightsMetrics = $valid;
        }

        return $metrics;
    }

    /**
     * The stored keys a set of rejected Graph metrics actually costs.
     *
     * Not simply the rejected names mapped through METRIC_MAP: `reach` is fed
     * by both post_impressions_unique and its successor
     * post_total_media_view_unique, so losing one of the pair costs nothing and
     * must not flag the key the survivor still fills.
     *
     * @param  list<string>  $rejected
     * @param  list<string>  $valid
     * @return list<string>
     */
    private function lostStoredKeys(array $rejected, array $valid): array
    {
        $lost = array_map(fn (string $metric): string => self::METRIC_MAP[$metric], $rejected);
        $kept = array_map(fn (string $metric): string => self::METRIC_MAP[$metric], $valid);

        return array_values(array_unique(array_diff($lost, $kept)));
    }

    private function isInvalidMetric(\Throwable $e): bool
    {
        return $e instanceof RequestException
            && (int) $e->response->json('error.code') === 100
            && str_contains((string) $e->response->json('error.message'), 'insights metric');
    }

    private function isMissingPermission(\Throwable $e): bool
    {
        return $e instanceof RequestException
            && (int) $e->response->json('error.code') === 10;
    }

    private function disconnectForRevokedToken(Account $account, \Throwable $e): void
    {
        $account->update(['disconnected_at' => now()]);

        Log::warning('Facebook analytics: access token revoked, account flagged for reconnection', [
            'account_id' => $account->id,
            'body' => mb_substr($e->response->body(), 0, 500),
        ]);
    }
}
