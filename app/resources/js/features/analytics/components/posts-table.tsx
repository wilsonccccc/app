import { router } from "@inertiajs/react";
import { Badge } from "@zilfu/ui/badge";
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@zilfu/ui/empty";
import { Tooltip, TooltipContent, TooltipItem, TooltipTrigger } from "@zilfu/ui/tooltip";
import {
  ArrowDownIcon,
  ArrowUpIcon,
  ExternalLinkIcon,
  InfoIcon,
  LineChartIcon,
} from "lucide-react";
import { useMemo } from "react";
import {
  Pagination,
  PaginationContent,
  PaginationEllipsis,
  PaginationItem,
  PaginationLink,
  PaginationNext,
  PaginationPrevious,
} from "@/components/ui/pagination";
import { formatShortDateTime } from "@/shared/lib/dates";
import { formatMetricValue } from "@/shared/platforms/metrics";
import {
  POSTS_RELOAD_PROPS,
  postsParams,
  postsUrl,
  reasonLabel,
  servesValue,
} from "../domain/format";
import { pageWindow } from "../domain/pagination";
import type { AccountPosts, PostRow, SortDirection } from "../types";

const PUBLISHED = "published_at";

type Column = {
  key: string;
  label: string;
  /** What the platform says the metric counts; the score has no such entry. */
  definition: string | null;
  sortable: boolean;
  /** Why the column cannot be ordered by — only ever set when it cannot. */
  reason: string | null;
  cell: (row: PostRow) => string;
};

/**
 * An em-dash, never a zero.
 *
 * A metric that was never collected is not a metric that measured nothing, and
 * a table is the one place the difference disappears silently: a column of
 * zeros reads as a quiet account rather than a missing permission.
 */
function figure(value: number | null, status: PostRow["interactions"]["status"]): string {
  return servesValue(status) ? formatMetricValue(value) : "—";
}

/**
 * The publish date, then the platform's own catalogue in the platform's own
 * order.
 *
 * Which metrics exist and what they are called is the server's to declare —
 * the page has no list of its own, which is what lets a Pinterest board and a
 * Facebook page share this table without either being described in the other's
 * words.
 *
 * The interaction score deliberately gets no column. Where a platform publishes
 * a total of its own it is already in the catalogue — Instagram's
 * `total_interactions` — so adding one would print it twice; where it does not,
 * the column was a name Zilfu coined standing among names the network actually
 * uses, beside the very components it was summed from. `KpiRow` refuses the
 * same tile for the same reason. The score is still in the payload, still ranks
 * and still sorts for API callers; it just does not pose as a platform metric.
 */
function tableColumns(posts: AccountPosts): { published: Column; metrics: Column[] } {
  const options = new Map(
    posts.sort.options.map((option) => {
      return [option.key, option];
    }),
  );

  const column = (key: string, label: string, cell: Column["cell"]): Column => {
    const option = options.get(key);

    return {
      key,
      label: option?.label ?? label,
      definition: null,
      sortable: option?.sortable ?? false,
      reason: option?.sortable === false ? option.reason : null,
      cell,
    };
  };

  return {
    published: column(PUBLISHED, "Published", (row) => {
      return row.published_at ? formatShortDateTime(row.published_at) : "—";
    }),
    metrics: posts.columns.map((metric): Column => {
      return {
        ...column(metric.key, metric.label, (row) => {
          const value = row.metrics[metric.key];

          return value ? figure(value.value, value.status) : "—";
        }),
        definition: metric.definition,
      };
    }),
  };
}

function SortIndicator({ direction }: { direction: SortDirection }) {
  return direction === "asc" ? (
    <ArrowUpIcon className="size-3" />
  ) : (
    <ArrowDownIcon className="size-3" />
  );
}

/**
 * A header that either orders the table or says why it cannot.
 *
 * A metric the account declares but cannot collect still gets its column —
 * dropping it would hide what the platform is supposed to report — and every
 * cell under it is an em-dash. Ordering by it would shuffle the rows on no
 * information at all, so the click is refused and the reason is what the
 * header offers instead.
 */
