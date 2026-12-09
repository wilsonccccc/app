import { MessageSquareWarningIcon } from "lucide-react";
import { formatDateTime } from "@/shared/lib/dates";
import type { PostReview } from "@/shared/types";

/**
 * The one piece of approval context an editor needs: what to change before
 * resubmitting. The complete thread and every review action live in Approvals.
 */
export function ComposerRequestedChanges({ review }: { review: PostReview }) {
  const feedback = review.comments?.at(-1);

  const decisionDetails = [review.decided_by?.name, formatDateTime(review.decided_at)]
    .filter((detail) => {
      return detail && detail !== "—";
    })
    .join(" · ");

  return (
    <section
      aria-labelledby="composer-requested-changes"
      className="rounded-xl border border-amber-500/25 bg-amber-500/5 p-4"
    >
      <div className="flex items-start gap-3">
        <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-amber-500/10 text-amber-700 dark:text-amber-400">
          <MessageSquareWarningIcon aria-hidden="true" className="size-4" />
        </span>
        <div className="min-w-0 flex-1 space-y-1.5">
          <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
            <h3 id="composer-requested-changes" className="text-sm font-medium">
              Requested changes
            </h3>
            {decisionDetails && <p className="text-xs text-muted-foreground">{decisionDetails}</p>}
          </div>
          <p className="text-sm leading-6 whitespace-pre-wrap text-foreground/80">
            {feedback?.body ?? "Update the post, then resubmit it when it is ready."}
          </p>
        </div>
      </div>
    </section>
  );
}
