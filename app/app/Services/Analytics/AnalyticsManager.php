<?php

namespace App\Services\Analytics;

use App\Contracts\AnalyticsDriver;
use App\Contracts\DescribesMetrics;
use App\Models\Account;
use App\Services\Analytics\Drivers\FacebookAnalyticsDriver;
use App\Services\Analytics\Drivers\InstagramAnalyticsDriver;
use App\Services\Analytics\Drivers\LinkedInAnalyticsDriver;
use App\Services\Analytics\Drivers\PinterestAnalyticsDriver;
use App\Services\Analytics\Drivers\ThreadsAnalyticsDriver;
use App\Services\Analytics\Drivers\TikTokAnalyticsDriver;
use App\Services\Analytics\Drivers\XAnalyticsDriver;
use App\Services\Analytics\Drivers\YouTubeAnalyticsDriver;
use App\Services\Analytics\Metrics\MetricSet;
use App\Services\OAuth\OAuthManager;

class AnalyticsManager
{
    /** @var array<string, class-string<AnalyticsDriver>> */
    protected array $drivers = [
        'instagram' => InstagramAnalyticsDriver::class,
        'threads' => ThreadsAnalyticsDriver::class,
        'tiktok' => TikTokAnalyticsDriver::class,
        'facebook' => FacebookAnalyticsDriver::class,
        'pinterest' => PinterestAnalyticsDriver::class,
        'x' => XAnalyticsDriver::class,
        'linkedin' => LinkedInAnalyticsDriver::class,
        'youtube' => YouTubeAnalyticsDriver::class,
    ];

    /** @var array<int|string, MetricSet|null> */
    protected array $metricSets = [];

    public function __construct(private readonly OAuthManager $oauth) {}

    public function driver(string $social): AnalyticsDriver
    {
        if (! isset($this->drivers[$social])) {
            throw new \InvalidArgumentException("Unsupported analytics driver: {$social}");
        }

        return app($this->drivers[$social]);
    }

    /**
     * Whether a social has a driver at all, regardless of whether polling is
     * switched on for it. Distinct from supported(): a social whose OAuth keys
     * are unset keeps its driver, its stored metrics and its catalogue, and
     * must still be able to describe itself so the analytics page can report
     * that collection is paused.
     */
    public function hasDriver(string $social): bool
    {
        return isset($this->drivers[$social]);
    }

    /**
     * The metric catalogue for an account, or null when its social has no
     * driver or the driver has not been taught to describe itself.
     *
     * Memoised per account id. The manager is a `scoped` binding, so one memo
     * serves exactly one request or one queued job and then dies with it — long
     * enough to spare the loops below, short enough that a worker process cannot
     * accumulate every account it has ever polled or answer for one whose row
     * has since changed. That is safe because a catalogue is a pure
     * declaration read off the account's own attributes — nothing inside a
     * request can make an already-built set wrong. It is worth doing because
     * the callers are loops: PostResource asks once per post, so one page of
     * posts resolved a driver object and rebuilt an identical catalogue per row.
     *
     * Keyed by account and never by social, because LinkedIn organizations and
     * member profiles declare genuinely different metrics. An unsaved model has
     * no id to key by and so bypasses the memo entirely, rather than sharing one
     * null bucket with every other unsaved account — the catalogue drift tests
     * describe both LinkedIn shapes from `->make()` models.
     */
    public function metricSet(Account $account): ?MetricSet
    {
        $id = $account->getKey();

        if ($id === null) {
            return $this->describe($account);
        }

        if (! array_key_exists($id, $this->metricSets)) {
            $this->metricSets[$id] = $this->describe($account);
        }

        return $this->metricSets[$id];
    }

    /**
     * Ask the account's driver to describe itself.
     */
    private function describe(Account $account): ?MetricSet
    {
        if (! $this->hasDriver($account->social)) {
            return null;
        }

        $driver = $this->driver($account->social);

        return $driver instanceof DescribesMetrics
            ? $driver->metricSet($account)
            : null;
    }

    /**
     * Socials with a driver that are enabled (OAuthManager::isEnabled, i.e.
     * their OAuth keys are set) — the list every dispatch site filters on, so
     * a disabled social is never polled. Without the keys its tokens cannot
     * be refreshed anyway.
     *
     * @return array<int, string>
     */
    public function supported(): array
    {
        return array_values(array_filter(
            array_keys($this->drivers),
            $this->oauth->isEnabled(...),
        ));
    }
}
