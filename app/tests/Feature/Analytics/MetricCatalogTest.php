<?php

use App\Enums\Analytics\MetricAccumulation;
use App\Enums\Analytics\MetricRole;
use App\Enums\Analytics\MetricScope;
use App\Enums\Analytics\MetricUnit;
use App\Models\Account;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Metrics\MetricDefinition;
use App\Services\Analytics\Metrics\MetricSet;

/**
 * The metric catalogue is the single declaration the whole analytics stack
 * reads from, so these are the invariants that used to be spread across a PHP
 * concept map, two maps in metrics.ts and a set of hardcoded KPI hints —
 * pinned by a regex over a TypeScript file that any reformat would have broken.
 *
 * The drift guard here runs in the other direction: a driver's own metric
 * constants are read by reflection and every key they yield must be declared.
 * Adding a fetched metric without describing it therefore fails immediately,
 * in the same class and the same pull request.
 */

/**
 * Every social with a driver, against the account factory states that exercise
 * it — LinkedIn needs both because organizations and member profiles report
 * genuinely different metrics.
 *
 * Shaped as `name => [social, states]` so Pest spreads two arguments.
 */
function catalogAccountStates(): array
{
    return [
        'instagram' => ['instagram', ['instagram']],
        'threads' => ['threads', ['threads']],
        'tiktok' => ['tiktok', ['tiktok']],
        'facebook' => ['facebook', ['facebook']],
        'pinterest' => ['pinterest', ['pinterest']],
        'x' => ['x', ['x']],
        'linkedin' => ['linkedin', ['linkedin', 'linkedinOrganization']],
        'youtube' => ['youtube', ['youtube']],
    ];
}

function catalogSetFor(string $state): MetricSet
{
    $account = Account::factory()->{$state}()->make();

    $set = app(AnalyticsManager::class)->metricSet($account);

    expect($set)->toBeInstanceOf(MetricSet::class);

    return $set;
}

/**
 * The naming convention every driver constant that holds metric keys follows —
 * a list (`POST_METRICS`, `MEMBER_METRICS`) or a rename map (`METRIC_MAP`,
 * `ACCOUNT_METRIC_MAP`, `ORG_METRIC_MAP`).
 *
 * The drift guard below reads only these, because a driver's other array
 * constants hold platform error codes rather than metric keys and scanning them
 * demanded the catalogue describe `rate_limit_exceeded`. The convention is
 * itself asserted, so a new metric constant cannot slip past the guard by
 * being named something else.
 */
const CATALOG_METRIC_CONSTANT = '/METRIC(S|_MAP)$/';

/**
 * Metric keys a driver names in its own constants. Both list consts
 * (`['views', 'likes']`) and rename maps (`['view_count' => 'views']`) yield
 * their values, which in either shape is the stored key.
 *
 * @return list<string>
 */
function catalogDriverConstantKeys(string $social): array
{
    $keys = [];

    foreach (catalogDriverArrayConstants($social) as $name => $value) {
        if (preg_match(CATALOG_METRIC_CONSTANT, $name) !== 1) {
            continue;
        }

        foreach (array_values($value) as $entry) {
            if (is_string($entry)) {
                $keys[] = $entry;
            }
        }
    }

    return array_values(array_unique($keys));
}

/**
 * Every array constant a driver declares, by name.
 *
 * @return array<string, array<array-key, mixed>>
 */
function catalogDriverArrayConstants(string $social): array
{
    $driver = app(AnalyticsManager::class)->driver($social);

    $constants = [];

    foreach ((new ReflectionClass($driver))->getReflectionConstants() as $constant) {
        $value = $constant->getValue();

        if (is_array($value)) {
            $constants[$constant->getName()] = $value;
        }
    }

    return $constants;
}

it('describes every social that has a driver', function (string $social, array $states) {
    foreach ($states as $state) {
        $set = catalogSetFor($state);

        expect($set->social)->toBe($social)
            ->and($set->metrics)->not->toBeEmpty();
    }
})->with(catalogAccountStates());

