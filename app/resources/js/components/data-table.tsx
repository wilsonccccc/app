import {
  Pagination,
  PaginationContent,
  PaginationItem,
  PaginationNext,
  PaginationPrevious,
} from "@/components/ui/pagination";

/**
 * The look shared by the app's list tables (posts, approvals, inbox), so the
 * three read as one surface.
 *
 * Fixed layout, because the widths must not depend on the rows: with `auto`, a
 * page of longer content re-measures the table and the columns twitch sideways
 * under the reader. It is also what makes a flexible column truncate — an auto
 * column grows to its text instead of clipping it. Callers add a `min-w-*` so
 * the table scrolls in its own wrapper on narrow screens.
 */
export const DATA_TABLE_CLASS = "table-fixed [&_tbody_tr]:h-12 [&_td]:px-3 [&_th]:px-3";

export const DATA_TABLE_HEADER_CLASS =
  "text-[10px] font-semibold tracking-[0.1em] text-muted-foreground uppercase [&_tr]:hover:bg-transparent";

/**
 * For a table that runs the full width of its page: every row line spans the
 * same edge-to-edge width, and the outer cells pad in to the header's `px-6`.
 */
export const EDGE_TO_EDGE =
  "[&_td:first-child]:pl-6 [&_td:last-child]:pr-6 [&_th:first-child]:pl-6 [&_th:last-child]:pr-6 [&_[data-slot=empty]]:mx-6 [&_[data-slot=empty]]:w-auto";

/** `Page N of M` plus previous/next, shown only when there is a second page. */
export function TablePagination({
  page,
  lastPage,
  onPage,
}: {
  page: number;
  lastPage: number;
  onPage: (page: number) => void;
}) {
  if (lastPage <= 1) {
    return null;
  }

  return (
    <div className="flex items-center justify-between gap-3 px-6 py-4">
      <span className="text-xs text-muted-foreground tabular-nums">
        Page {page} of {lastPage}
      </span>

      <Pagination className="mx-0 w-auto justify-end">
        <PaginationContent>
          {page > 1 && (
            <PaginationItem>
              <PaginationPrevious
                onClick={() => {
                  return onPage(page - 1);
                }}
              />
            </PaginationItem>
          )}
          {page < lastPage && (
            <PaginationItem>
              <PaginationNext
                onClick={() => {
                  return onPage(page + 1);
                }}
              />
            </PaginationItem>
          )}
        </PaginationContent>
      </Pagination>
    </div>
  );
}
