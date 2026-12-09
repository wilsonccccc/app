<?php

namespace App\Services;

use App\Models\Space;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use SimpleXMLElement;
use Throwable;

class PlatformStatus
{
    /** @var array<string, string> */
    private const SOCIAL_NAMES = [
        'threads' => 'Threads',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'pinterest' => 'Pinterest',
        'linkedin' => 'LinkedIn',
        'x' => 'X',
    ];

    /**
     * Refresh every provider independently, leaving its last fresh answer in
     * place when only that provider's status page cannot be reached.
     *
     * @return array{updated: int, failed: int}
     */
    public function poll(): array
    {
        $updated = 0;
        $failed = 0;

        foreach ($this->sources() as $key => $source) {
            try {
                $response = Http::timeout((int) config('platform-status.timeout_seconds', 5))
                    ->retry(2, 200, throw: false)
                    ->get($source['url']);

                if (! $response->successful()) {
                    throw new RuntimeException("Status page answered HTTP {$response->status()}");
                }

                Cache::put(
                    self::cacheKey($key),
                    [
                        ...$this->stateFrom($source, $response),
                        'status_url' => $source['status_url'],
                        'checked_at' => now()->toIso8601String(),
                    ],
                    now()->addMinutes((int) config('platform-status.fresh_minutes', 15)),
                );

                $updated++;
            } catch (Throwable $exception) {
                $failed++;

                Log::warning('Could not poll a social platform status page.', [
                    'source' => $key,
                    'exception' => $exception,
                ]);
            }
        }

        return ['updated' => $updated, 'failed' => $failed];
    }

    /**
     * Active upstream incidents relevant to accounts in this space.
     *
     * A missing cache entry says nothing about the provider, so it says
     * nothing to the customer. Entries expire when the scheduler stops or a
     * source stays unreachable, preventing an old outage from living forever.
     *
     * @return array<int, array{platform: string, name: string, source: string, source_url: string}>
     */
    public function incidentsFor(?Space $space): array
    {
        if ($space === null) {
            return [];
        }

        $connected = $space->accounts()->distinct()->pluck('social')->all();
        $states = $this->cachedStates();
        $incidents = [];

        foreach ($this->sources() as $key => $source) {
            $state = $states[$key];

            if (! is_array($state) || ($state['status'] ?? null) !== 'degraded') {
                continue;
            }

            foreach (array_intersect($source['socials'], $connected) as $social) {
                $incidents[] = [
                    'platform' => $social,
                    'name' => self::SOCIAL_NAMES[$social] ?? ucfirst($social),
                    'source' => $key,
                    'source_url' => $state['status_url'] ?? $source['status_url'],
                ];
            }
        }

        return $incidents;
    }

    /**
     * The latest provider-level answers for the public status page. Unknown is
     * distinct from operational: it means no fresh poll is currently cached.
     *
     * @return array<int, array{id: string, name: string, status: string, status_url: string, platforms: array<int, string>, notices: array<int, string>, checked_at: string|null}>
     */
    public function providerStatuses(): array
    {
        $states = $this->cachedStates();
        $providers = [];

        foreach ($this->sources() as $key => $source) {
            $state = $states[$key];
            $cachedStatus = is_array($state) ? ($state['status'] ?? null) : null;

            $providers[] = [
                'id' => $key,
                'name' => $source['name'],
                'status' => in_array($cachedStatus, ['operational', 'degraded'], true)
                    ? $cachedStatus
                    : 'unknown',
                'status_url' => $source['status_url'],
                'platforms' => array_map(
                    fn (string $social): string => self::SOCIAL_NAMES[$social] ?? ucfirst($social),
                    $source['socials'],
                ),
                'notices' => is_array($state)
                    ? array_values(array_filter($state['notices'] ?? [], 'is_string'))
                    : [],
                'checked_at' => is_array($state) && is_string($state['checked_at'] ?? null)
                    ? $state['checked_at']
                    : null,
            ];
        }

        return $providers;
    }

    public static function cacheKey(string $source): string
    {
        return "platform_status:v2:{$source}";
    }

