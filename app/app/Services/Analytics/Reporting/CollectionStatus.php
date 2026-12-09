<?php

namespace App\Services\Analytics\Reporting;

use App\Enums\Analytics\CollectionState;
use App\Enums\Analytics\MetricScope;
use App\Enums\Analytics\MetricStatus;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Models\Account;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use App\Services\Analytics\Metrics\MetricSet;
use Carbon\Carbon;

/**
 * Resolves how much of an account's analytics can be trusted right now, once
 * per report, so no consumer has to re-derive it from a missing key.
 */
class CollectionStatus
{
    /** Matches the everyFourHours() schedule on analytics:fetch. */
    public const CADENCE_HOURS = 4;

    /** Matches the published_at floor in FetchPostAnalytics. */
    public const POLLING_WINDOW_DAYS = 90;

    public function __construct(
        private readonly AnalyticsManager $manager,
        private readonly MetricHealthRecorder $health,
    ) {}

    /**
     * @return array{state: CollectionState, reason: string|null, remedy: string|null, last_collected_at: string|null, cadence_hours: int, polling_window_days: int}
     */
    public function for(Account $account, ?MetricSet $set): array
    {
        $state = $this->state($account, $set);
        $reason = $this->reason($account, $state);

        return [
            'state' => $state,
            'reason' => $reason,
            'remedy' => $this->remedy($account, $state),
            'last_collected_at' => $this->lastCollectedAt($account)?->toIso8601String(),
            'cadence_hours' => self::CADENCE_HOURS,
            'polling_window_days' => self::POLLING_WINDOW_DAYS,
        ];
    }

    /**
     * The one next step worth offering.
     *
     * A collection held up by flagged metrics takes its next step from those
     * flags rather than from the state: no reconnect can restore a metric the
     * platform removed, and offering the button anyway runs a health reset that
     * republishes the dead metric as a confident zero until the next fetch
     * re-flags it — the same useless button then returns.
     *
     * Which flag speaks is decided by how actionable it is, never by how many
     * metrics carry it. A Facebook Page routinely carries both of Meta's
     * failure modes at once — three metrics removed in June 2026 and two the
     * token predates the scope for — and counting flags offered nothing at all,
     * because deprecation has no remedy, while every affected row underneath
     * said "reconnect" and reconnecting genuinely brought comments and shares
     * back. Counting answers "what is most broken"; a button has to answer
     * "what can the reader do", and those are different questions.
     *
     * An account carrying no actionable flag falls back to its state's own
     * remedy, so a never-collected account with nothing recorded against it
     * still has nothing to do but wait.
     */
    private function remedy(Account $account, CollectionState $state): ?string
    {
        if (! in_array($state, [CollectionState::Partial, CollectionState::NeverCollected], true)) {
            return $state->remedy();
        }

        return $this->actionableRemedy($account) ?? $state->remedy();
    }

    /**
     * The most actionable remedy any flagged metric carries, in the order a
     * reader would rather hear them: doing something beats waiting for
     * something.
     */
    private function actionableRemedy(Account $account): ?string
    {
        $offered = array_map(
            fn (MetricUnavailableReason $reason): ?string => $reason->remedy(),
            $this->flaggedReasons($account),
        );

        foreach (['reconnect', 'wait'] as $remedy) {
            if (in_array($remedy, $offered, true)) {
                return $remedy;
            }
        }

        return null;
    }

    private function state(Account $account, ?MetricSet $set): CollectionState
    {
        if ($set === null || ! $this->manager->hasDriver($account->social)) {
            return CollectionState::Unsupported;
        }

        if ($account->disconnected_at !== null) {
            return CollectionState::Disconnected;
        }

        if (! in_array($account->social, $this->manager->supported(), true)) {
            return CollectionState::Paused;
        }

        if ($this->lastCollectedAt($account) === null) {
            return CollectionState::NeverCollected;
        }

        return $this->unavailableKeys($account, $set) === []
            ? CollectionState::Ok
            : CollectionState::Partial;
    }

    /**
     * A recorded flag outranks "nothing has come back yet" here too.
     *
     * An Instagram account whose token lacks instagram_manage_insights fails
     * every post-insights call from the first run onwards, so the driver flags
     * all seven post metrics and the job never stamps a collection. Reporting
     * that as not_collected_yet told the reader to wait for a sync that fails
     * identically every four hours, and offered no reconnect anywhere on the
     * page — the account could not recover from the state the report put it in.
     * "Never collected" is the absence of a diagnosis; a flag is one.
     */
    private function reason(Account $account, CollectionState $state): ?string
    {
        return match ($state) {
            CollectionState::Paused => MetricUnavailableReason::SocialDisabled->value,
            CollectionState::Unsupported => MetricUnavailableReason::NotSupported->value,
            CollectionState::NeverCollected => $this->dominantReason($account)
                ?? MetricUnavailableReason::NotCollectedYet->value,
            CollectionState::Partial => $this->dominantReason($account),
            CollectionState::Disconnected, CollectionState::Ok => null,
        };
    }