function SortableHeader({
  column,
  active,
  direction,
  onSort,
}: {
  column: Column;
  active: boolean;
  direction: SortDirection;
  onSort: () => void;
}) {
  if (!column.sortable) {
    const note = reasonLabel(column.reason) ?? "Not reported for this account.";

    return (
      <span className="inline-flex items-center gap-1 text-muted-foreground/70">
        {column.label}
        <Tooltip>
          <TooltipTrigger asChild>
            <button
              type="button"
              aria-label={`${column.label}: ${note}`}
              className="-m-1 shrink-0 rounded-full p-1"
            >
              <InfoIcon className="size-3.5" />
            </button>
          </TooltipTrigger>
          <TooltipContent rich side="bottom">
            <TooltipItem term={column.label}>
              {column.definition && <span>{column.definition}</span>}
              <span>{note}</span>
            </TooltipItem>
          </TooltipContent>
        </Tooltip>
      </span>
    );
  }

  return (
    <button
      type="button"
      onClick={onSort}
      title={column.definition ?? undefined}
      /**
       * `uppercase` is repeated here even though the header row already carries
       * it: the UA stylesheet sets `text-transform: none` on form controls, and
       * Tailwind's preflight forwards font, letter-spacing and colour into a
       * button but not that — so every sortable column rendered in title case
       * beside a hardcoded, uppercase "POST".
       */
      className={`inline-flex items-center gap-1 rounded-sm uppercase transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${
        active ? "text-foreground" : ""
      }`}
    >
      {column.label}
      {active && <SortIndicator direction={direction} />}
    </button>
  );
}

/** One line of the post itself, or the fact that it has none. */
function Caption({ excerpt }: { excerpt: string | null }) {
  return (
    <span className="line-clamp-1 leading-snug">
      {excerpt || <span className="text-muted-foreground">No caption</span>}
    </span>
  );
}

function NoPosts({ total }: { total: number }) {
  return (
    <Empty className="border-0">
      <EmptyHeader>
        <EmptyMedia variant="icon">
          <LineChartIcon />
        </EmptyMedia>
        <EmptyTitle>
          {total === 0 ? "No published posts in this range" : "Nothing on this page"}
        </EmptyTitle>
        <EmptyDescription>
          {total === 0
            ? "Pick a wider range or wait for new posts to be published and synced."
            : "This page is past the end of the range — step back to see the posts in it."}
        </EmptyDescription>
      </EmptyHeader>
    </Empty>
  );
}

/**
 * Every post published in the range, in whatever order the reader wants it.
 *
 * This replaces a fixed five-row "top posts" table beside a grid of cards that
 * showed the same posts again in a different shape. Neither could answer "which
 * post got the most saves", because the ranking was the server's single choice
 * of metric and the cards had no order at all. Sorting and paging go back to
 * the server — the interaction score is derived per post and a metric lives in
 * a JSON blob, so neither can be ordered in the browser without the page
 * holding a copy of the whole range.
 */
