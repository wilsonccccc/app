/**
 * The shape `App\Services\Analytics\Reporting\AccountReport` serves.
 *
 * Every number the analytics page shows is already computed there — the page
 * formats, it never derives. `tests/Feature/Analytics/AccountReportTest.php` is
 * the authoritative spec these types mirror.
 */

export type MetricStatus = "ok" | "unavailable" | "paused";

export type MetricUnit = "people" | "events" | "actions" | "count" | "ratio";

export type MetricRole = "audience" | "interaction" | "amplification" | "click" | "audience_size";

export type MetricScope = "post" | "account";

export type CollectionState =
  | "ok"
  | "partial"
  | "unsupported"
  | "paused"
  | "disconnected"
  | "never_collected";

/** Why a metric or an account has no trustworthy number. */
export type UnavailableReason =
  | "permission_missing"
  | "metric_deprecated"
  | "social_disabled"
  | "not_supported"
  | "not_collected_yet";

export type Remedy = "reconnect" | "wait";

export type ReportAccount = {
  id: number;
  social: string;
  display_name: string;
  handler: string | null;
  avatar: string | null;
  disconnected_at: string | null;
};

export type ReportRange = {
  from: string;
  to: string;
  timezone: string;
  days: number;
  previous_from: string;
  previous_to: string;
};

export type ReportBasis = {
  series: string;
  values: string;
  note: string;
  comparison_immature: boolean;
};

export type ReportCollection = {
  state: CollectionState;
  reason: string | null;
  remedy: string | null;
  last_collected_at: string | null;
  cadence_hours: number;
  polling_window_days: number;
};

export type ReportCoverage = {
  posts_in_range: number;
  posts_imported: number;
  days_in_range: number;
  days_with_posts: number;
};

export type ReportMetric = {
  key: string;
  label: string;
  definition: string;
  unit: MetricUnit;
  accumulation: "cumulative" | "windowed" | "level";
  scope: MetricScope;
  role: MetricRole;
  window_days: number | null;
  headline: boolean;
  chartable: boolean;
  status: MetricStatus;
  reason: string | null;
  remedy: string | null;
};

/**
 * `previous` and `change_pct` are null together on a metric the platform reports
 * over a rolling window — every Pinterest post metric is a trailing 90-day
 * counter — because two overlapping windows cannot be subtracted: the difference
 * is the window moving, not the audience changing.
 */
export type ReportTotal = {
  key: string;
  label: string;
  unit: MetricUnit;
  value: number | null;
  previous: number | null;
  change_pct: number | null;
  change_unit: "percent";
  status: MetricStatus;
  reason: string | null;
  remedy: string | null;
};

/**
 * `native` is the platform's own declaration — whether it publishes a total
 * under a key of its own — so it is the same in every range and is what decides
 * whether the figure may be presented as the network's own.
 *
 * `source` describes THIS RANGE: `native` when every scored post carried that
 * total, `summed` when none did, `mixed` when the range holds both (Instagram
 * omits `total_interactions` for some media types, so one Reel is enough). Under
 * `mixed`, `components` is the union of what contributed to some post — the
 * native total AND the parts behind it — and adding those up double-counts.
 */
export type ReportInteractions = {
  key: string;
  label: string;
  definition: string;
  native: boolean;
  source: "native" | "summed" | "mixed";
  components: string[];
  value: number | null;
  previous: number | null;
  change_pct: number | null;
  change_unit: "percent";
  status: MetricStatus;
  reason: string | null;
  remedy: string | null;
};

export type ReportRate = {
  key: string;
  label: string;
  definition: string;
  numerator_key: string;
  denominator_key: string;
  denominator_label: string | null;
  denominator_unit: MetricUnit | null;
  basis: string;
  value: number | null;
  per_post_mean: number | null;
  previous: number | null;
  change_pp: number | null;
  change_unit: "percentage_points";
  status: MetricStatus;
  reason: string | null;
  remedy: string | null;
};

