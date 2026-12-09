import type { ReactNode } from "react";
import { cn } from "@/shared/lib/utils";

/**
 * Tables inside a detail tab: the listings' tracked-out header, flush with the
 * section heading instead of padded in from a card edge.
 */
export const SECTION_TABLE_CLASS =
  "[&_td]:py-2 [&_td:first-child]:pl-0 [&_th:first-child]:pl-0 [&_td:last-child]:pr-0 [&_th:last-child]:pr-0";

/** A titled block of a detail tab. `empty` replaces the body when set. */
export function DetailSection({
  title,
  description,
  action,
  empty,
  className,
  children,
}: {
  title: string;
  description?: ReactNode;
  action?: ReactNode;
  empty?: string | false;
  className?: string;
  children?: ReactNode;
}) {
  return (
    <section className={cn("flex min-w-0 flex-col gap-3", className)}>
      <div className="flex flex-wrap items-end justify-between gap-2">
        <div className="flex flex-col gap-0.5">
          <h2 className="text-sm font-medium">{title}</h2>
          {description && <p className="text-xs text-muted-foreground">{description}</p>}
        </div>
        {action}
      </div>
      {empty ? (
        <p className="rounded-lg border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
          {empty}
        </p>
      ) : (
        <div className="min-w-0 overflow-x-auto">{children}</div>
      )}
    </section>
  );
}
