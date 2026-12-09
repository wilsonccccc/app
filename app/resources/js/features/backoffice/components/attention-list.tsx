import { CircleAlertIcon, TriangleAlertIcon } from "lucide-react";
import { cn } from "@/shared/lib/utils";
import type { AttentionItem } from "../domain/attention";

/**
 * What on this record needs a look, each item opening the tab that shows it.
 * Renders nothing when all is well: an all-clear banner would be noise on most
 * pages.
 */
export function AttentionList({
  items,
  onOpen,
}: {
  items: AttentionItem[];
  onOpen: (tab: string) => void;
}) {
  if (items.length === 0) {
    return null;
  }

  return (
    <section aria-label="Needs attention" className="flex flex-col gap-1.5">
      {items.map((item) => {
        const Icon = item.tone === "destructive" ? CircleAlertIcon : TriangleAlertIcon;

        return (
          <button
            key={item.text}
            type="button"
            onClick={() => {
              return onOpen(item.tab);
            }}
            className={cn(
              "flex items-center gap-2 rounded-md px-3 py-2 text-left text-sm transition-colors",
              item.tone === "destructive"
                ? "bg-destructive/10 text-destructive hover:bg-destructive/15"
                : "bg-amber-500/10 text-amber-700 hover:bg-amber-500/15 dark:text-amber-400",
            )}
          >
            <Icon className="size-4 shrink-0" />
            {item.text}
          </button>
        );
      })}
    </section>
  );
}
