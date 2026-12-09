import { Badge } from "@zilfu/ui/badge";
import { CheckIcon, CornerUpLeftIcon, EyeOffIcon } from "lucide-react";
import { INBOX_STATUS } from "../domain/status";

/**
 * Amber, not rose: an unanswered comment is waiting, not broken — rose is the
 * destructive token. The label carries the status for screen readers, which a
 * bare (aria-hidden) lucide glyph could not.
 */
export function StatusBadge({ status }: { status: number }) {
  if (status === INBOX_STATUS.Archived) {
    return (
      <Badge
        variant="secondary"
        className="gap-1 px-1.5 py-0 text-[10px] font-medium text-muted-foreground"
      >
        <EyeOffIcon className="size-3" aria-hidden="true" /> Ignored
      </Badge>
    );
  }

  if (status === INBOX_STATUS.Open) {
    return (
      <Badge
        variant="secondary"
        className="gap-1 border-transparent bg-amber-500/10 px-1.5 py-0 text-[10px] font-medium text-amber-700 dark:text-amber-400"
      >
        <CornerUpLeftIcon className="size-3" aria-hidden="true" /> Needs reply
      </Badge>
    );
  }

  return (
    <Badge
      variant="secondary"
      className="gap-1 px-1.5 py-0 text-[10px] font-medium text-muted-foreground"
    >
      <CheckIcon className="size-3" aria-hidden="true" /> Replied
    </Badge>
  );
}
