<?php

use App\Enums\Analytics\MetricStatus;
use App\Enums\Analytics\MetricUnavailableReason;
use App\Models\Account;
use App\Models\Media;
use App\Models\MetricSnapshot;
use App\Models\Post;
use App\Models\Space;
use App\Services\Analytics\Metrics\MetricHealthRecorder;
use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;

/**
 * Check the schema the SDK actually consumes against live healthy, degraded and
 * unsupported responses. Source regexes cannot verify nesting or nullability.
 */
beforeEach(function () {
    $this->space = Space::factory()->for(\App\Models\Organization::factory()->state(['timezone' => 'Europe/Rome']))->create();
    $this->account = Account::factory()->threads()->for($this->space)->create([
        'analytics_fetched_at' => now(),
    ]);
});

/**
 * A post rich enough to exercise every declared key: content for the excerpt,
 * media for the thumbnail and a permalink, none of which are guaranteed by the
 * factory alone.
 */
function reportedPost(Account $account, array $analytics): Post
{
    $post = Post::factory()
        ->for($account->space->user)
        ->for($account)
        ->published()
        ->create([
            'content' => 'A post long enough to be worth excerpting.',
            'published_at' => now()->subDay(),
            'analytics' => $analytics,
            'metadata' => ['permalink' => 'https://www.threads.net/@zilfu/post/abc'],
        ]);

    Media::factory()->create(['post_id' => $post->id, 'user_id' => $account->space->user_id]);

    return $post;
}

function fullReport(Space $space, Account $account): array
{
    return test()->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/accounts/{$account->id}/analytics")
        ->assertOk()
        ->json('data');
}

/**
 * The post list is served unwrapped: the resource array already has a `data`
 * key, so Laravel skips the envelope and Scramble's schema builder makes the
 * same check — asserting at the root is asserting what the SDK will see.
 */
function fullPosts(Space $space, Account $account, string $query = ''): array
{
    return test()->actingAs($space->user)
        ->getJson("/api/spaces/{$space->id}/accounts/{$account->id}/analytics/posts{$query}")
        ->assertOk()
        ->json();
}

/** Assert the keys, required fields and types emitted by Scramble for these resources. */
function assertAnalyticsShape(mixed $value, array $schema, string $path = 'data'): void
{
    $types = (array) $schema['type'];
    $actual = match (true) {
        $value === null => 'null',
        is_bool($value) => 'boolean',
        is_int($value) => in_array('number', $types, true) ? 'number' : 'integer',
        is_float($value) => 'number',
        is_string($value) => 'string',
        is_array($value) => in_array('object', $types, true) ? 'object' : 'array',
    };
    test()->assertContains($actual, $types, "{$path} has an undocumented type");

    if (! is_array($value)) {
        return;
    }

    if ($actual === 'array') {
        foreach ($value as $index => $item) {
            assertAnalyticsShape($item, $schema['items'], "{$path}.{$index}");
        }

        return;
    }

    foreach ($schema['required'] ?? [] as $key) {
        test()->assertArrayHasKey($key, $value, "{$path} is missing a required field");
    }

    foreach ($value as $key => $item) {
        $child = $schema['properties'][$key] ?? $schema['additionalProperties'] ?? null;
        test()->assertIsArray($child, "{$path}.{$key} is undocumented");
        assertAnalyticsShape($item, $child, "{$path}.{$key}");
    }
}

it('documents the keys and nullable types actually returned by analytics', function (string $resource, bool $posts) {
    $spec = app(Generator::class)(Scramble::getGeneratorConfig('default'));
    $schema = $spec['components']['schemas'][$resource];
    $payload = fn (Account $account): array => $posts
        ? fullPosts($this->space, $account)
        : fullReport($this->space, $account);

    reportedPost($this->account, ['views' => 100, 'likes' => 10, 'replies' => 2]);
    MetricSnapshot::factory()->create([
        'subject_type' => (new Account)->getMorphClass(),
        'subject_id' => $this->account->id,
        'date' => now()->subDay()->toDateString(),
        'metrics' => ['followers' => 500],
    ]);
    assertAnalyticsShape($payload($this->account), $schema);

    app(MetricHealthRecorder::class)->unavailable(
        $this->account,
        ['likes'],
        MetricUnavailableReason::PermissionMissing,
    );
    assertAnalyticsShape($payload($this->account), $schema);

    $unsupported = Account::factory()->for($this->space)->create(['social' => 'myspace']);
    assertAnalyticsShape($payload($unsupported), $schema);
})->with([
    'account report' => ['AccountReportResource', false],
    'post list' => ['AccountPostsResource', true],
]);

it('returns exactly the top-level keys the resource declares', function () {
    reportedPost($this->account, ['views' => 100, 'likes' => 10, 'replies' => 2]);

    expect(array_keys(fullReport($this->space, $this->account)))->toBe([
        'contract', 'account', 'range', 'basis', 'collection', 'coverage', 'metrics',
        'headline_metric', 'totals', 'interactions', 'rates', 'series', 'audience',
    ]);
});

it('returns exactly the top-level keys the posts resource declares', function () {
    reportedPost($this->account, ['views' => 100, 'likes' => 10, 'replies' => 2]);

    expect(array_keys(fullPosts($this->space, $this->account)))->toBe([
        'contract', 'account', 'range', 'collection', 'sort', 'columns', 'data', 'meta',
    ]);
});

