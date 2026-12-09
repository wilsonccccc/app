<?php

namespace App\Services\Analytics\Reporting;

use App\Enums\Analytics\CollectionState;
use App\Enums\Analytics\MetricScope;
use App\Enums\Analytics\MetricStatus;
use App\Models\Account;
use App\Models\Post;
use App\Services\Analytics\AnalyticsManager;
use App\Services\Analytics\Metrics\MetricDefinition;
use App\Services\Analytics\Metrics\MetricSet;
use App\Services\Analytics\ReportCache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Every post an account published in a range, one row each, sorted by whichever
 * metric the reader cares about.
 *
 * This replaced a five-row "top posts" table sitting above a grid of the same
 * posts in a different order: the table answered one question — which posts win
 * on interactions — and the grid answered none. A reader whose platform reports
 * views, saves or shares had no way to reach their own best post by that
 * measure, and the fifth-best post simply did not exist on the page.
 *
 * Like AccountReport it is per-account and reads the account's own catalogue, so
 * the page, REST and MCP sort by the same keys and cannot disagree about a row.
 *
 * Publish order — the order the list opens in — is ordered and paged in SQL, so
 * it costs a COUNT and a LIMIT regardless of how long the range is. The metric
 * and interaction orderings cannot be expressed in SQL at all (the score picks
 * native-or-fallback keys per stored blob, and a metric lives inside a JSON
 * column neither SQLite nor PostgreSQL gives a portable numeric ordering for),
 * so they are derived in PHP and the result is cached.
 *
 * That reverses an earlier decision not to cache anything here, which argued the
 * key space would multiply by every header the reader clicks. It does not: the
 * key space is the account's sortable keys times two directions, page number and
 * page size stay out of it because the whole ordering is cached once and sliced
 * per request, and what is cached is the ordered id list — a few hundred
 * integers, not the rows. Without it, a year-long range rescanned every eligible
 * post WITH its JSON blob and re-sorted all of it in PHP on every header click
 * and every page click. The key carries the same ReportCache generation token as
 * every cached report, so one sync invalidates these orderings alongside the
 * reports they sit beside — which matters because metric health feeds the
 * ordering (a metric that serves no value sorts as null on every row) and a
 * health change busts that same token.
 */
class PostList
{
    /** The derived interaction score, sortable like any declared metric. */
    public const SORT_INTERACTIONS = 'interactions';

    /** Publish time, the one sort key every account has regardless of catalogue. */
    public const SORT_PUBLISHED_AT = 'published_at';

    /**
     * The list opens in publish order, newest first.
     *
     * Ranking by the interaction score would be this table picking the reader's
     * question for them, which is the habit it was built to end: the old fixed
     * "top posts" block chose one metric and left "which post got the most
     * saves" unanswerable. Publish order is the one ordering that asserts
     * nothing about performance, is meaningful on every account including one
     * whose metrics have not been collected, and is what a reader already knows
     * their feed by. Every metric is one header click away.
     */
    public const DEFAULT_SORT = self::SORT_PUBLISHED_AT;

    public const DEFAULT_PER_PAGE = 20;

    public const MIN_PER_PAGE = 10;

    public const MAX_PER_PAGE = 100;

    /** Enough of the post to recognise it in a list where every row shares an account. */
    private const EXCERPT_CHARS = 140;

    public function __construct(
        private readonly AnalyticsManager $manager,
        private readonly CollectionStatus $collection,
        private readonly AccountReport $report,
    ) {}

    /**
     * The sort keys this account accepts, for a caller that wants to validate
     * before calling — the MCP tool, which has to answer with a message rather
     * than a 422.
     *
     * @return list<string>
     */
    public function sortableKeys(Account $account): array
    {
        return $this->keys($this->manager->metricSet($account));
    }

