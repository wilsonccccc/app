<?php

namespace App\Services\Analytics\Metrics;

use App\Enums\Analytics\MetricScope;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Models\Account;
use App\Services\Analytics\ReportCache;

/**
 * Records why a metric could not be collected, at the moment the driver finds
 * out.
 *
 * This has to be written rather than inferred. Once stored, a metric the
 * platform refused and a metric that was genuinely zero are the same absence —
 * so without a record the report layer has to choose between showing a zero it
 * cannot justify and hiding a real one.
 *
 * Health is deliberately cleared whenever a metric is collected successfully:
 * a Facebook Page that was reconnected after a missing-permission failure must
 * stop claiming permission_missing, or the warning outlives the problem
 * forever. That only ever happens across runs, though — within one run the
 * driver's flag outranks the job's collected-key list, which is unioned across
 * posts and therefore cannot testify for the posts the platform refused.
 *
 * Entries are keyed "{scope}:{key}", never by the bare key. Facebook declares
 * `likes` at both scopes on purpose — the Like reaction on a post and the
 * Page's fan count — so a bare key made the two share one flag: snapshotting
 * the fan count cleared the warning on post likes, and a post-likes failure
 * marked a fan count that collected perfectly well as unavailable.
 */
class MetricHealthRecorder
{
    /**
     * Entries flagged by this instance, keyed "{account}|{scope}:{key}".
     *
     * The recorder is registered as a `scoped` binding (see
     * AppServiceProvider), so this set lives exactly as long as one request or
     * one queued job — which is the notion of "this run" that `collected()`
     * needs. The account id is part of the key because one run can flag several
     * accounts, and no account's flags may speak for another's.
     *
     * @var array<string, true>
     */
    private array $flagged = [];

    /**
     * Flag one or more metrics as uncollectable for this account.
     *
     * Re-flagging the same reason saves nothing and busts nothing: the `since`
     * branch below keeps the original timestamp, so the rebuilt map is
     * identical to the stored one and there is no change to publish. That guard
     * is what makes the flag safe to record from inside a per-post loop —
     * Facebook records the same missing pages_read_user_content once per post,
     * and each of those calls used to write the row again and mint a fresh
     * ReportCache generation. The generation token is global, so ~90 identical
     * re-flags in one fetch evicted every cached report for every space in the
     * install, four times a day, and no page, REST call or MCP call could ever
     * hit the six-hour report cache.
     *
     * @param  list<string>  $keys
     */
    public function unavailable(Account $account, array $keys, MetricUnavailableReason $reason, MetricScope $scope = MetricScope::Post): void
    {
        if ($keys === []) {
            return;
        }

        $stored = $account->analytics_metric_health ?? [];
        $health = $stored;

        foreach ($keys as $key) {
            $entry = $this->entryKey($key, $scope);

            $health[$entry] = [
                'reason' => $reason->value,
                'since' => ($health[$entry]['reason'] ?? null) === $reason->value
                    ? ($health[$entry]['since'] ?? now()->toIso8601String())
                    : now()->toIso8601String(),
            ];
        }

        if ($health !== $stored) {
            $account->forceFill(['analytics_metric_health' => $health])->save();

            $this->bustReports();
        }

        $this->rememberFlagged($account, $keys, $scope);
    }

    /**
     * Clear the flag on every metric that just came back with a value, leaving
     * flags on metrics that are still missing.
     *
     * Metrics flagged during this same run are never cleared. The keys a fetch
     * reports as collected are unioned across every post it read, so a key that
     * came back on some posts is no evidence that the posts whose call was
     * refused collected it: Meta refusing comments and shares on the first five
     * posts and answering for the next fifteen used to delete the flag the
     * driver had written seconds earlier in the same job, and the report then
     * served Interactions and engagement rate as `ok` with the refused posts
     * quietly coalescing to zero — no banner, no reconnect.
     *
     * A flag left by an earlier run is still cleared, because that is the only
     * thing that makes a reconnected Page stop claiming permission_missing.
     *
     * @param  list<string>  $keys
     */
    public function collected(Account $account, array $keys, MetricScope $scope = MetricScope::Post): void
    {
        $health = $account->analytics_metric_health ?? [];

        if ($health === [] || $keys === []) {
            return;
        }

        $entries = array_filter(
            array_map(fn (string $key): string => $this->entryKey($key, $scope), $keys),
            fn (string $entry): bool => ! isset($this->flagged[$this->runKey($account, $entry)]),
        );

        $remaining = array_diff_key($health, array_flip($entries));

        if ($remaining === $health) {
            return;
        }

        $account->forceFill([
            'analytics_metric_health' => $remaining === [] ? null : $remaining,
        ])->save();

        $this->bustReports();
    }

    /**
     * Drop every flag. Called when an account reconnects, because the token
     * that caused the failures no longer exists.
     */
    public function reset(Account $account): void
    {
        if ($account->analytics_metric_health === null) {
            return;
        }

        $account->forceFill(['analytics_metric_health' => null])->save();

        $this->bustReports();
    }

    /**
     * Cached reports bake metric health in, so changing it has to invalidate
     * them.
     *
     * This matters most on reconnect, which is the one health change that
     * happens outside the fetch cycle: without it the user clicks the
     * "Reconnect" button the banner itself offers, comes back, and is still
     * told the connection is missing a permission until the next four-hourly
     * fetch — the remedy loop the page advertises appears not to work.
     */
    private function bustReports(): void
    {
        ReportCache::bust();
    }

    /**
     * The recorded reason for a metric, or null when it is healthy.
     */
    public function reasonFor(Account $account, string $key, MetricScope $scope = MetricScope::Post): ?MetricUnavailableReason
    {
        $reason = $account->analytics_metric_health[$this->entryKey($key, $scope)]['reason'] ?? null;

        return is_string($reason)
            ? MetricUnavailableReason::tryFrom($reason)
            : null;
    }

    /**
     * The storage key one metric's health is filed under.
     */
    private function entryKey(string $key, MetricScope $scope): string
    {
        return $scope->value.':'.$key;
    }

    /**
     * Note that these metrics were flagged during this run.
     *
     * Recorded whether or not the stored map changed: a re-flag of the same
     * reason writes nothing, but it is still the driver saying "not this run",
     * which is exactly what `collected()` has to honour. Called after the save
     * so an account that had no id yet is keyed by the one it now has.
     *
     * @param  list<string>  $keys
     */
    private function rememberFlagged(Account $account, array $keys, MetricScope $scope): void
    {
        foreach ($keys as $key) {
            $this->flagged[$this->runKey($account, $this->entryKey($key, $scope))] = true;
        }
    }

    /**
     * The in-run key for one account's metric entry — the storage key prefixed
     * with the account it belongs to, so two accounts flagged in the same run
     * never share a bucket.
     */
    private function runKey(Account $account, string $entry): string
    {
        return $account->getKey().'|'.$entry;
    }
}