/**
 * A day whose `values` are null published nothing; it is a gap, never a zero.
 * A single metric is null on every day when it could not be collected.
 */
export type ReportSeriesPoint = {
  date: string;
  posts: number;
  values: Record<string, number | null> | null;
};

export type ReportSeries = {
  basis: string;
  values: string;
  note: string;
  interval: string;
  timezone: string;
  metrics: string[];
  points: ReportSeriesPoint[];
};

export type AudiencePoint = {
  date: string;
  values: Record<string, number>;
};

export type ReportAudience = {
  supported: boolean;
  metrics: string[];
  points: AudiencePoint[];
  labels?: Record<string, string>;
  latest?: AudiencePoint | null;
  change?: Record<string, number>;
};

export type AccountReport = {
  contract: string;
  account: ReportAccount;
  range: ReportRange;
  basis: ReportBasis | null;
  collection: ReportCollection;
  coverage: ReportCoverage | null;
  metrics: ReportMetric[];
  headline_metric: string | null;
  totals: ReportTotal[];
  interactions: ReportInteractions | null;
  rates: ReportRate[];
  series: ReportSeries | null;
  audience: ReportAudience;
};

/**
 * The shape `App\Services\Analytics\Reporting\PostList` serves.
 *
 * A second payload rather than a slice of the report, because it answers a
 * question the report cannot: the report is one cached figure per range, this
 * is every post in that range at whatever sort and page the reader asked for.
 * `tests/Feature/Api/AnalyticsPostsTest.php` is the authoritative spec — the
 * nullability below is what its "serves a metric it cannot trust as null" and
 * "nulls the interaction total" cases pin down.
 */

export type SortDirection = "asc" | "desc";

/**
 * One column a reader may order by. A metric the account declares but cannot
 * collect is still an option — its values are all null, so ordering by it
 * would say nothing — and `sortable` is false so the header can refuse the
 * click and give `reason` instead.
 */
export type PostSortOption = {
  key: string;
  label: string;
  sortable: boolean;
  reason: string | null;
};

/** The account's own post metrics, in the catalogue's order, each with its own health. */
export type PostColumn = {
  key: string;
  label: string;
  definition: string;
  unit: MetricUnit;
  headline: boolean;
  status: MetricStatus;
  reason: string | null;
};

export type PostMetricValue = {
  value: number | null;
  status: MetricStatus;
  reason: string | null;
};

export type PostRow = {
  post_id: number;
  published_at: string | null;
  permalink: string | null;
  imported: boolean;
  /**
   * Always a string, empty when the post has no caption — `PostList` casts
   * before it truncates. Typing it nullable invited a `?? ""` beside the falsy
   * check that is already the only one needed.
   */
  excerpt: string;
  thumbnail: string | null;
  /** One entry per column key; a metric that serves no value carries a null one. */
  metrics: Record<string, PostMetricValue>;
  /**
   * `total` and `components` are null when a metric feeding the score could
   * not be collected. The post keeps its place in the order, but the number
   * itself must not be shown as if it were measured.
   *
   * `source` says how THIS blob was scored, so it agrees with the `components`
   * beside it. There is no `mixed` here — the account-level source has one,
   * because a range can hold both kinds of post, but a single blob either
   * carried the platform's total or it did not.
   */
  interactions: {
    total: number | null;
    source: "native" | "summed";
    components: Record<string, number> | null;
    status: MetricStatus;
    reason: string | null;
  };
};

export type AccountPosts = {
  contract: string;
  account: ReportAccount;
  range: ReportRange;
  collection: ReportCollection;
  sort: {
    key: string;
    direction: SortDirection;
    options: PostSortOption[];
  };
  columns: PostColumn[];
  data: PostRow[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
};

/** A client-facing report link, as listed in the share panel. */
export type SharedReport = {
  id: number;
  title: string | null;
  url: string;
  account_ids: number[] | null;
  range_mode: "rolling" | "fixed";
  rolling_days: number | null;
  starts_on: string | null;
  ends_on: string | null;
  view_count: number;
  created_at: string | null;
};
