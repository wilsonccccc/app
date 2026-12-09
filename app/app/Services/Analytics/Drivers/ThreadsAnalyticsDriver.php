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

class ThreadsAnalyticsDriver implements AccountAnalyticsDriver, AnalyticsDriver, DescribesMetrics
{
    use ReportsAnalyticsFailures;

    /**
     * Threads' insights API already answers in Zilfu's canonical spelling, so
     * the requested names double as the stored keys. This is what a run starts
     * from; $insightsMetrics is what it goes on asking for.
     *
     * @var list<string>
     */
    private const POST_METRICS = [
        'views',
        'likes',
        'replies',
        'reposts',
        'quotes',
        'shares',
    ];

    /**
     * The metrics still worth asking Threads for, narrowed for the rest of the
     * run whenever Meta rejects one of them.
     *
     * @var list<string>
     */
    private array $insightsMetrics;

    public function __construct(private readonly MetricHealthRecorder $health)
    {
        $this->insightsMetrics = self::POST_METRICS;
    }

    /**
     * Threads splits amplification three ways — a plain repost, a repost with
     * commentary (quote), and a send outside Threads (share) — and all three
     * are kept as separate metrics and all three count as interactions. The
     * earlier implementation folded them into reposts alone, which threw the
     * quote and share counts away entirely.
     */
    public function metricSet(Account $account): MetricSet
    {
        return new MetricSet(
            social: 'threads',
            metrics: [
                MetricDefinition::post(
                    key: 'views',
                    label: 'Views',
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
                    key: 'shares',
                    label: 'Shares',
                    definition: 'Times this post was sent somewhere outside Threads, such as a copied link or a send to another app.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Amplification,
                ),
                MetricDefinition::account(
                    key: 'followers',
                    label: 'Followers',
                    definition: 'Accounts following this profile, as of each daily snapshot.',
                    unit: MetricUnit::People,
                    headline: true,
                ),
            ],
            interactions: InteractionsDefinition::components(
                keys: ['likes', 'replies', 'reposts', 'quotes', 'shares'],
                label: 'Interactions',
                definition: 'Likes, replies, reposts, quotes and shares added together. Threads reports no total of its own, so this is summed from the parts.',
            ),
            rates: [
                new RateDefinition(
                    key: 'engagement_rate',
                    label: 'Engagement rate',
                    definition: 'Interactions divided by views — the share of times this post was shown that ended in someone interacting with it. Because Threads views count deliveries rather than people, this reads lower than published benchmarks.',
                    numeratorKey: RateDefinition::INTERACTIONS,
                    denominatorKey: 'views',
                ),
            ],
        );
    }

    /**
     * Threads answers with every post metric in a single insights call, so a
     * failed call costs all six at once — and on disk a metric Threads refused
     * is indistinguishable from one that was genuinely zero. Each failure is
     * therefore classified before the post is abandoned, so the report can serve
     * "—" where it cannot justify a number:
     *
     * - Token revoked: the account is flagged for reconnection and the run
     *   aborts. No metric flag, because reconnecting resets health anyway.
     * - Insights permission missing: every call this token makes fails the same
     *   way until the user reconnects, so the run aborts and all post metrics
     *   are flagged permission_missing account-wide.
     * - Post gone from the platform: the post is flagged and skipped. Nothing
     *   is uncollectable about the account, so no metric flag.
     * - Metric rejected by Meta: probed one at a time, the survivors kept for
     *   the rest of the run, and only the keys actually lost are flagged.
     * - Anything else — 429, provider 5xx, a dropped connection: reported or
     *   logged and skipped with no flag. Those clear on the next cycle, and a
     *   flag written over a blip publishes a wrong diagnosis (a healthy token
     *   told to reconnect) for the four hours until the next fetch clears it.
     *
     * The run also stops early if the probe leaves nothing to ask for: insights
     * is the only source Threads has, so a list Meta has refused entirely means
     * every remaining post would spend a request to learn the same thing.
     */
    public function fetch(Account $account, Collection $posts): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'];

        $results = [];

        foreach ($posts as $post) {
            $platformId = $post->metadata['platform_id'] ?? null;

            if (! $platformId) {
                continue;
            }

            if ($this->insightsMetrics === []) {
                break;
            }

            try {
                $response = Http::get("https://graph.threads.net/v1.0/{$platformId}/insights", [
                    'metric' => implode(',', $this->insightsMetrics),
                    'access_token' => $token,
                ])->throw()->json();

                $metrics = $this->readInsights($response ?? []);

                if ($metrics !== []) {
                    $results[$post->id] = $metrics;
                }
            } catch (\Throwable $e) {
                if ($this->isTokenRevoked($e)) {
                    $account->update(['disconnected_at' => now()]);

                    Log::warning('Threads analytics: access token revoked, account flagged for reconnection', [
                        'account_id' => $account->id,
                        'body' => mb_substr($e->response->body(), 0, 500),
                    ]);

                    return $results;
                }

                if ($this->isPermissionError($e)) {
                    Log::warning('Threads analytics: token missing threads_manage_insights, aborting account fetch', [
                        'account_id' => $account->id,
                        'status' => $e->response->status(),
                        'body' => mb_substr($e->response->body(), 0, 500),
                    ]);

                    /**
                     * The abort is account-wide, so every post metric this
                     * account declares is uncollected — not just the ones on
                     * the post that happened to fail first.
                     */
                    $this->health->unavailable(
                        $account,
                        $this->metricSet($account)->postKeys(),
                        MetricUnavailableReason::PermissionMissing,
                    );

                    return $results;
                }

                if ($this->isPostUnavailable($e)) {
                    $post->update(['platform_unavailable_at' => now()]);

                    Log::warning('Threads analytics: post no longer available on platform, flagged and skipped', [
                        'post_id' => $post->id,
                        'platform_id' => $platformId,
                    ]);

                    continue;
                }

                if ($this->isInvalidMetric($e)) {
                    $metrics = $this->probeInsightsMetrics($account, $platformId, $token);

                    if ($metrics !== []) {
                        $results[$post->id] = $metrics;
                    }

                    continue;
                }

                $this->reportFailure($e);

                continue;
            }
        }