    /**
     * Every provider's cached state in one read: these back the shared Inertia
     * props, so a lookup per provider ran on every page load.
     *
     * @return array<string, mixed>
     */
    private function cachedStates(): array
    {
        $keys = array_keys($this->sources());

        if ($keys === []) {
            return [];
        }

        $cached = Cache::many(array_map(self::cacheKey(...), $keys));

        return array_combine($keys, array_map(fn (string $key): mixed => $cached[self::cacheKey($key)] ?? null, $keys));
    }

    /** @return array<string, array<string, mixed>> */
    private function sources(): array
    {
        return config('platform-status.sources', []);
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array{status: string, notices: array<int, string>}
     */
    private function stateFrom(array $source, Response $response): array
    {
        if ($source['format'] === 'x') {
            return $this->xState($this->json($response), $source['routes']);
        }

        $status = match ($source['format']) {
            'meta_rss' => $this->metaStatus($response->body()),
            'pinterest' => $this->pinterestStatus($this->json($response), $source['components']),
            'linkedin' => $this->linkedinStatus($this->json($response)),
            default => throw new RuntimeException("Unknown platform status format [{$source['format']}]."),
        };

        return ['status' => $status, 'notices' => []];
    }

    private function metaStatus(string $body): string
    {
        $previousErrorMode = libxml_use_internal_errors(true);

        try {
            $feed = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        if (! $feed instanceof SimpleXMLElement || ! isset($feed->channel)) {
            throw new RuntimeException('Meta returned an invalid status feed.');
        }

        return count($feed->channel->item) > 0 ? 'degraded' : 'operational';
    }

    /** @param array<string, mixed> $payload */
    private function pinterestStatus(array $payload, array $relevantComponents): string
    {
        $foundRelevantComponent = false;

        foreach ($payload['components'] ?? [] as $component) {
            if (! is_array($component) || ! in_array($component['name'] ?? null, $relevantComponents, true)) {
                continue;
            }

            $foundRelevantComponent = true;

            if (($component['status'] ?? null) !== 'operational') {
                return 'degraded';
            }
        }

        if (! $foundRelevantComponent) {
            throw new RuntimeException('Pinterest returned no relevant status components.');
        }

        return 'operational';
    }

    /** @param array<string, mixed> $payload */
    private function linkedinStatus(array $payload): string
    {
        $indicator = $payload['status']['indicator'] ?? null;
        $incidents = $payload['incidents'] ?? [];

        if (! is_string($indicator) || ! is_array($incidents)) {
            throw new RuntimeException('LinkedIn returned an invalid status summary.');
        }

        return $indicator !== 'none' || $incidents !== []
            ? 'degraded'
            : 'operational';
    }

    /**
     * X's declared overall state controls customer alerts. Its finer-grained
     * endpoint telemetry can fluctuate below the threshold X considers an
     * incident, so retain that only as diagnostic context on /status.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $relevantRoutes
     * @return array{status: string, notices: array<int, string>}
     */
    private function xState(array $payload, array $relevantRoutes): array
    {
        $overall = $payload['overall'] ?? null;

        if (! is_string($overall)) {
            throw new RuntimeException('X returned an invalid status summary.');
        }

        return [
            'status' => $overall === 'operational' ? 'operational' : 'degraded',
            'notices' => array_values($this->xRouteNotices($payload, $relevantRoutes)),
        ];
    }

    /**
     * X repeats endpoint health beneath each datacenter and may add more
     * nesting, so walk the response by shape instead of binding to one region.
     *
     * @param  array<string|int, mixed>  $node
     * @param  array<string, string>  $relevantRoutes
     * @return array<string, string>
     */
    private function xRouteNotices(array $node, array $relevantRoutes): array
    {
        $notices = [];

        if (isset($node['route'], $node['status'])
            && is_string($node['route'])
            && is_string($node['status'])
            && array_key_exists($node['route'], $relevantRoutes)
            && ! in_array($node['status'], ['operational', 'no_data'], true)) {
            $status = str_replace('_', ' ', $node['status']);
            $label = $relevantRoutes[$node['route']];
            $notices[$node['route']] = "{$label} telemetry is {$status}.";
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                $notices = [...$notices, ...$this->xRouteNotices($value, $relevantRoutes)];
            }
        }

        return $notices;
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException('Status page returned invalid JSON.');
        }

        return $payload;
    }
}
