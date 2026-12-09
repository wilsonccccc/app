import { TableHead } from "@zilfu/ui/table";
import { ArrowDownIcon, ArrowUpIcon } from "lucide-react";
import type { ReactNode } from "react";
import { cn } from "@/shared/lib/utils";

/**
 * A column header that orders a server-paginated table. `direction` is set only
 * on the active column; the arrow and `aria-sort` follow it.
 *
 * `uppercase` is repeated on the button: the UA stylesheet resets
 * `text-transform` on form controls, so it would not inherit the
 * DATA_TABLE_HEADER_CLASS casing from the row.
 */
export function SortableTableHead({
  children,
  direction,
  onSort,
  className,
}: {
  children: ReactNode;
  direction: "asc" | "desc" | null;
  onSort: () => void;
  className?: string;
}) {
  const Arrow = direction === "asc" ? ArrowUpIcon : ArrowDownIcon;

  return (
    <TableHead
      className={className}
      aria-sort={direction ? (direction === "asc" ? "ascending" : "descending") : "none"}
    >
      <button
        type="button"
        onClick={onSort}
        className={cn(
          "inline-flex items-center gap-1 rounded-sm uppercase transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none",
          direction && "text-foreground",
        )}
      >
        {children}
        {direction && <Arrow className="size-3" />}
      </button>
    </TableHead>
  );
}
