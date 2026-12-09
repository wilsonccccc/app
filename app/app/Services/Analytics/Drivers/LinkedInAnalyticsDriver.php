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
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class LinkedInAnalyticsDriver implements AccountAnalyticsDriver, AnalyticsDriver, DescribesMetrics
{
    use ReportsAnalyticsFailures;

    private const ORG_METRIC_MAP = [
        'impressionCount' => 'impressions',
        'uniqueImpressionsCount' => 'unique_impressions',
        'likeCount' => 'likes',
        'commentCount' => 'comments',
        'shareCount' => 'shares',
        'clickCount' => 'clicks',
    ];

    /**
     * One statistics call carries as many URNs as the query string allows, so
     * the fetch is chunked rather than sent whole: the job hands the driver
     * every post published in the last 90 days, and a page that posts daily
     * would otherwise build a single URL of ~90 encoded URNs — past both
     * LinkedIn's list cap and the gateway's URL limit, and a 400 for the whole
     * page instead of a partial result.
     */
    private const ORG_BATCH_SIZE = 20;

    private const MEMBER_METRICS = [
        'IMPRESSION' => 'impressions',
        'MEMBERS_REACHED' => 'reach',
        'REACTION' => 'likes',
        'COMMENT' => 'comments',
        'RESHARE' => 'shares',
        'POST_SAVE' => 'saves',
    ];

    public function __construct(private readonly MetricHealthRecorder $health) {}

    /**
     * LinkedIn is the one platform where the reported metrics depend on the
     * account and not only on the social: organizations are read from the
     * share-statistics API and member profiles from the creator-analytics
     * API, and the two return different fields under different names. The
     * same `urn:li:organization:` test that routes fetch() routes the
     * catalogue, so a number can never be paired with the other set's
     * description. Members also report no account metrics at all — LinkedIn
     * publishes no follower count for a personal profile — which is what
     * makes supportsAudienceHistory() false for them.
     */
    public function metricSet(Account $account): MetricSet
    {
        if (str_starts_with((string) $account->sid, 'urn:li:organization:')) {
            return $this->organizationSet();
        }

        return $this->memberSet();
    }

    /**
     * Organizations report impressions and unique impressions for the same
     * audience, so both are kept: impressions counts every appearance and is
     * the headline because it is the number the LinkedIn page admin view
     * leads with, while unique impressions counts people and is therefore
     * what the engagement rate divides by.
     */
    private function organizationSet(): MetricSet
    {
        return new MetricSet(
            social: 'linkedin',
            metrics: [
                MetricDefinition::post(
                    key: 'impressions',
                    label: 'Impressions',
                    definition: 'Times this post appeared in a LinkedIn feed. The same person seeing it twice counts twice, so this is not a count of people.',
                    unit: MetricUnit::Events,
                    role: MetricRole::Audience,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'unique_impressions',
                    label: 'Unique impressions',
                    definition: 'Members who saw this post at least once, counted once each however often it appeared.',
                    unit: MetricUnit::People,
                    role: MetricRole::Audience,
                ),
                MetricDefinition::post(
                    key: 'likes',
                    label: 'Reactions',
                    definition: 'Reactions on this post, counting every type LinkedIn offers and not only Like.',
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
                    key: 'shares',
                    label: 'Reposts',
                    definition: 'Times this post was reposted to someone else\'s feed.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Amplification,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'clicks',
                    label: 'Clicks',
                    definition: 'Clicks on this post itself, such as its link, image or page name. Reactions and comments are counted separately.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Click,
                ),
                MetricDefinition::account(
                    key: 'followers',
                    label: 'Followers',
                    definition: 'People following this page, as of each daily snapshot.',
                    unit: MetricUnit::People,
                    headline: true,
                ),
            ],
            interactions: InteractionsDefinition::components(
                keys: ['likes', 'comments', 'shares'],
                label: 'Interactions',
                definition: 'Reactions, comments and reposts added together. LinkedIn reports no total of its own, and clicks are left out because a click is a visit rather than an engagement with the post.',
            ),
            rates: [
                new RateDefinition(
                    key: 'engagement_rate',
                    label: 'Engagement rate',
                    definition: 'Interactions divided by unique impressions — the share of the people who saw the post that reacted, commented or reposted. Because LinkedIn unique impressions count people rather than deliveries, this is directly comparable to published benchmarks.',
                    numeratorKey: RateDefinition::INTERACTIONS,
                    denominatorKey: 'unique_impressions',
                ),
            ],
        );
    }

    /**
     * Member profiles get the same impressions-versus-people treatment as
     * organizations, with reach standing in for unique impressions.
     *
     * Saves is gated on the same API version as the fetch, because a metric
     * the configured version cannot request is one this account will never
     * have: declaring it unconditionally would put a permanently blank card on
     * the page for every deployment on the default version.
     */
    private function memberSet(): MetricSet
    {
        $supportsSaves = $this->supportsMemberSaves();

        $saves = $supportsSaves ? [
            MetricDefinition::post(
                key: 'saves',
                label: 'Saves',
                definition: 'Members who saved this post to come back to later.',
                unit: MetricUnit::Actions,
                role: MetricRole::Interaction,
            ),
        ] : [];

        return new MetricSet(
            social: 'linkedin',
            metrics: [
                MetricDefinition::post(
                    key: 'impressions',
                    label: 'Impressions',
                    definition: 'Times this post appeared in a LinkedIn feed. The same person seeing it twice counts twice, so this is not a count of people.',
                    unit: MetricUnit::Events,
                    role: MetricRole::Audience,
                    headline: true,
                ),
                MetricDefinition::post(
                    key: 'reach',
                    label: 'Reach',
                    definition: 'Members who saw this post at least once, counted once each however often it appeared.',
                    unit: MetricUnit::People,
                    role: MetricRole::Audience,
                ),
                MetricDefinition::post(
                    key: 'likes',
                    label: 'Reactions',
                    definition: 'Reactions on this post, counting every type LinkedIn offers and not only Like.',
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
                    key: 'shares',
                    label: 'Reposts',
                    definition: 'Times this post was reposted to someone else\'s feed.',
                    unit: MetricUnit::Actions,
                    role: MetricRole::Amplification,
                    headline: true,
                ),
                ...$saves,
            ],
            interactions: InteractionsDefinition::components(
                keys: $supportsSaves ? ['likes', 'comments', 'shares', 'saves'] : ['likes', 'comments', 'shares'],
                label: 'Interactions',
                definition: $supportsSaves
                    ? 'Reactions, comments, reposts and saves added together, because LinkedIn reports no total of its own for a member profile.'
                    : 'Reactions, comments and reposts added together, because LinkedIn reports no total of its own for a member profile.',
            ),
            rates: [
                new RateDefinition(
                    key: 'engagement_rate',
                    label: 'Engagement rate',
                    definition: $supportsSaves
                        ? 'Interactions divided by reach — the share of the people who saw the post that reacted, commented, reposted or saved it. Because LinkedIn reach counts people rather than deliveries, this is directly comparable to published benchmarks.'
                        : 'Interactions divided by reach — the share of the people who saw the post that reacted, commented or reposted. Because LinkedIn reach counts people rather than deliveries, this is directly comparable to published benchmarks.',
                    numeratorKey: RateDefinition::INTERACTIONS,
                    denominatorKey: 'reach',
                ),
            ],
        );
    }

    /**
     * POST_SAVE only exists as a queryType from LinkedIn-Version 202604, so
     * anything older cannot collect it. Shared by the catalogue and the fetch
     * so the two can never disagree about whether the metric exists.
     */
    private function supportsMemberSaves(): bool
    {
        return (int) config('services.linkedin.api_version') >= 202604;
    }

    public function fetch(Account $account, Collection $posts): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'] ?? null;

        if (! $token) {
            return [];
        }

        if (str_starts_with((string) $account->sid, 'urn:li:organization:')) {
            return $this->fetchOrganization($account, $token, $posts);
        }

        return $this->fetchMember($account, $token, $posts);
    }

    /**
     * LinkedIn exposes no follower count for member profiles, so account
     * metrics are organization-only; member accounts snapshot nothing.
     */
    public function fetchAccountMetrics(Account $account): array
    {
        $session = json_decode($account->session, true);
        $token = $session['access_token'] ?? null;

        if (! $token || ! str_starts_with((string) $account->sid, 'urn:li:organization:')) {
            return [];
        }

        $url = 'https://api.linkedin.com/rest/networkSizes/'
            .rawurlencode($account->sid)
            .'?edgeType=COMPANY_FOLLOWED_BY_MEMBER';

        try {
            $response = $this->http($token)->get($url)->throw()->json();
        } catch (\Throwable $e) {
            $this->logFailure('LinkedIn account metrics: follower count fetch failed', $e, [
                'organization' => $account->sid,
            ]);

            return [];
        }

        if (! isset($response['firstDegreeSize'])) {
            return [];
        }

        return ['followers' => (int) $response['firstDegreeSize']];
    }

    /**
     * @return array<int, array<string, int>>
     */
    private function fetchOrganization(Account $account, string $token, Collection $posts): array
    {
        $byUgcPost = [];
        $byShare = [];

        foreach ($posts as $post) {
            $platformId = $post->metadata['platform_id'] ?? null;

            if (! $platformId) {
                continue;
            }

            if (str_starts_with($platformId, 'urn:li:ugcPost:')) {
                $byUgcPost[$platformId] = $post->id;
            } elseif (str_starts_with($platformId, 'urn:li:share:')) {
                $byShare[$platformId] = $post->id;
            }
        }

        return $this->fetchOrgBatch($account, $token, $byUgcPost, 'ugcPosts')
            + $this->fetchOrgBatch($account, $token, $byShare, 'shares');
    }

    /**
     * @param  array<string, int>  $lookup  URN -> post id
     * @return array<int, array<string, int>>
     */
    private function fetchOrgBatch(Account $account, string $token, array $lookup, string $param): array
    {
        $results = [];

        foreach (array_chunk($lookup, self::ORG_BATCH_SIZE, preserve_keys: true) as $chunk) {
            $results += $this->fetchOrgChunk($account, $token, $chunk, $param);
        }

        return $results;
    }

    /**
     * @param  array<string, int>  $lookup  URN -> post id
     * @return array<int, array<string, int>>
     */
    private function fetchOrgChunk(Account $account, string $token, array $lookup, string $param): array
    {
        if ($lookup === []) {
            return [];
        }

        $orgUrn = (string) $account->sid;
        $encoded = array_map('rawurlencode', array_keys($lookup));

        /**
         * Rest.li 2.0 separates the elements of a `List(...)` query parameter
         * with a literal comma and percent-encodes the elements themselves.
         * Encoding the separator too made LinkedIn read the whole list as one
         * value — a single URN with commas in it — and 400 every batch holding
         * more than one post.
         */
        $listParam = 'List('.implode(',', $encoded).')';
        $url = sprintf(
            'https://api.linkedin.com/rest/organizationalEntityShareStatistics?q=organizationalEntity&organizationalEntity=%s&%s=%s',
            rawurlencode($orgUrn),
            $param,
            $listParam,
        );

        try {
            $response = $this->http($token)->get($url)->throw()->json();
        } catch (\Throwable $e) {
            if ($this->isBatchUnavailable($e)) {
                Post::query()
                    ->whereIn('id', array_values($lookup))
                    ->update(['platform_unavailable_at' => now()]);

                Log::warning('LinkedIn org analytics: no post in batch available on platform, flagged and skipped', [
                    'organization' => $orgUrn,
                    'param' => $param,
                    'post_ids' => array_values($lookup),
                ]);

                return [];
            }

            $this->logFailure('LinkedIn org analytics: batch fetch failed', $e, [
                'organization' => $orgUrn,
                'param' => $param,
            ]);

            /**
             * One share-statistics call carries every post metric a page
             * reports, so a token LinkedIn refuses costs the whole post-scope
             * catalogue at once — the Instagram shape, not the Facebook one.
             * Without the record the batch just returns nothing, the run still
             * stamps a collection off whatever else came back, and impressions,
             * reactions and comments are all served as measured zeros with the
             * engagement rate reading "—" underneath because it divides by one
             * of them.
             *
             * Only a refusal is recorded. A sunset LinkedIn-Version or a
             * malformed query 400s just as durably, but the remedy for those is
             * a deploy rather than a reconnect, and the log plus the Sentry
             * report above is where they belong; a 5xx or a 429 resolves itself
             * on the next four-hourly run.
             */
            if ($this->isTokenRefused($e)) {
                $this->health->unavailable(
                    $account,
                    $this->metricSet($account)->postKeys(),
                    MetricUnavailableReason::PermissionMissing,
                );
            }

            return [];
        }

        $results = [];

        foreach ($response['elements'] ?? [] as $element) {
            $urn = $element['ugcPost'] ?? $element['share'] ?? null;
            $postId = $urn !== null ? ($lookup[$urn] ?? null) : null;

            if (! $postId) {
                continue;
            }

            $stats = $element['totalShareStatistics'] ?? [];
            $metrics = [];

            foreach ($stats as $key => $value) {
                $normalized = self::ORG_METRIC_MAP[$key] ?? null;

                if ($normalized === null) {
                    continue;
                }

                $metrics[$normalized] = (int) $value;
            }

            if ($metrics !== []) {
                $results[$postId] = $metrics;
            }
        }

        return $results;
    }

    /**
     * LinkedIn rejects the whole statistics batch with this 400 only when
     * none of the given share/ugcPost URNs resolve anymore — i.e. every
     * post in the batch was deleted on the platform. Mixed batches succeed
     * with partial elements, so the posts are flagged and excluded from
     * future fetches instead of being reported on every cycle.
     */
    private function isBatchUnavailable(\Throwable $e): bool
    {
        return $e instanceof RequestException
            && $e->response->status() === 400
            && str_contains((string) $e->response->json('message'), 'Unable to get activityIds from any');
    }

    /**
     * LinkedIn returns a 404 NOT_FOUND for a single member post entity once it
     * has been deleted on the platform. The post is flagged and excluded from
     * future fetches instead of being reported on every cycle. The NOT_FOUND
     * message is matched so a generic endpoint 404 does not flag every post.
     */
    private function isPostUnavailable(\Throwable $e): bool
    {
        return $e instanceof RequestException
            && $e->response->status() === 404
            && str_contains((string) $e->response->json('message'), 'NOT_FOUND');
    }

    /**
     * @return array<int, array<string, int>>
     */
    private function fetchMember(Account $account, string $token, Collection $posts): array
    {
        $results = [];
        $memberMetrics = $this->memberMetrics();

        foreach ($posts as $post) {
            $platformId = $post->metadata['platform_id'] ?? null;

            if (! $platformId) {
                continue;
            }

            // The memberCreatorPostAnalytics entity union only accepts share
            // URNs; a ugcPost URN is rejected with a 400 "not a member type of
            // union" on every metric. These legacy member posts can't be
            // analysed here, so skip them instead of reporting on every cycle.
            // Nothing is flagged: the limitation is this one post's, while
            // metric health speaks for the whole account, and the share posts
            // beside it report every metric the profile declares.
            if (str_starts_with($platformId, 'urn:li:ugcPost:')) {
                continue;
            }

            $entity = '(share:'.rawurlencode($platformId).')';
            $metrics = [];

            foreach ($memberMetrics as $queryType => $normalizedKey) {
                $url = sprintf(
                    'https://api.linkedin.com/rest/memberCreatorPostAnalytics?q=entity&entity=%s&queryType=%s&aggregation=TOTAL',
                    $entity,
                    $queryType,
                );

                try {
                    $response = $this->http($token)->get($url)->throw()->json();
                } catch (\Throwable $e) {
                    if ($this->isPostUnavailable($e)) {
                        $post->update(['platform_unavailable_at' => now()]);

                        Log::warning('LinkedIn member analytics: post unavailable on platform, flagged and skipped', [
                            'post_id' => $post->id,
                        ]);

                        continue 2;
                    }

                    $rateLimited = $e instanceof RequestException && $e->response->status() === 429;

                    $this->logFailure(
                        $rateLimited
                            ? 'LinkedIn member analytics: rate limited, aborting account fetch'
                            : 'LinkedIn member analytics: metric fetch failed',
                        $e,
                        ['post_id' => $post->id, 'queryType' => $queryType],
                    );

                    /**
                     * A rate limit is the one failure that is over by the next
                     * run, so it records no health: the account is simply
                     * fetched again in four hours, and a flag that outlives its
                     * cause would sit on the page until a later run happened to
                     * collect the same key.
                     */
                    if ($rateLimited) {
                        if ($metrics !== []) {
                            $results[$post->id] = $metrics;
                        }

                        return $results;
                    }

                    $this->recordRefusedMetric($account, $normalizedKey, $e);

                    continue;
                }

                $count = 0;

                foreach ($response['elements'] ?? [] as $element) {
                    $count += (int) ($element['count'] ?? 0);
                }

                $metrics[$normalizedKey] = $count;
            }

            if ($metrics !== []) {
                $results[$post->id] = $metrics;
            }
        }

        return $results;
    }

    /**
     * Older API versions reject the whole request with a 400 enum error when
     * POST_SAVE is asked for.
     *
     * @return array<string, string>
     */
    private function memberMetrics(): array
    {
        $metrics = self::MEMBER_METRICS;

        if (! $this->supportsMemberSaves()) {
            unset($metrics['POST_SAVE']);
        }

        return $metrics;
    }

    /**
     * Record that one member metric came back with nothing, when the failure is
     * one that will repeat identically until something outside this run changes.
     *
     * A member post is fetched one queryType at a time, so a single refusal
     * costs exactly one stored key while its siblings land normally. The post
     * therefore still reaches FetchPostAnalytics with a non-empty metric list,
     * the run stamps a collection, and the missing key is indistinguishable on
     * disk from a genuine zero: Reach was published as a confident 0 for a
     * profile LinkedIn had never let us ask, with the engagement rate below it
     * reading "—" because it divides by that same 0.
     *
     * Nothing is recorded for a transient failure. LinkedIn's analytics gateway
     * 500s chronically on individual posts and rate-limits without warning, and
     * both are gone by the next four-hourly run — a flag for either would
     * outlive its cause and claim a metric is broken that is not.
     */
    private function recordRefusedMetric(Account $account, string $key, \Throwable $e): void
    {
        $reason = match (true) {
            $this->isTokenRefused($e) => MetricUnavailableReason::PermissionMissing,
            $this->isRejectedQueryType($e) => MetricUnavailableReason::MetricDeprecated,
            default => null,
        };

        if ($reason === null) {
            return;
        }

        $this->health->unavailable($account, $this->declaredPostKeys($account, [$key]), $reason);
    }

    /**
     * Narrow a set of normalized keys to the ones this account actually
     * declares.
     *
     * LinkedIn is the one platform whose catalogue depends on the account and
     * not only on the social, so a key list taken from the fetch side cannot be
     * trusted to name something the report will ask about: `saves` exists only
     * on API versions from 202604, and the organization and member sets share no
     * complete key list at all. A flag on a key the account never declares is
     * invisible to CollectionStatus and counts towards the dominant reason a
     * banner names, so it is dropped here rather than stored.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function declaredPostKeys(Account $account, array $keys): array
    {
        return array_values(array_intersect($keys, $this->metricSet($account)->postKeys()));
    }

    /**
     * LinkedIn is refusing the stored token rather than failing to answer: it
     * either predates the scope the analytics endpoint needs (403 ACCESS_DENIED,
     * which is what a member profile connected before r_member_postAnalytics
     * gets) or is no longer valid at all (401). Both repeat on every run until
     * the account is reconnected, which is exactly what PermissionMissing
     * offers.
     */
    private function isTokenRefused(\Throwable $e): bool
    {
        return $e instanceof RequestException
            && in_array($e->response->status(), [401, 403], true);
    }

    /**
     * LinkedIn rejected the queryType itself — the enum no longer accepts it on
     * the configured version. Matched on the field name rather than the bare 400
     * so a malformed query, which costs every metric equally and is our bug
     * rather than the platform's, is not filed against one metric as though
     * LinkedIn had removed it.
     */
    private function isRejectedQueryType(\Throwable $e): bool
    {
        return $e instanceof RequestException
            && $e->response->status() === 400
            && str_contains((string) $e->response->json('message'), 'queryType');
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function logFailure(string $message, \Throwable $e, array $context): void
    {
        if ($e instanceof RequestException) {
            $context['status'] = $e->response->status();
            $context['body'] = mb_substr($e->response->body(), 0, 500);
        }

        $context['error'] = $e->getMessage();
        $context['api_version'] = config('services.linkedin.api_version');

        Log::error($message, $context);

        // LinkedIn's analytics gateway 500s chronically on individual posts
        // (GATEWAY_INTERNAL_ERROR). A provider-side 5xx is retried next cycle
        // and already visible through the log above, so it isn't reported as
        // an exception on every cycle.
        if ($e instanceof RequestException && $e->response->status() >= 500) {
            return;
        }

        $this->reportFailure($e);
    }

    private function http(string $token): PendingRequest
    {
        return Http::withToken($token)
            ->connectTimeout(5)
            ->timeout(10)
            ->withHeaders([
                'LinkedIn-Version' => config('services.linkedin.api_version'),
                'X-Restli-Protocol-Version' => '2.0.0',
            ]);
    }
}