        return $results;
    }

    /**
     * Lifetime metrics come back under total_value while windowed metrics
     * use a values series, so both shapes are read.
     */
    public function fetchAccountMetrics(Account $account): array
    {
        $session = json_decode((string) $account->session, true);
        $token = $session['access_token'] ?? null;

        if (! $token) {
            return [];
        }

        try {
            $response = Http::get("https://graph.threads.net/v1.0/{$account->sid}/threads_insights", [
                'metric' => 'followers_count',
                'access_token' => $token,
            ])->throw()->json();
        } catch (\Throwable $e) {
            if ($this->isTokenRevoked($e)) {
                $account->update(['disconnected_at' => now()]);

                Log::warning('Threads account metrics: access token revoked, account flagged for reconnection', [
                    'account_id' => $account->id,
                    'body' => mb_substr($e->response->body(), 0, 500),
                ]);

                return [];
            }

            $this->reportFailure($e);

            return [];
        }

        $metrics = [];

        foreach ($response['data'] ?? [] as $item) {
            if (($item['name'] ?? null) !== 'followers_count') {
                continue;
            }

            $value = $item['total_value']['value'] ?? $item['values'][0]['value'] ?? null;

            if ($value !== null) {
                $metrics['followers'] = (int) $value;
            }
        }

        return $metrics;
    }

    /**
     * One insights payload folded into the metrics collected so far. Threads
     * answers in Zilfu's own spelling, so the returned names are the stored
     * keys and no mapping is needed.
     *
     * @param  array<string, mixed>  $response
     * @param  array<string, int>  $metrics
     * @return array<string, int>
     */
    private function readInsights(array $response, array $metrics = []): array
    {
        foreach ($response['data'] ?? [] as $item) {
            if (! isset($item['name'])) {
                continue;
            }

            $metrics[$item['name']] = $item['values'][0]['value'] ?? 0;
        }

        return $metrics;
    }

    /**
     * Meta rejects the whole insights call when any single listed metric has
     * been removed, so the list is asked for one metric at a time: the ones that
     * answer are kept for the rest of the run, and only the ones Threads refused
     * are flagged. Flagging the whole list instead would tell the reader that
     * five live metrics had been deprecated because a sixth was.
     *
     * A metric whose probe fails for any other reason — a rate limit, a provider
     * 5xx — is neither flagged nor dropped: nothing was proven about it, and the
     * next cycle asks again. Only a refusal is evidence.
     *
     * @return array<string, int>
     */
    private function probeInsightsMetrics(Account $account, string $platformId, string $token): array
    {
        $metrics = [];
        $kept = [];
        $rejected = [];

        foreach ($this->insightsMetrics as $metric) {
            try {
                $response = Http::get("https://graph.threads.net/v1.0/{$platformId}/insights", [
                    'metric' => $metric,
                    'access_token' => $token,
                ])->throw()->json();
            } catch (\Throwable $e) {
                if ($this->isInvalidMetric($e)) {
                    $rejected[] = $metric;
                } else {
                    $this->reportFailure($e);

                    $kept[] = $metric;
                }

                continue;
            }

            $kept[] = $metric;
            $metrics = $this->readInsights($response ?? [], $metrics);
        }

        $this->insightsMetrics = $kept;

        if ($rejected === []) {
            return $metrics;
        }

        Log::warning('Threads insights metrics rejected by Meta, continuing without them', [
            'account_id' => $account->id,
            'invalid' => $rejected,
            'valid' => $kept,
        ]);

        $this->health->unavailable($account, $rejected, MetricUnavailableReason::MetricDeprecated);

        return $metrics;
    }

    /**
     * Accounts connected before threads_manage_insights joined the OAuth scopes
     * fail every insights call until the user reconnects, so the whole account
     * fetch is aborted on the first permission error.
     *
     * Threads labels these "THApiException" where Graph says "OAuthException";
     * both are accepted because the endpoint answers with either spelling.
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

        if (! is_array($error) || ! in_array($error['type'] ?? null, ['OAuthException', 'THApiException'], true)) {
            return false;
        }

        $code = (int) ($error['code'] ?? 0);

        return $code === 10 || ($code >= 200 && $code <= 299);
    }

    /**
     * A metric Threads no longer serves. Matched on code 100 plus the word
     * "metric" anywhere in the message, because Threads phrases the refusal
     * several ways ("must be a valid insights metric", "metric[0] must be one of
     * the following values") and only that word is common to all of them.
     *
     * Code 100 alone would be far too broad — Graph also uses it for a deleted
     * post and for the Threads authentication error, which is a revoked token,
     * not a dead metric. Both are matched earlier in fetch() precisely so this
     * looser test can be reached last.
     */
    private function isInvalidMetric(\Throwable $e): bool
    {
        return $e instanceof RequestException
            && (int) $e->response->json('error.code') === 100
            && str_contains(mb_strtolower((string) $e->response->json('error.message')), 'metric');
    }

    /**
     * Threads returns a Graph "object does not exist" error (subcode 33)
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