it('declares every metric key its driver is able to write', function (string $social, array $states) {
    /**
     * Version-gated metrics are declared only where the configured API
     * version can collect them, so the fullest configuration is used here —
     * the invariant is that the catalogue can describe everything the driver
     * is ever capable of writing, not what one deployment happens to enable.
     */
    config()->set('services.linkedin.api_version', '209912');

    $declared = [];

    foreach ($states as $state) {
        $declared = [...$declared, ...catalogSetFor($state)->keys()];
    }

    $declared = array_unique($declared);

    $undeclared = array_values(array_diff(catalogDriverConstantKeys($social), $declared));

    expect($undeclared)->toBe([], sprintf(
        '%s writes %s but the catalogue does not describe %s.',
        $social,
        implode(', ', $undeclared),
        count($undeclared) === 1 ? 'it' : 'them',
    ));
})->with(catalogAccountStates());

/**
 * The guard above reads a driver's metric keys out of the constants named for
 * them, so it is only as strong as the naming. This is what keeps it strong: a
 * driver may hold metric keys in a `*_METRICS` list or a `*_METRIC_MAP`, and
 * anything else has to say what it is. `_CODES` is the platform's own error
 * taxonomy — TikTok's scope refusals and transient failures — which the
 * catalogue has no business describing, and which is exactly what the guard
 * demanded a declaration for while it scanned every array constant blindly.
 *
 * A new array constant under any other name fails here rather than silently
 * escaping the drift check, which is the failure mode worth protecting: a
 * driver that starts writing a key nothing declares serves it as a measured
 * zero.
 */
it('names every array constant on a driver so the drift guard cannot miss one', function (string $social) {
    foreach (array_keys(catalogDriverArrayConstants($social)) as $name) {
        expect(preg_match(CATALOG_METRIC_CONSTANT, $name) === 1 || str_ends_with($name, '_CODES'))
            ->toBeTrue("{$social}'s {$name} is neither a metric constant the drift guard reads nor a named error taxonomy");
    }
})->with(array_map(fn (array $case): array => [$case[0]], catalogAccountStates()));

it('resolves every interaction component to a declared metric', function (string $social, array $states) {
    foreach ($states as $state) {
        $set = catalogSetFor($state);

        expect($set->interactions->components)->not->toBeEmpty();

        foreach ($set->interactions->components as $key) {
            expect($set->has($key))->toBeTrue("{$social} interactions reference undeclared metric {$key}");
        }
    }
})->with(catalogAccountStates());

it('resolves every rate operand to a declared metric', function (string $social, array $states) {
    foreach ($states as $state) {
        $set = catalogSetFor($state);

        foreach ($set->rates as $rate) {
            expect($rate->numeratorIsInteractions() || $set->has($rate->numeratorKey))
                ->toBeTrue("{$social} rate {$rate->key} divides undeclared metric {$rate->numeratorKey}")
                ->and($set->has($rate->denominatorKey))
                ->toBeTrue("{$social} rate {$rate->key} divides by undeclared metric {$rate->denominatorKey}");
        }
    }
})->with(catalogAccountStates());

it('nominates exactly one headline audience metric per account', function (string $social, array $states) {
    foreach ($states as $state) {
        $set = catalogSetFor($state);

        $audience = array_filter(
            $set->postMetrics(),
            fn (MetricDefinition $metric): bool => $metric->role === MetricRole::Audience && $metric->headline,
        );

        expect($audience)->toHaveCount(1, "{$social} must have exactly one headline audience metric")
            ->and($set->audienceMetric())->not->toBeNull();
    }
})->with(catalogAccountStates());

it('never headlines the interaction total twice', function (string $social, array $states) {
    foreach ($states as $state) {
        $set = catalogSetFor($state);

        if (! $set->interactions->isNative()) {
            continue;
        }

        expect($set->find($set->interactions->nativeKey, MetricScope::Post)->headline)
            ->toBeFalse("{$social} would render Interactions as both a headline metric and the interaction total");
    }
})->with(catalogAccountStates());

