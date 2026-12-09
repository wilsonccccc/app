import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from "@zilfu/ui/empty";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@zilfu/ui/table";
import { CheckCheckIcon, Clock3Icon, MessageSquareIcon, SendIcon } from "lucide-react";
import { Fragment } from "react";
import { AccountAvatar } from "@/components/account-avatar";
import {
  DATA_TABLE_CLASS,
  DATA_TABLE_HEADER_CLASS,
  TablePagination,
} from "@/components/data-table";
import { formatCalendarDateTime, relativeTime } from "@/shared/lib/dates";
import { cn } from "@/shared/lib/utils";
import type { Paginated, PostReview } from "@/shared/types";
import type { ApprovalTab } from "../types";

const EMPTY_COPY: Record<ApprovalTab, { title: string; description: string }> = {
  waiting: {
    title: "You’re all caught up",
    description: "New submissions will appear here when they are ready for a decision.",
  },
  changes_requested: {
    title: "Nothing has been sent back",
    description: "Posts that need another pass will stay here until they are resubmitted.",
  },
  approved: {
    title: "No approved posts yet",
    description: "Completed decisions will build a review history here.",
  },
};

function ReviewRow({
  review,
  active,
  onOpen,
}: {
  review: PostReview;
  active: boolean;
  onOpen: () => void;
}) {
  const post = review.post;
  const account = post?.account;
  const activityAt = review.decision ? review.decided_at : review.requested_at;
  const comments = review.comments?.length ?? 0;

  return (
    <TableRow
      tabIndex={0}
      aria-current={active || undefined}
      data-state={active ? "selected" : undefined}
      onClick={onOpen}
      onKeyDown={(event) => {
        if (event.key === "Enter" || event.key === " ") {
          event.preventDefault();
          onOpen();
        }
      }}
      className="cursor-default outline-none focus-visible:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
    >
      <TableCell>
        <AccountAvatar
          social={account?.social}
          src={account?.avatar}
          name={account?.display_name}
          size="xs"
          announceNetwork
        />
      </TableCell>
      <TableCell>
        <div className="flex min-w-0 flex-col">
          <span className="truncate text-sm font-medium">
            {account?.display_name ?? "Unknown account"}
          </span>
          <span className="truncate text-xs text-muted-foreground">
            {account?.handler ? `@${account.handler}` : "Account unavailable"}
          </span>
        </div>
      </TableCell>
      <TableCell className="truncate text-foreground/85" title={post?.content ?? undefined}>
        {post?.content?.trim() || "Media-only post"}
      </TableCell>
      <TableCell className="truncate text-sm text-muted-foreground">
        {review.requested_by?.name ?? "Unknown submitter"}
      </TableCell>
      <TableCell
        className="text-sm text-muted-foreground"
        title={review.publish_now ? undefined : formatCalendarDateTime(review.scheduled_at)}
      >
        <span className="flex items-center gap-1.5">
          {review.publish_now ? (
            <>
              <SendIcon className="size-3.5 shrink-0" /> On approval
            </>
          ) : (
            <>
              <Clock3Icon className="size-3.5 shrink-0" />
              <span className="truncate">{formatCalendarDateTime(review.scheduled_at)}</span>
            </>
          )}
        </span>
      </TableCell>
      <TableCell
        className="text-sm text-muted-foreground"
        aria-label={`${comments} ${comments === 1 ? "comment" : "comments"}`}
      >
        <span className="flex items-center gap-1">
          <MessageSquareIcon className="size-3.5" /> {comments}
        </span>
      </TableCell>
      <TableCell className="text-right text-sm text-muted-foreground tabular-nums">
        {relativeTime(activityAt)}
      </TableCell>
    </TableRow>
  );
}

export function ApprovalList({
  reviews,
  tab,
  selectedId,
  onOpen,
  onPage,
}: {
  reviews: Paginated<PostReview>;
  tab: ApprovalTab;
  selectedId?: number;
  onOpen: (review: PostReview) => void;
  onPage: (page: number) => void;
}) {
  if (reviews.data.length === 0) {
    const empty = EMPTY_COPY[tab];

    return (
      <Empty className="mt-2 flex-1 border bg-muted/50">
        <EmptyHeader>
          <EmptyMedia variant="icon">
            <CheckCheckIcon />
          </EmptyMedia>
          <EmptyTitle>{empty.title}</EmptyTitle>
          <EmptyDescription>{empty.description}</EmptyDescription>
        </EmptyHeader>
      </Empty>
    );
  }

  const groups = new Map<string, PostReview[]>();

  for (const review of reviews.data) {
    const key = review.post?.cluster_id ?? String(review.id);

    groups.set(key, [...(groups.get(key) ?? []), review]);
  }

  return (
    <div className="min-w-0">
      <Table aria-label="Post reviews" className={cn("min-w-[60rem]", DATA_TABLE_CLASS)}>
        <TableHeader className={DATA_TABLE_HEADER_CLASS}>
          <TableRow>
            <TableHead className="w-20">Social</TableHead>
            <TableHead className="w-48">Account</TableHead>
            <TableHead>Content</TableHead>
            <TableHead className="w-36">Submitted by</TableHead>
            <TableHead className="w-44">Scheduled at</TableHead>
            <TableHead className="w-16">Notes</TableHead>
            <TableHead className="w-24 text-right">Updated</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {[...groups.entries()].map(([clusterId, cluster]) => {
            return (
              <Fragment key={clusterId}>
                {cluster.length > 1 && (
                  <TableRow className="h-auto! bg-muted/35 hover:bg-muted/35">
                    <TableCell
                      colSpan={7}
                      className="py-1.5 text-[11px] font-medium text-muted-foreground"
                    >
                      {cluster.length} account variants
                    </TableCell>
                  </TableRow>
                )}
                {cluster.map((review) => {
                  return (
                    <ReviewRow
                      key={review.id}
                      review={review}
                      active={review.id === selectedId}
                      onOpen={() => {
                        return onOpen(review);
                      }}
                    />
                  );
                })}
              </Fragment>
            );
          })}
        </TableBody>
      </Table>

      <TablePagination
        page={reviews.meta.current_page}
        lastPage={reviews.meta.last_page}
        onPage={onPage}
      />
    </div>
  );
}
