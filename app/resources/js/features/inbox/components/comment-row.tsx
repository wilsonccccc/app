import { Checkbox } from "@zilfu/ui/checkbox";
import { TableCell, TableRow } from "@zilfu/ui/table";
import { relativeTime } from "@/shared/lib/dates";
import { cn } from "@/shared/lib/utils";
import { INBOX_STATUS } from "../domain/status";
import type { InboxComment } from "../types";
import { CommentAvatar } from "./comment-avatar";
import { StatusBadge } from "./status-badge";

export function CommentRow({
  comment,
  active,
  checked,
  showAccount,
  showStatus,
  onOpen,
  onToggle,
}: {
  comment: InboxComment;
  active: boolean;
  checked: boolean;
  showAccount: boolean;
  showStatus: boolean;
  onOpen: () => void;
  onToggle: () => void;
}) {
  const authorLabel = comment.author_name ?? `@${comment.author_username ?? "unknown"}`;
  const awaiting = comment.status === INBOX_STATUS.Open;

  return (
    <TableRow
      tabIndex={0}
      aria-current={active || undefined}
      data-state={active || checked ? "selected" : undefined}
      onClick={onOpen}
      onKeyDown={(e) => {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          onOpen();
        }
      }}
      className="cursor-default outline-none focus-visible:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
    >
      <TableCell
        onClick={(e) => {
          return e.stopPropagation();
        }}
        onKeyDown={(e) => {
          return e.stopPropagation();
        }}
      >
        <Checkbox
          checked={checked}
          onCheckedChange={onToggle}
          aria-label={`Select conversation with ${authorLabel}`}
        />
      </TableCell>

      <TableCell>
        <div className="flex min-w-0 items-center gap-3">
          <CommentAvatar comment={comment} />
          <div className="flex min-w-0 flex-col">
            <span className={cn("truncate text-sm", awaiting ? "font-semibold" : "font-medium")}>
              {authorLabel}
            </span>
            {showAccount && comment.account && (
              <span className="truncate text-xs text-muted-foreground">
                @{comment.account.handler}
              </span>
            )}
          </div>
        </div>
      </TableCell>

      {/* One line, so a row is one glance. The payload is capped at 120 chars
          server-side. */}
      <TableCell className="truncate text-muted-foreground">
        {comment.last_message?.is_owned && <span className="text-foreground/70">You: </span>}
        {comment.last_message?.content || comment.content || "—"}
      </TableCell>

      {showStatus && (
        <TableCell>
          <StatusBadge status={comment.status} />
        </TableCell>
      )}

      <TableCell className="text-right text-sm text-muted-foreground tabular-nums">
        {relativeTime(comment.latest_activity_at ?? comment.remote_created_at)}
      </TableCell>
    </TableRow>
  );
}