it('resolves a rate denominator that is not always the headline audience metric', function () {
    $instagram = catalogSetFor('instagram');
    $rate = $instagram->rates[0];

    expect($instagram->audienceMetric()->key)->toBe('views')
        ->and($instagram->rateDenominator($rate)->key)->toBe('reach')
        ->and($instagram->rateDenominator($rate)->unit)->toBe(MetricUnit::People);

    $organization = catalogSetFor('linkedinOrganization');

    expect($organization->audienceMetric()->key)->toBe('impressions')
        ->and($organization->rateDenominator($organization->rates[0])->key)->toBe('unique_impressions');
});

it('resolves a duplicated key by scope', function () {
    $set = catalogSetFor('facebook');

    expect($set->find('likes', MetricScope::Post)->label)->toBe('Like reactions')
        ->and($set->find('likes', MetricScope::Account)->label)->toBe('Page likes')
        ->and(collect($set->metrics)->where('key', 'likes')->pluck('scope')->all())
        ->toEqualCanonicalizing([MetricScope::Post, MetricScope::Account])
        ->and($set->keys())->toBe(array_values(array_unique($set->keys())));
});

it('omits a metric the configured api version cannot collect', function () {
    config()->set('services.linkedin.api_version', '202602');
    expect(catalogSetFor('linkedin')->has('saves'))->toBeFalse()
        ->and(catalogSetFor('linkedin')->interactions->components)->not->toContain('saves');

    config()->set('services.linkedin.api_version', '202604');
    expect(catalogSetFor('linkedin')->has('saves'))->toBeTrue()
        ->and(catalogSetFor('linkedin')->interactions->components)->toContain('saves');
});

it('gives every metric a label and a plain-english definition', function (string $social, array $states) {
    foreach ($states as $state) {
        foreach (catalogSetFor($state)->metrics as $metric) {
            expect($metric->label)->not->toBeEmpty()
                ->and($metric->definition)->not->toBeEmpty();
        }
    }
})->with(catalogAccountStates());

it('keeps a catalogue for a social whose collection is switched off', function () {
    config()->set('analytics.disabled_socials', ['x']);

    expect(app(AnalyticsManager::class)->supported())->not->toContain('x')
        ->and(app(AnalyticsManager::class)->hasDriver('x'))->toBeTrue();

    $set = catalogSetFor('x');

    expect($set->metrics)->not->toBeEmpty()
        ->and($set->has('impressions'))->toBeTrue();
});

it('has no catalogue for a social with no driver', function () {
    $account = Account::factory()->make(['social' => 'myspace']);

    expect(app(AnalyticsManager::class)->metricSet($account))->toBeNull()
        ->and(app(AnalyticsManager::class)->hasDriver('myspace'))->toBeFalse();
});

it('counts both Facebook reaction totals as interactions', function () {
    $set = catalogSetFor('facebook');

    expect($set->interactions->components)->toContain('likes')
        ->and($set->interactions->components)->toContain('loves')
        ->and($set->find('likes')->label)->not->toBe($set->find('loves')->label);
});

/**
 * Ported from the retired unified-metrics parity test: Meta counts each reaction
 * type in its own disjoint total, so a post's Loves are real interactions that
 * the old single-key mapping threw away.
 */
it('sums every reaction total Facebook counts separately', function () {
    $set = catalogSetFor('facebook');

    expect($set->interactionsFor(['likes' => 100, 'loves' => 10]))->toBe(110)
        ->and($set->interactionsFor(['likes' => 100]))->toBe(100)
        ->and($set->interactionsFor(['likes' => 100, 'loves' => 10, 'comments' => 5, 'shares' => 2]))->toBe(117);
});

/**
 * Ported from the retired unified-metrics parity test. A metric the platform does
 * not measure reads as nothing, and so does an uncollected post — the catalogue
 * answers rather than throwing on a key it has never heard of.
 */