it('returns every declared key on a healthy account', function () {
    reportedPost($this->account, ['views' => 100, 'likes' => 10, 'replies' => 2]);

    MetricSnapshot::factory()->create([
        'subject_type' => (new Account)->getMorphClass(),
        'subject_id' => $this->account->id,
        'date' => now()->subDay()->toDateString(),
        'metrics' => ['followers' => 500],
    ]);

    $report = fullReport($this->space, $this->account);

    expect(array_keys($report['account']))
        ->toBe(['id', 'social', 'display_name', 'handler', 'avatar', 'disconnected_at'])
        ->and(array_keys($report['range']))
        ->toBe(['from', 'to', 'timezone', 'days', 'previous_from', 'previous_to'])
        ->and(array_keys($report['basis']))
        ->toBe(['series', 'values', 'note', 'comparison_immature'])
        ->and(array_keys($report['collection']))
        ->toBe(['state', 'reason', 'remedy', 'last_collected_at', 'cadence_hours', 'polling_window_days'])
        ->and(array_keys($report['coverage']))
        ->toBe(['posts_in_range', 'posts_imported', 'days_in_range', 'days_with_posts'])
        ->and(array_keys($report['metrics'][0]))
        ->toBe(['key', 'label', 'definition', 'unit', 'accumulation', 'scope', 'role', 'window_days', 'headline', 'chartable', 'status', 'reason', 'remedy'])
        ->and(array_keys($report['totals'][0]))
        ->toBe(['key', 'label', 'unit', 'value', 'previous', 'change_pct', 'change_unit', 'status', 'reason', 'remedy'])
        ->and(array_keys($report['interactions']))
        ->toBe(['key', 'label', 'definition', 'native', 'source', 'components', 'value', 'previous', 'change_pct', 'change_unit', 'status', 'reason', 'remedy'])
        ->and(array_keys($report['rates'][0]))
        ->toBe(['key', 'label', 'definition', 'numerator_key', 'denominator_key', 'denominator_label', 'denominator_unit', 'basis', 'value', 'per_post_mean', 'previous', 'change_pp', 'change_unit', 'status', 'reason', 'remedy'])
        ->and(array_keys($report['series']))
        ->toBe(['basis', 'values', 'note', 'interval', 'timezone', 'metrics', 'points'])
        ->and(array_keys($report['series']['points'][0]))
        ->toBe(['date', 'posts', 'values'])
        ->and(array_keys($report['audience']))
        ->toBe(['supported', 'metrics', 'points', 'labels', 'latest', 'change'])
        ->and(array_keys($report['audience']['points'][0]))
        ->toBe(['date', 'values'])
        ->and(array_keys($report['audience']['latest']))
        ->toBe(['date', 'values'])
        ->and($report['audience']['change'])->toBe(['followers' => 0]);
});

it('returns every declared key on a post row, including the ones the spec omitted', function () {
    reportedPost($this->account, ['views' => 100, 'likes' => 10, 'replies' => 2]);

    $payload = fullPosts($this->space, $this->account);
    $row = $payload['data'][0];

    expect(array_keys($row))
        ->toBe(['post_id', 'published_at', 'permalink', 'imported', 'excerpt', 'thumbnail', 'metrics', 'interactions'])
        ->and($row['excerpt'])->toBeString()->toContain('worth excerpting')
        ->and($row['thumbnail'])->toBeString()
        ->and(array_keys($row['interactions']))
        ->toBe(['total', 'source', 'components', 'status', 'reason'])
        ->and($row['interactions']['total'])->toBe(12)
        ->and($row['interactions']['components'])->toBeArray()
        ->and($row['interactions']['status'])->toBe(MetricStatus::Ok->value)
        ->and($row['interactions']['reason'])->toBeNull()
        ->and(array_keys($row['metrics']))
        ->toBe(array_column($payload['columns'], 'key'))
        ->and(array_keys($row['metrics']['views']))
        ->toBe(['value', 'status', 'reason'])
        ->and($row['metrics']['views']['value'])->toBe(100)
        ->and(array_keys($payload['columns'][0]))
        ->toBe(['key', 'label', 'definition', 'unit', 'headline', 'status', 'reason'])
        ->and(array_keys($payload['sort']))
        ->toBe(['key', 'direction', 'options'])
        ->and(array_keys($payload['sort']['options'][0]))
        ->toBe(['key', 'label', 'sortable', 'reason'])
        ->and(array_keys($payload['meta']))
        ->toBe(['current_page', 'last_page', 'per_page', 'total']);
});

it('nulls the post-row total when the interaction score cannot be trusted', function () {
    reportedPost($this->account, ['views' => 100, 'likes' => 10, 'replies' => 2]);

    app(MetricHealthRecorder::class)->unavailable(
        $this->account,
        ['likes'],
        MetricUnavailableReason::PermissionMissing,
    );

    $row = fullPosts($this->space, $this->account)['data'][0];

    expect(array_keys($row))
        ->toBe(['post_id', 'published_at', 'permalink', 'imported', 'excerpt', 'thumbnail', 'metrics', 'interactions'])
        ->and($row['interactions']['total'])->toBeNull()
        ->and($row['interactions']['components'])->toBeNull()
        ->and($row['interactions']['status'])->toBe(MetricStatus::Unavailable->value)
        ->and($row['interactions']['reason'])->toBe(MetricUnavailableReason::PermissionMissing->value)
        ->and($row['metrics']['likes']['value'])->toBeNull();
});

it('omits the optional keys the resource marks optional when the platform has no driver', function () {
    $account = Account::factory()->for($this->space)->create(['social' => 'myspace']);

    $report = fullReport($this->space, $account);

    expect($report['basis'])->toBeNull()
        ->and($report['coverage'])->toBeNull()
        ->and($report['series'])->toBeNull()
        ->and($report['interactions'])->toBeNull()
        ->and(array_keys($report['audience']))->toBe(['supported', 'metrics', 'points']);
});
