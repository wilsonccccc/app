import type { ReactNode } from "react";
import { PAGE_SHELL_SCROLLER, PageShell } from "@/components/page-shell";
import { cn } from "@/shared/lib/utils";

/**
 * How wide the content column runs. Listings are tables that want the room;
 * the reading pages are prose and cards, which get unreadable past `4xl`.
 * `full` is for the wide tables that would rather have the whole card than be
 * centred in it — there is nothing to read across, only columns to line up.
 */
const WIDTHS = {
  "4xl": "max-w-4xl",
  "6xl": "max-w-6xl",
  full: "max-w-none",
} as const;

/**
 * The frame every backoffice page sits in — the same floating card the rest of
 * the app uses, so /backoffice does not read as a different product.
 *
 * It is a wrapper rather than eight copies of the same scaffolding because the
 * card is three nested pieces that have to agree: the shell owns the header
 * band, the scroller owns the page's only vertical scroll, and the column
 * inside it owns the width and padding. Getting one of the three wrong is how a
 * page ends up with a scrollbar inside a scrollbar, so they are set together.
 */
export function BackofficePage({
  title,
  description,
  actions,
  width = "6xl",
  children,
}: {
  title: string;
  description?: string;
  actions?: ReactNode;
  width?: keyof typeof WIDTHS;
  children: ReactNode;
}) {
  return (
    <PageShell variant="card" title={title} description={description} actions={actions}>
      {/* The card already has exactly the height left inside the app shell, so
          as its flexible child this region takes what remains under the header
          and becomes the only thing on the page that scrolls. */}
      <div className={cn(PAGE_SHELL_SCROLLER, "px-5")}>
        <div className={cn("mx-auto flex w-full min-w-0 flex-col gap-6 pt-6 pb-6", WIDTHS[width])}>
          {children}
        </div>
      </div>
    </PageShell>
  );
}