it('reads nothing for a metric the platform does not measure', function () {
    $pinterest = catalogSetFor('pinterest');

    expect($pinterest->value('likes', ['saves' => 7]))->toBe(0)
        ->and($pinterest->has('likes'))->toBeFalse()
        ->and($pinterest->has('comments'))->toBeFalse()
        ->and($pinterest->has('saves'))->toBeTrue()
        ->and($pinterest->find('comments'))->toBeNull();

    $threads = catalogSetFor('threads');

    expect($threads->value('views', null))->toBe(0)
        ->and($threads->interactionsFor(null))->toBe(0)
        ->and($threads->interactionComponents(null))->toBe(array_fill_keys($threads->interactions->components, 0));
});

it('marks Pinterest metrics as a rolling window rather than a lifetime total', function () {
    foreach (catalogSetFor('pinterest')->postMetrics() as $metric) {
        expect($metric->accumulation)->toBe(MetricAccumulation::Windowed)
            ->and($metric->windowDays)->toBe(90);
    }
});

it('reports no audience history where the platform exposes none', function () {
    expect(catalogSetFor('tiktok')->supportsAudienceHistory())->toBeFalse()
        ->and(catalogSetFor('linkedin')->supportsAudienceHistory())->toBeFalse()
        ->and(catalogSetFor('linkedinOrganization')->supportsAudienceHistory())->toBeTrue()
        ->and(catalogSetFor('instagram')->supportsAudienceHistory())->toBeTrue();
});

it('keeps each platform own vocabulary rather than a shared one', function () {
    expect(catalogSetFor('threads')->has('replies'))->toBeTrue()
        ->and(catalogSetFor('threads')->has('comments'))->toBeFalse()
        ->and(catalogSetFor('x')->has('replies'))->toBeTrue()
        ->and(catalogSetFor('instagram')->has('comments'))->toBeTrue();
});

/**
 * Instagram's insights response omits total_interactions for some media types
 * while still returning likes, comments, saves and shares. The native total is
 * still the authoritative figure wherever it exists — it is only its absence,
 * which is not evidence of zero engagement, that the parts stand in for.
 */
it('prefers a native interaction total over the parts that make it up', function () {
    $set = catalogSetFor('instagram');

    $blob = ['total_interactions' => 90, 'likes' => 100, 'comments' => 5, 'saved' => 3, 'shares' => 2];

    expect($set->interactionsFor($blob))->toBe(90)
        ->and($set->interactionComponents($blob))->toBe(['total_interactions' => 90]);
});

it('scores a post from the parts when the native interaction total is missing', function () {
    $set = catalogSetFor('instagram');

    $blob = ['views' => 400, 'reach' => 300, 'likes' => 100, 'comments' => 5, 'saved' => 3, 'shares' => 2];

    expect($set->interactionsFor($blob))->toBe(110)
        ->and($set->interactionComponents($blob))
        ->toBe(['likes' => 100, 'comments' => 5, 'saved' => 3, 'shares' => 2]);
});

/**
 * Presence, not truthiness, decides which side of the fallback a blob lands on:
 * a platform that reported a total of nothing has been believed, not patched.
 */
it('believes a native interaction total of zero', function () {
    $set = catalogSetFor('instagram');

    expect($set->interactionsFor(['total_interactions' => 0, 'likes' => 7]))->toBe(0)
        ->and($set->interactionComponents(['total_interactions' => 0, 'likes' => 7]))
        ->toBe(['total_interactions' => 0]);
});

it('scores nothing for a blob carrying neither the native total nor the parts', function () {
    $set = catalogSetFor('instagram');

    expect($set->interactionsFor(['views' => 400, 'reach' => 300]))->toBe(0)
        ->and($set->interactionsFor([]))->toBe(0)
        ->and($set->interactionsFor(null))->toBe(0)
        ->and($set->interactionComponents(null))->toBe(['total_interactions' => 0]);
});

it('leaves a platform with no native total summing its declared components', function () {
    $set = catalogSetFor('threads');

    expect($set->interactions->fallbackKeys)->toBe([])
        ->and($set->interactionsFor(['likes' => 100, 'replies' => 5]))->toBe(105)
        ->and($set->interactionComponents(['likes' => 100, 'replies' => 5]))
        ->toBe(['likes' => 100, 'replies' => 5, 'reposts' => 0, 'quotes' => 0, 'shares' => 0]);
});

