import type { MetricStatus, SortDirection } from "../types";

/**
 * Every prop the page's two filters have to bring back, deferred and plain
 * alike.
 *
 * The account picker and the date picker each rewrite part of the query
 * string, so both need the whole list. They previously kept private copies
 * that disagreed, and the date picker's copy omitted `account_id`, so the
 * picker's label snapped back to the default account whenever the range moved.
 */
export const ANALYTICS_RELOAD_PROPS = ["account_id", "from", "to", "report", "posts"];

/** Sorting and paging move the table and nothing else — the report is unchanged by either. */
export const POSTS_RELOAD_PROPS = ["posts"];

/**
 * A view of the posts table, as the query string carries it.
 *
 * Sorting and paging are URL state rather than component state: the table
 * reloads only the `posts` prop, but the parameters travel through the address
 * so a refresh, a back button and a pasted link all land on the view the
 * reader was actually looking at.
 */
export type PostsView = {
  accountId: number;
  from: string;
  to: string;
  sort: string;
  direction: SortDirection;
  page: number;
};

export function postsParams(view: PostsView): Record<string, string> {
  return {
    account_id: String(view.accountId),
    from: view.from,
    to: view.to,
    sort: view.sort,
    dir: view.direction,
    page: String(view.page),
  };
}

export function postsUrl(view: PostsView): string {
  return `/analytics?${new URLSearchParams(postsParams(view)).toString()}`;
}

/**
 * The ordering the URL is already carrying, for a filter to copy forward.
 *
 * The pickers rebuild the query string wholesale, so whatever they do not copy
 * is dropped — and the two parameters want opposite treatment. The ordering
 * belongs to the reader, not to the range, so moving the dates keeps it. The
 * page number does not survive either filter: page 7 of a window that now
 * holds two pages is an empty table the reader never asked for.
 *
 * Changing the ACCOUNT drops the sort too, which is why this is the date
 * picker's helper alone — a sort key is a metric key out of one platform's
 * catalogue, and carrying `saves` onto a Facebook page is a 422.
 */
export function carriedSort(search: string): Record<string, string> {
  const params = new URLSearchParams(search);
  const sort = params.get("sort");
  const direction = params.get("dir");

  return {
    ...(sort ? { sort } : {}),
    ...(direction ? { dir: direction } : {}),
  };
}

export function exportUrl(from?: string, to?: string, accountId?: number | null): string {
  const params = new URLSearchParams();

  if (from && to) {
    params.set("from", from);
    params.set("to", to);
  }

  if (accountId != null) {
    params.set("account_id", String(accountId));
  }

  const query = params.toString();

  return query ? `/analytics/export?${query}` : "/analytics/export";
}

/**
 * Plain-English copy for the reasons the report serves.
 *
 * The payload names causes, not sentences. Phrasing them in each component is
 * how the same missing permission came to be described three different ways.
 */
const REASONS: Record<string, string> = {
  permission_missing: "This connection is missing the permission it needs.",
  metric_deprecated: "The platform stopped reporting it.",
  social_disabled: "Collection is paused for this network.",
  not_supported: "This account doesn't report it.",
  not_collected_yet: "Nothing has been collected yet.",
};

export function reasonLabel(reason: string | null | undefined): string | null {
  if (!reason) {
    return null;
  }

  return REASONS[reason] ?? reason.replace(/_/g, " ");
}

/**
 * Whether a status still carries a number worth printing.
 *
 * The mirror of `MetricStatus::servesValue()` in
 * `app/Enums/Analytics/MetricStatus.php`, and it has to stay the mirror: the
 * two sides drifting is what blanked every tile on every X account, where
 * `ANALYTICS_DISABLED_SOCIALS` pauses collection but the history already on
 * disk genuinely happened. Only `unavailable` was never collected at all.
 *
 * This answers "can I show this number?". Whether to caveat it is a separate
 * question, and its answer is `status !== "ok"` — a paused figure is both
 * shown and explained.
 */
export function servesValue(status: MetricStatus): boolean {
  return status !== "unavailable";
}

/** A rate is already a percentage; a null one is a rate we refuse to guess at. */
export function formatRate(value: number | null): string {
  return value === null ? "—" : `${value.toFixed(2)}%`;
}

/**
 * Signed movement, in percent for counts and percentage POINTS for rates —
 * reporting 2% to 3% as "50% up" was true and useless.
 */
export function formatChange(value: number, unit: "percent" | "percentage_points"): string {
  const magnitude = Math.abs(value);

  return unit === "percentage_points"
    ? `${magnitude.toFixed(2)} pp`
    : `${magnitude >= 100 ? Math.round(magnitude) : magnitude.toFixed(1)}%`;
}