export function PostsTable({ posts }: { posts: AccountPosts }) {
  const { published, metrics } = useMemo(() => {
    return tableColumns(posts);
  }, [posts]);

  const { current_page, last_page, per_page, total } = posts.meta;

  const view = {
    accountId: posts.account.id,
    from: posts.range.from,
    to: posts.range.to,
  };

  const sortBy = (key: string) => {
    /**
     * Clicking the column already in force flips it; a new column starts at
     * descending, because "most" is what a reader clicking a metric is after
     * and a date's newest-first is the order the list already opened in.
     */
    const direction: SortDirection =
      key === posts.sort.key && posts.sort.direction === "desc" ? "asc" : "desc";

    router.get("/analytics", postsParams({ ...view, sort: key, direction, page: 1 }), {
      only: POSTS_RELOAD_PROPS,
      preserveState: true,
      preserveScroll: true,
    });
  };

  const pageUrl = (page: number) => {
    return postsUrl({ ...view, sort: posts.sort.key, direction: posts.sort.direction, page });
  };

  const ariaSort = (key: string): "ascending" | "descending" | "none" => {
    return posts.sort.key === key
      ? posts.sort.direction === "asc"
        ? "ascending"
        : "descending"
      : "none";
  };

  const first = posts.data.length === 0 ? 0 : (current_page - 1) * per_page + 1;
  const pages = pageWindow(current_page, last_page);

  return (
    <div>
      {posts.data.length === 0 ? (
        <NoPosts total={total} />
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full border-collapse text-sm">
            <thead>
              <tr className="border-b text-[10px] font-medium tracking-[0.12em] text-muted-foreground/80 uppercase">
                <th scope="col" className="py-3.5 pr-4 pl-0 text-left font-medium">
                  Post
                </th>
                <th
                  scope="col"
                  aria-sort={ariaSort(PUBLISHED)}
                  className="px-4 py-3.5 text-left font-medium whitespace-nowrap"
                >
                  <SortableHeader
                    column={published}
                    active={posts.sort.key === PUBLISHED}
                    direction={posts.sort.direction}
                    onSort={() => {
                      return sortBy(PUBLISHED);
                    }}
                  />
                </th>
                {metrics.map((column) => {
                  return (
                    <th
                      key={column.key}
                      scope="col"
                      aria-sort={ariaSort(column.key)}
                      /**
                       * Right, not centre. These are quantities read down the
                       * column, and only a right edge lines their digits up —
                       * centred, 1.2K and 104 put their units in different
                       * places and the eye has to re-find the magnitude on
                       * every row.
                       */
                      className="px-4 py-3.5 text-right font-medium whitespace-nowrap last:pr-0"
                    >
                      <SortableHeader
                        column={column}
                        active={posts.sort.key === column.key}
                        direction={posts.sort.direction}
                        onSort={() => {
                          return sortBy(column.key);
                        }}
                      />
                    </th>
                  );
                })}
              </tr>
            </thead>
            <tbody className="divide-y divide-border/50">
              {posts.data.map((row) => {
                return (
                  <tr key={row.post_id} className="transition-colors hover:bg-muted/30">
                    <td className="min-w-[20rem] py-3.5 pr-4 pl-0">
                      {/**
                       * Caption only, no media tile. The row's job is to rank a
                       * post by a number, and a thumbnail down every row bought
                       * height and alignment work without helping a reader find
                       * the post they mean — the caption already does that.
                       * `thumbnail` stays in the payload, so this is a display
                       * decision the API and MCP consumers do not pay for.
                       */}
                      <span className="flex items-center gap-2.5">
                        {/**
                         * The caption is the link, rather than an icon in a
                         * column of its own. The text is the thing a reader is
                         * already aiming at, and the old leading gutter had to
                         * be conjured away entirely on the accounts where no
                         * row can be opened — TikTok returns no permalink on
                         * any publish path — which left the first column
                         * shifting between accounts.
                         */}
                        {row.permalink ? (
                          <a
                            href={row.permalink}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex min-w-0 items-center gap-1.5 rounded-sm transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                          >
                            <Caption excerpt={row.excerpt} />
                            <ExternalLinkIcon
                              aria-hidden
                              className="size-3 shrink-0 text-muted-foreground"
                            />
                            <span className="sr-only">— open on the platform</span>
                          </a>
                        ) : (
                          <Caption excerpt={row.excerpt} />
                        )}
                        {row.imported && (
                          <Badge variant="secondary" className="shrink-0 text-[10px]">
                            Imported
                          </Badge>
                        )}
                      </span>
                    </td>

                    <td className="px-4 py-3.5 text-[13px] whitespace-nowrap text-muted-foreground">
                      {published.cell(row)}
                    </td>

                    {metrics.map((column) => {
                      return (
                        <td
                          key={column.key}
                          className="px-4 py-3.5 text-right font-mono text-[13px] tabular-nums last:pr-0"
                        >
                          {column.cell(row)}
                        </td>
                      );
                    })}
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      {total > 0 && (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t py-3.5">
          <span className="text-xs text-muted-foreground">
            {posts.data.length === 0
              ? `${total} ${total === 1 ? "post" : "posts"} in this range`
              : `Showing ${first}–${first + posts.data.length - 1} of ${total} ${
                  total === 1 ? "post" : "posts"
                }`}
          </span>

          {last_page > 1 && (
            <Pagination className="mx-0 w-auto justify-end">
              <PaginationContent>
                {current_page > 1 && (
                  <PaginationItem>
                    <PaginationPrevious
                      href={pageUrl(current_page - 1)}
                      only={POSTS_RELOAD_PROPS}
                    />
                  </PaginationItem>
                )}

                {pages.map((page, index) => {
                  return page === null ? (
                    /* A gap has no identity of its own; its position is all it is. */
                    <PaginationItem key={`gap-${index}`}>
                      <PaginationEllipsis />
                    </PaginationItem>
                  ) : (
                    <PaginationItem key={page}>
                      <PaginationLink
                        href={pageUrl(page)}
                        only={POSTS_RELOAD_PROPS}
                        isActive={page === current_page}
                        aria-label={`Go to page ${page}`}
                      >
                        {page}
                      </PaginationLink>
                    </PaginationItem>
                  );
                })}

                {current_page < last_page && (
                  <PaginationItem>
                    <PaginationNext href={pageUrl(current_page + 1)} only={POSTS_RELOAD_PROPS} />
                  </PaginationItem>
                )}
              </PaginationContent>
            </Pagination>
          )}
        </div>
      )}
    </div>
  );
}