/**
 * The per-blob source and the per-blob components are two views of one decision,
 * so both are read off the same private answer. A post row saying `native` beside
 * a components map naming likes and comments — the declaration standing in for
 * what actually happened — is what this pins shut, and it is the same helper the
 * range-wide KPI source is folded up from.
 */
it('says which side of the fallback each blob landed on', function () {
    $instagram = catalogSetFor('instagram');

    expect($instagram->scoredSource(['total_interactions' => 90, 'likes' => 100]))->toBe('native')
        ->and($instagram->scoredSource(['total_interactions' => 0, 'likes' => 7]))->toBe('native')
        ->and($instagram->scoredSource(['likes' => 100, 'comments' => 5, 'saved' => 3, 'shares' => 2]))->toBe('summed')
        ->and($instagram->scoredSource(['views' => 400]))->toBe('summed')
        ->and(catalogSetFor('threads')->scoredSource(['likes' => 100, 'replies' => 5]))->toBe('summed');
});

it('never disagrees with the components it scored a blob from', function (string $social, array $states) {
    foreach ($states as $state) {
        $set = catalogSetFor($state);

        $blobs = [
            array_fill_keys($set->interactionsHealthKeys(), 1),
            array_fill_keys($set->interactions->fallbackKeys, 1),
        ];

        foreach ($blobs as $blob) {
            $expected = array_keys($set->interactionComponents($blob)) === [$set->interactions->nativeKey]
                ? 'native'
                : 'summed';

            expect($set->scoredSource($blob))->toBe($expected, "{$social} names a source its components contradict");
        }
    }
})->with(catalogAccountStates());

it('resolves every interaction fallback key to a declared post metric', function (string $social, array $states) {
    foreach ($states as $state) {
        $set = catalogSetFor($state);

        foreach ($set->interactions->fallbackKeys as $key) {
            expect($set->has($key, MetricScope::Post))
                ->toBeTrue("{$social} interaction fallback references undeclared post metric {$key}");
        }
    }
})->with(catalogAccountStates());

/**
 * The gate and the arithmetic have to ask about the same keys. A native
 * platform declares one component — its own total — but scores a blob without
 * that total from the fallback parts, so gating on the components alone lets a
 * refused metric be summed in as a zero and served as measured.
 */
it('gates the interaction score on every key it can be built from', function () {
    $instagram = catalogSetFor('instagram');

    expect($instagram->interactionsHealthKeys())
        ->toBe(['total_interactions', 'likes', 'comments', 'saved', 'shares']);

    $threads = catalogSetFor('threads');

    expect($threads->interactionsHealthKeys())->toBe($threads->interactions->components);
});

it('never asks about the same key twice at the interaction gate', function (string $social, array $states) {
    foreach ($states as $state) {
        $set = catalogSetFor($state);

        $keys = $set->interactionsHealthKeys();

        expect($keys)->toBe(array_values(array_unique($keys)), "{$social} gates one key twice");

        foreach ($keys as $key) {
            expect($set->has($key, MetricScope::Post))
                ->toBeTrue("{$social} gates the interaction score on undeclared post metric {$key}");
        }
    }
})->with(catalogAccountStates());

it('never counts a de-duplicated metric as a delivery count', function (string $social, array $states) {
    foreach ($states as $state) {
        foreach (catalogSetFor($state)->postMetrics() as $metric) {
            if (in_array($metric->key, ['reach', 'unique_impressions'], true)) {
                expect($metric->unit)->toBe(MetricUnit::People, "{$social}.{$metric->key} counts people");
            }

            if (in_array($metric->key, ['views', 'impressions'], true)) {
                expect($metric->unit)->toBe(MetricUnit::Events, "{$social}.{$metric->key} counts deliveries");
            }
        }
    }
})->with(catalogAccountStates());