    /**
     * @return array<string, mixed>
     */
    public function for(
        Account $account,
        Carbon $from,
        Carbon $to,
        string $timezone,
        string $sort = self::DEFAULT_SORT,
        string $direction = 'desc',
        int $perPage = self::DEFAULT_PER_PAGE,
        int $page = 1,
    ): array {
        $from = $from->copy();
        $to = $to->copy();

        $set = $this->manager->metricSet($account);
        $status = $this->collection->for($account, $set);
        $state = $status['state'];

        $sort = $this->sortKey($sort, $set);
        $direction = $direction === 'asc' ? 'asc' : 'desc';
        $perPage = max(self::MIN_PER_PAGE, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);

        $health = $this->health($account, $set, $state);
        $interactions = $this->interactionsHealth($account, $set, $state, $status['reason']);
        $columns = $this->columns($set, $health);

        [
            'ids' => $ids,
            'total' => $total,
        ] = $this->page($account, $set, $from, $to, $timezone, $sort, $direction, $perPage, $page, $health, $interactions);

        return [
            'contract' => AccountReport::CONTRACT,
            'account' => $this->report->account($account),
            'range' => $this->report->range($from, $to, $timezone),
            'collection' => [...$status, 'state' => $state->value],
            'sort' => [
                'key' => $sort,
                'direction' => $direction,
                'options' => $this->sortOptions($set, $health, $interactions),
            ],
            'columns' => $columns,
            'data' => $this->rows($ids, $set, $columns, $health, $interactions),
            'meta' => [
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    /**
     * A caller who guesses `sort=engagement` is told what this account actually
     * offers. Quietly falling back to the default would hand back a correct
     * payload sorted by something the caller never asked for, which reads as
     * data rather than as a mistake.
     */
    private function sortKey(string $sort, ?MetricSet $set): string
    {
        $keys = $this->keys($set);

        if (! in_array($sort, $keys, true)) {
            throw ValidationException::withMessages([
                'sort' => sprintf('The sort parameter must be one of: %s.', implode(', ', $keys)),
            ]);
        }

        return $sort;
    }

    /**
     * A declared metric stays sortable even when its health says it serves no
     * value: the column exists, the header is clickable in principle, and the
     * answer — every row null, ordered by publish time — is honest. Rejecting
     * it would make a header 422 depending on a token's scopes.
     *
     * @return list<string>
     */
    private function keys(?MetricSet $set): array
    {
        return array_values(array_unique([
            self::SORT_PUBLISHED_AT,
            self::SORT_INTERACTIONS,
            ...($set?->postKeys() ?? []),
        ]));
    }

    /**
     * Each declared post metric's own health, resolved once for the whole page
     * rather than per row.
     *
     * @return array<string, array{status: MetricStatus, reason: string|null, remedy: string|null}>
     */
    private function health(Account $account, ?MetricSet $set, CollectionState $state): array
    {
        $health = [];

        foreach ($set?->postMetrics() ?? [] as $metric) {
            $health[$metric->key] = $this->collection->forMetric($account, $metric->key, $state, MetricScope::Post);
        }

        return $health;
    }

    /**
     * The interaction score is only as trustworthy as its least trustworthy
     * component, which is the same gate the Interactions KPI passes through — a
     * Facebook Page missing pages_read_user_content must not read "—" on the
     * card and then quote a confident total on every row below it.
     *
     * Literally the same gate: `interactionsHealthKeys()`, not the declared
     * components. The two differ on the one platform that publishes its own
     * total, and asking the narrower question is how this table came to print a
     * score part-built from a metric Meta had refused, under a KPI card that
     * had already blanked itself over that same metric.
     *
     * @return array{status: MetricStatus, reason: string|null, remedy: string|null}
     */
    private function interactionsHealth(Account $account, ?MetricSet $set, CollectionState $state, ?string $reason): array
    {
        if ($set === null) {
            return ['status' => MetricStatus::Unavailable, 'reason' => $reason, 'remedy' => null];
        }

        return $this->report->worstHealth($account, $set->interactionsHealthKeys(), $state);
    }

    /**
     * The account's declared post metrics in catalogue order, each carrying its
     * own health so a column can be headed and greyed without a second lookup.
     *
     * @param  array<string, array{status: MetricStatus, reason: string|null, remedy: string|null}>  $health
     * @return list<array{key: string, label: string, definition: string, unit: string, headline: bool, status: string, reason: string|null}>
     */
    private function columns(?MetricSet $set, array $health): array
    {
        return array_map(fn (MetricDefinition $metric): array => [
            'key' => $metric->key,
            'label' => $metric->label,
            'definition' => $metric->definition,
            'unit' => $metric->unit->value,
            'headline' => $metric->headline,
            'status' => $health[$metric->key]['status']->value,
            'reason' => $health[$metric->key]['reason'],
        ], $set?->postMetrics() ?? []);
    }

    /**
     * @param  array<string, array{status: MetricStatus, reason: string|null, remedy: string|null}>  $health
     * @param  array{status: MetricStatus, reason: string|null, remedy: string|null}  $interactions
     * @return list<array{key: string, label: string, sortable: bool, reason: string|null}>
     */
    private function sortOptions(?MetricSet $set, array $health, array $interactions): array
    {
        $options = [
            [
                'key' => self::SORT_PUBLISHED_AT,
                'label' => 'Published',
                'sortable' => true,
                'reason' => null,
            ],
            [
                'key' => self::SORT_INTERACTIONS,
                'label' => $set?->interactions->label ?? 'Interactions',
                'sortable' => $interactions['status']->servesValue(),
                'reason' => $interactions['reason'],
            ],
        ];

        foreach ($set?->postMetrics() ?? [] as $metric) {
            $options[] = [
                'key' => $metric->key,
                'label' => $metric->label,
                'sortable' => $health[$metric->key]['status']->servesValue(),
                'reason' => $health[$metric->key]['reason'],
            ];
        }

        return $options;
    }

    /**
     * The ids on the requested page, and how many eligible posts the range holds.
     *
     * Two paths, because the sort keys are not the same kind of thing. Publish
     * order is a column, so SQL orders it and returns only the page — a COUNT
     * plus a LIMIT, a cost that does not grow with the length of the range. Every
     * other key is derived per stored blob and has to be ordered in PHP, so that
     * ordering is cached rather than repeated on every click.
     *
     * @param  array<string, array{status: MetricStatus, reason: string|null, remedy: string|null}>  $health
     * @param  array{status: MetricStatus, reason: string|null, remedy: string|null}  $interactions
     * @return array{ids: list<int>, total: int}
     */
    private function page(
        Account $account,
        ?MetricSet $set,
        Carbon $from,
        Carbon $to,
        string $timezone,
        string $sort,
        string $direction,
        int $perPage,
        int $page,
        array $health,
        array $interactions,
    ): array {
        if ($set === null) {
            return ['ids' => [], 'total' => 0];
        }

        if ($sort === self::SORT_PUBLISHED_AT) {
            return $this->pagedInSql($account, $from, $to, $direction, $perPage, $page);
        }

        $ordered = $this->listable(
            $account,
            $from,
            $to,
            $this->cachedOrdering($account, $set, $from, $to, $timezone, $sort, $direction, $health, $interactions),
        );

        return [
            'ids' => array_values(array_slice($ordered, ($page - 1) * $perPage, $perPage)),
            'total' => count($ordered),
        ];
    }

    /**
     * A cached ordering narrowed to the posts that are still listable.
     *
     * Deleting a post busts nothing — only the fetch job and a health write
     * rotate the generation this key is built on — so a cached ordering can name
     * a row that no longer exists. Slicing it blind returned a short page with a
     * visible gap under a footer that still counted the deleted post, and the
     * publish-order view of the same data disagreed in the same breath because
     * pagedInSql() re-queries every time. Both numbers now come from the same
     * live id set.
     *
     * The intersection is what makes the cache affordable rather than what
     * undoes it: the expensive half was loading every blob in the range and
     * sorting it in PHP, and that is still cached. This is one indexed
     * id-only query.
     *
     * @param  list<int>  $ordered
     * @return list<int>
     */
    private function listable(Account $account, Carbon $from, Carbon $to, array $ordered): array
    {
        if ($ordered === []) {
            return [];
        }

        $live = array_flip($this->candidates($account, $from, $to)->pluck('id')->all());

        return array_values(array_filter(
            $ordered,
            fn (int $id): bool => isset($live[$id]),
        ));
    }

    /**
     * Publish order, ordered and paged by the database.
     *
     * `ORDER BY published_at <dir>, id DESC` is the exact SQL equivalent of the
     * PHP path for this key: sortValue() returns the timestamp itself, so two
     * rows tie only when their publish times are equal, at which point
     * tiebreak()'s newest-first comparison is also zero and the descending id
     * decides. The tiebreak guarantee therefore survives the move — equal
     * publish times still order identically on every request, so paging cannot
     * show or skip a post — and it is the reason the id is in the ORDER BY at
     * all rather than left to whatever order the rows come back in.
     *
     * The equivalence rests on stored publish times having no fractional
     * seconds, which is what Eloquent's `Y-m-d H:i:s` date format guarantees;
     * getTimestamp() truncates them and SQL would not.
     *
     * @return array{ids: list<int>, total: int}
     */
    private function pagedInSql(Account $account, Carbon $from, Carbon $to, string $direction, int $perPage, int $page): array
    {
        $candidates = $this->candidates($account, $from, $to);

        /** @var list<int> $ids */
        $ids = $candidates
            ->clone()
            ->orderBy('published_at', $direction)
            ->orderByDesc('id')
            ->forPage($page, $perPage)
            ->pluck('id')
            ->all();

        return ['ids' => $ids, 'total' => $candidates->count()];
    }

    /**
     * A derived ordering, computed once per (generation, account, range,
     * timezone, sort, direction) and then sliced per page.
     *
     * The ordering is what is cached, not the rows: the id list is small enough
     * to keep whole, and the page that is actually returned is still loaded
     * fresh with its relations, so a cache hit never serves a stale excerpt,
     * thumbnail or metric value. Nor can it omit a post that has since become
     * listable: a post is only eligible once its analytics are stored, and the
     * job that stores them busts the generation this key is built on. The
     * opposite direction has no such guarantee — deleting a post busts nothing —
     * so listable() intersects whatever comes back here with the live ids.
     *
     * The timezone is in the key for the same reason AccountReport::reportKey()
     * carries it — the range is keyed by its dates, and two zones can resolve the
     * same pair of dates to different instants. The contract is in it for the
     * reason given on AccountReport::CONTRACT: these entries outlive a deploy,
     * and a row payload that changed shape must not be served from before it.
     *
     * @param  array<string, array{status: MetricStatus, reason: string|null, remedy: string|null}>  $health
     * @param  array{status: MetricStatus, reason: string|null, remedy: string|null}  $interactions
     * @return list<int>
     */
    private function cachedOrdering(
        Account $account,
        MetricSet $set,
        Carbon $from,
        Carbon $to,
        string $timezone,
        string $sort,
        string $direction,
        array $health,
        array $interactions,
    ): array {
        $key = sprintf(
            'analytics:posts:%s:%s:%d:%s_%s:%s:%s:%s',
            AccountReport::CONTRACT,
            ReportCache::generation(),
            $account->id,
            $from->toDateString(),
            $to->toDateString(),
            $timezone,
            $sort,
            $direction,
        );

        return Cache::remember(
            $key,
            now()->addHours(ReportCache::TTL_HOURS),
            fn (): array => $this->ordered($account, $set, $from, $to, $sort, $direction, $health, $interactions),
        );
    }

    /**
     * The range's eligible posts in the requested order, as ids.
     *
     * This is the derived ordering, and it is derived in PHP because neither
     * remaining key is a column: the interaction score picks its own native or
     * fallback keys per stored blob, and a metric lives inside a JSON column that
     * SQLite and PostgreSQL give no portable numeric ordering for. Publish order
     * does not come through here — it is a column, so pagedInSql() answers it
     * without loading the range — but sortValue() still knows how to compute it,
     * because this method stays the reference implementation that the SQL
     * ordering is pinned against in the tests.
     *
     * The candidate query stays slim — three columns — and only the page that is
     * actually returned is reloaded with its relations. It reads the whole range,
     * which is why the caller caches the result.
     *
     * @param  array<string, array{status: MetricStatus, reason: string|null, remedy: string|null}>  $health
     * @param  array{status: MetricStatus, reason: string|null, remedy: string|null}  $interactions
     * @return list<int>
     */
    private function ordered(
        Account $account,
        MetricSet $set,
        Carbon $from,
        Carbon $to,
        string $sort,
        string $direction,
        array $health,
        array $interactions,
    ): array {
        $posts = $this->candidates($account, $from, $to)->get(['id', 'published_at', 'analytics']);

        $values = [];

        foreach ($posts as $post) {
            $values[$post->id] = $this->sortValue($post, $set, $sort, $health, $interactions);
        }

        /** @var list<int> $ids */
        $ids = $posts
            ->sort(function (Post $a, Post $b) use ($values, $direction): int {
                $order = $values[$a->id] <=> $values[$b->id];

                if ($direction === 'desc') {
                    $order = -$order;
                }

                return $order !== 0 ? $order : $this->tiebreak($a, $b);
            })
            ->pluck('id')
            ->values()
            ->all();

        return $ids;
    }

    /**
     * The one query both paths page: this account's posts that are published,
     * carry analytics and fall inside the range. Shared so the SQL ordering and
     * the derived one can never disagree about which posts exist.
     *
     * @return Builder<Post>
     */
    private function candidates(Account $account, Carbon $from, Carbon $to): Builder
    {
        return Post::query()
            ->where('account_id', $account->id)
            ->analyticsEligible()
            ->publishedBetween($from, $to);
    }

    /**
     * A metric that cannot be trusted sorts as null on every row rather than as
     * a fabricated zero, so the tiebreak alone decides the order and the reader
     * is not shown a ranking built from nothing.
     *
     * The publish-time branch is no longer reached in production — pagedInSql()
     * answers that key without loading the range — and is kept because it, with
     * tiebreak(), is the definition the SQL ordering has to match, and the tests
     * hold the two against each other.
     *
     * @param  array<string, array{status: MetricStatus, reason: string|null, remedy: string|null}>  $health
     * @param  array{status: MetricStatus, reason: string|null, remedy: string|null}  $interactions
     */
    private function sortValue(Post $post, MetricSet $set, string $sort, array $health, array $interactions): ?int
    {
        if ($sort === self::SORT_PUBLISHED_AT) {
            return $post->published_at?->getTimestamp() ?? 0;
        }

        if ($sort === self::SORT_INTERACTIONS) {
            return $interactions['status']->servesValue() ? $set->interactionsFor($post->analytics) : null;
        }

        return $health[$sort]['status']->servesValue() ? $set->value($sort, $post->analytics) : null;
    }

    /**
     * Ties are broken the same way every time — newest first, then id — so
     * paging through equal values never shows or skips a post because the
     * database happened to return the rows in a different order.
     */
    private function tiebreak(Post $a, Post $b): int
    {
        $order = ($b->published_at?->getTimestamp() ?? 0) <=> ($a->published_at?->getTimestamp() ?? 0);

        return $order !== 0 ? $order : $b->id <=> $a->id;
    }

    /**
     * The page's posts as rows, in the order the ids arrived in.
     *
     * Each row's interaction `source` is read out of that row's own blob through
     * MetricSet::scoredSource(), not out of the platform's declaration. The two
     * differ exactly where the fallback exists to be used: Instagram omits
     * total_interactions for some media types while still returning likes,
     * comments, saves and shares, and the declaration would have called that row
     * `native` beside a `components` map naming the four parts Zilfu added up —
     * contradicting the row's own components, and contradicting the Interactions
     * KPI one level up in the same response, which resolves the same score for
     * the same range through the same helper. A single blob is never `mixed`; it
     * either carried the platform's total or it did not.
     *
     * @param  list<int>  $ids
     * @param  list<array{key: string, label: string, definition: string, unit: string, headline: bool, status: string, reason: string|null}>  $columns
     * @param  array<string, array{status: MetricStatus, reason: string|null, remedy: string|null}>  $health
     * @param  array{status: MetricStatus, reason: string|null, remedy: string|null}  $interactions
     * @return list<array<string, mixed>>
     */
    private function rows(array $ids, ?MetricSet $set, array $columns, array $health, array $interactions): array
    {
        if ($ids === [] || $set === null) {
            return [];
        }

        $posts = Post::query()
            ->whereIn('id', $ids)
            ->with(['account', 'media'])
            ->get()
            ->keyBy('id');

        $serves = $interactions['status']->servesValue();
        $rows = [];

        foreach ($ids as $id) {
            $post = $posts->get($id);

            if ($post === null) {
                continue;
            }

            $rows[] = [
                'post_id' => $post->id,
                'published_at' => $post->published_at?->toIso8601String(),
                'permalink' => $post->metadata['permalink'] ?? null,
                'imported' => isset($post->metadata['imported_at']),
                'excerpt' => Str::limit((string) $post->content, self::EXCERPT_CHARS),
                'thumbnail' => $post->media->first()?->url,
                'metrics' => $this->metrics($post, $set, $columns, $health),
                'interactions' => [
                    'total' => $serves ? $set->interactionsFor($post->analytics) : null,
                    'source' => $set->scoredSource($post->analytics),
                    'components' => $serves ? $set->interactionComponents($post->analytics) : null,
                    'status' => $interactions['status']->value,
                    'reason' => $interactions['reason'],
                ],
            ];
        }

        return $rows;
    }

    /**
     * One entry per column, always — a row whose metric map skipped the keys it
     * had no number for would leave the table to guess whether a blank cell is
     * a zero, a gap in collection or a column that does not apply here.
     *
     * @param  list<array{key: string, label: string, definition: string, unit: string, headline: bool, status: string, reason: string|null}>  $columns
     * @param  array<string, array{status: MetricStatus, reason: string|null, remedy: string|null}>  $health
     * @return array<string, array{value: int|null, status: string, reason: string|null}>
     */
    private function metrics(Post $post, MetricSet $set, array $columns, array $health): array
    {
        $metrics = [];

        foreach ($columns as $column) {
            $key = $column['key'];

            $metrics[$key] = [
                'value' => $health[$key]['status']->servesValue() ? $set->value($key, $post->analytics) : null,
                'status' => $column['status'],
                'reason' => $column['reason'],
            ];
        }

        return $metrics;
    }
}