    /**
     * The reason behind the most flagged metrics, so a banner can name one
     * cause rather than listing every affected key.
     *
     * Deliberately still a count: this names what is wrong, and the thing most
     * of the account's metrics are held up by is the honest answer to that.
     * What the reader should DO about it is a separate question, answered by
     * remedy() from the same flags — the two can legitimately disagree.
     */
    private function dominantReason(Account $account): ?string
    {
        $counts = [];

        foreach ($this->flaggedReasons($account) as $reason) {
            $counts[$reason->value] = ($counts[$reason->value] ?? 0) + 1;
        }

        if ($counts === []) {
            return null;
        }

        arsort($counts);

        return array_key_first($counts);
    }

    /**
     * Every reason currently recorded against this account, one entry per
     * flagged metric, at whatever scope it was flagged at.
     *
     * @return list<MetricUnavailableReason>
     */
    private function flaggedReasons(Account $account): array
    {
        $reasons = [];

        foreach ($account->analytics_metric_health ?? [] as $entry) {
            $reason = $entry['reason'] ?? null;

            if (! is_string($reason)) {
                continue;
            }

            $parsed = MetricUnavailableReason::tryFrom($reason);

            if ($parsed !== null) {
                $reasons[] = $parsed;
            }
        }

        return $reasons;
    }

    /**
     * When collection last succeeded at either scope.
     *
     * Either, not both: an account whose posts have all aged out of the 90-day
     * window keeps snapshotting its follower count every four hours and is
     * plainly still collecting, and an account on a driver with no account
     * metrics at all only ever stamps the post scope.
     */
    private function lastCollectedAt(Account $account): ?Carbon
    {
        $post = $account->analytics_fetched_at;
        $snapshot = $account->analytics_account_fetched_at;

        if ($post === null || $snapshot === null) {
            return $post ?? $snapshot;
        }

        return $post->gte($snapshot) ? $post : $snapshot;
    }

    /**
     * When collection last succeeded for one scope alone, which is the only
     * question a single metric's status may be answered from.
     *
     * The job records a collection twice per run, and the two are independent:
     * the account snapshot came back while every per-post insights call failed
     * is an ordinary Monday, and the shared stamp it used to write let that run
     * publish views, likes and replies as measured zeros under "Synced just
     * now".
     */
    private function collectedAt(Account $account, MetricScope $scope): ?Carbon
    {
        return $scope === MetricScope::Account
            ? $account->analytics_account_fetched_at
            : $account->analytics_fetched_at;
    }

    /**
     * Every declared metric is checked at its own scope rather than by bare
     * key: Facebook declares `likes` twice, and a deduplicated key list asks
     * about the post reaction while the flag sits on the Page fan count.
     *
     * @return list<string>
     */
    private function unavailableKeys(Account $account, MetricSet $set): array
    {
        $keys = [];

        foreach ($set->metrics as $metric) {
            if ($this->health->reasonFor($account, $metric->key, $metric->scope) !== null) {
                $keys[] = $metric->key;
            }
        }

        return $keys;
    }

    /**
     * The status one metric should be served with, and why.
     *
     * A metric that cannot be trusted is served with a null value rather than
     * a zero: on disk the two are identical, and quoting an uncollected metric
     * as zero is how a Facebook Page with a stale token reported a confident
     * engagement rate built from reactions alone.
     *
     * "Nothing has been collected" is read off the account rather than off the
     * account state, because the state answers a different question: a
     * disconnected account reports Disconnected whether or not it ever
     * collected — reconnecting is the actionable remedy either way — and
     * matching on the state alone let a disconnected account that had never
     * collected serve a zero for every metric, on the one account type this
     * layer exists to protect.
     *
     * A recorded flag outranks everything else here, including a paused social
     * and an account that has never collected. Pausing freezes stored values,
     * but a flagged metric has no stored value to freeze, so serving it as
     * paused would quote a fabricated zero as history; and a flag is a specific,
     * actionable diagnosis where "never collected" is the absence of one.
     * Checking the stamp first is how an Instagram account whose token lacks
     * instagram_manage_insights — flagged on all seven post metrics from its
     * very first run, and therefore never stamped — came to be told to wait for
     * a sync that fails identically every four hours, with no reconnect offered
     * anywhere on the page.
     *
     * The stamp is read at the metric's own scope. The job stamps the account
     * snapshot and the post fetch separately because they succeed separately,
     * and a run whose follower count came back while every insights call failed
     * must not lend its freshness to a post metric.
     *
     * @return array{status: MetricStatus, reason: string|null, remedy: string|null}
     */
    public function forMetric(Account $account, string $key, CollectionState $accountState, MetricScope $scope = MetricScope::Post): array
    {
        $reason = $this->health->reasonFor($account, $key, $scope);

        if ($reason !== null) {
            return [
                'status' => MetricStatus::Unavailable,
                'reason' => $reason->value,
                'remedy' => $reason->remedy(),
            ];
        }

        if ($this->collectedAt($account, $scope) === null) {
            return [
                'status' => MetricStatus::Unavailable,
                'reason' => MetricUnavailableReason::NotCollectedYet->value,
                'remedy' => match ($accountState) {
                    CollectionState::Disconnected => 'reconnect',
                    CollectionState::Paused => null,
                    default => 'wait',
                },
            ];
        }

        if ($accountState === CollectionState::Paused) {
            return [
                'status' => MetricStatus::Paused,
                'reason' => MetricUnavailableReason::SocialDisabled->value,
                'remedy' => null,
            ];
        }

        return ['status' => MetricStatus::Ok, 'reason' => null, 'remedy' => null];
    }
}
