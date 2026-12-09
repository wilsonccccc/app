import { Link } from "@inertiajs/react";
import { Badge } from "@zilfu/ui/badge";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { AccountAvatar } from "@/components/account-avatar";
import { formatUtcTime } from "@/shared/lib/dates";
import { platformNetworkName } from "@/shared/platforms/registry";
import { postStatuses } from "../post-statuses";
import type { BackofficePublishedPost } from "../types";

/** The day label a heading row shows, with today and yesterday named. */
function dayLabel(date: string): string {
  const today = new Date().toISOString().slice(0, 10);
  const yesterday = new Date(Date.now() - 86_400_000).toISOString().slice(0, 10);

  if (date === today) {
    return "Today";
  }

  if (date === yesterday) {
    return "Yesterday";
  }

  return new Date(`${date}T00:00:00Z`).toLocaleDateString(undefined, {
    weekday: "short",
    year: "numeric",
    month: "short",
    day: "numeric",
    timeZone: "UTC",
  });
}

/**
 * Every publish, newest first, under the day it landed on.
 *
 * A day heading rather than a repeated date column: the rows are already sorted
 * by time, so the date is the same for a run of them and printing it on each
 * one is noise the eye has to filter. A day that spans a page boundary gets its
 * heading again on the next page — the alternative would be a page opening with
 * rows belonging to a date it never names.
 *
 * The headings carry no per-day count for the same reason: the page holds a
 * slice of the day, so any number here would either count the slice (and read
 * as the day's total) or the day (and disagree with the rows under it). The
 * chart above the table is where daily totals are answered.
 *
 * Times are UTC, matching the day buckets they sit under and the chart's.
 */
export function PublishedPostsTable({ posts }: { posts: BackofficePublishedPost[] }) {
  if (posts.length === 0) {
    return <p className="text-sm text-muted-foreground">No posts match these filters.</p>;
  }

  return (
    <Table className="[&_td]:py-2 [&_td:first-child]:pl-0 [&_th:first-child]:pl-0 [&_thead_tr]:hover:bg-transparent">
      <TableHeader>
        <TableRow>
          <TableHead className="w-20">Time</TableHead>
          <TableHead>Account</TableHead>
          <TableHead>Status</TableHead>
          <TableHead>Created with</TableHead>
          <TableHead>Author</TableHead>
          <TableHead>Space</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        {posts.flatMap((post, index) => {
          // The list arrives sorted by time, so a day starts wherever the date
          // differs from the row before it — no grouping pass needed.
          const startsDay = index === 0 || posts[index - 1].date !== post.date;

          return [
            startsDay ? (
              <TableRow key={`${post.date}-heading`} className="hover:bg-transparent">
                <TableCell
                  colSpan={6}
                  className="pt-5 pb-1 text-[11px] font-semibold tracking-[0.1em] text-muted-foreground uppercase"
                >
                  {dayLabel(post.date)}
                </TableCell>
              </TableRow>
            ) : null,
            <TableRow key={post.id}>
              <TableCell className="text-sm text-muted-foreground tabular-nums">
                {formatUtcTime(post.activity_at)}
              </TableCell>
              <TableCell>
                {post.account ? (
                  <div className="flex items-center gap-2.5">
                    <AccountAvatar
                      social={post.account.social}
                      src={post.account.avatar}
                      name={post.account.display_name}
                      size="sm"
                      announceNetwork
                    />
                    <div className="flex min-w-0 flex-col">
                      <span className="truncate text-sm font-medium">
                        {post.account.display_name}
                      </span>
                      <span className="truncate text-xs text-muted-foreground">
                        @{post.account.handler} · {platformNetworkName(post.account.social)}
                      </span>
                    </div>
                  </div>
                ) : (
                  <span className="text-sm text-muted-foreground">—</span>
                )}
              </TableCell>
              <TableCell>
                <Badge variant="outline">
                  <span
                    className="size-2 rounded-full"
                    style={{
                      backgroundColor: postStatuses.find((status) => {
                        return status.value === post.status;
                      })?.color,
                    }}
                  />
                  {postStatuses.find((status) => {
                    return status.value === post.status;
                  })?.label ?? "Unknown"}
                </Badge>
              </TableCell>
              <TableCell className="text-sm text-muted-foreground">
                {post.created_with ?? "—"}
              </TableCell>
              <TableCell>
                {post.user ? (
                  <Link
                    href={`/backoffice/users/${post.user.id}`}
                    className="flex min-w-0 flex-col hover:underline"
                  >
                    <span className="truncate text-sm font-medium">{post.user.name}</span>
                    <span className="truncate text-xs text-muted-foreground">
                      {post.user.email}
                    </span>
                  </Link>
                ) : (
                  <span className="text-sm text-muted-foreground">—</span>
                )}
              </TableCell>
              <TableCell>
                {post.space ? (
                  <Link
                    href={`/backoffice/spaces/${post.space.id}`}
                    className="text-sm text-muted-foreground hover:underline"
                  >
                    {post.space.name}
                  </Link>
                ) : (
                  <span className="text-sm text-muted-foreground">—</span>
                )}
              </TableCell>
            </TableRow>,
          ];
        })}
      </TableBody>
    </Table>
  );
}
