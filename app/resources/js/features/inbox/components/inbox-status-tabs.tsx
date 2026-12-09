import { buttonVariants } from "@zilfu/ui/button";
import { CornerUpLeftIcon, EyeOffIcon, InboxIcon, type LucideIcon } from "lucide-react";
import { cn } from "@/shared/lib/utils";
import type { InboxTab } from "../types";

const TABS: { value: InboxTab; label: string; icon: LucideIcon; showCount: boolean }[] = [
  { value: "unanswered", label: "Needs reply", icon: CornerUpLeftIcon, showCount: true },
  { value: "open", label: "All open", icon: InboxIcon, showCount: true },
  // No count: this is a pile you are done with, not a workload. Its size is not
  // a number anyone acts on, and it only competed with the two that are.
  { value: "archived", label: "Ignored", icon: EyeOffIcon, showCount: false },
];

export function InboxStatusTabs({
  value,
  counts,
  onChange,
}: {
  value: InboxTab;
  counts: Record<string, number>;
  onChange: (tab: InboxTab) => void;
}) {
  return (
    <div
      role="tablist"
      aria-label="Conversation status"
      className="flex items-center gap-0.5 overflow-x-auto rounded-lg border bg-muted/30 p-0.5"
    >
      {TABS.map((tab) => {
        const active = value === tab.value;

        return (
          <button
            key={tab.value}
            type="button"
            role="tab"
            aria-selected={active}
            onClick={() => {
              return onChange(tab.value);
            }}
            aria-current={active ? "page" : undefined}
            // The shared rail makes these read as one tab set rather than a row
            // of dropdown-like actions. Selection stays colour-only, without
            // bringing back the persistent fill or underline. Same set as the
            // posts page's status tabs.
            className={cn(
              buttonVariants({ variant: "ghost", size: "sm" }),
              "group h-7 shrink-0 gap-2 rounded-md px-2.5 font-normal",
              active ? "text-primary" : "text-foreground",
            )}
          >
            <tab.icon
              className={cn(
                "size-3.5",
                !active && "text-muted-foreground group-hover:text-foreground",
              )}
            />
            {tab.label}
            {/* Where a tab counts at all it renders 0 too: a bare label on a
                counted tab reads as "unknown", not "zero". */}
            {tab.showCount && (
              <span
                className={cn(
                  "rounded-full px-1.5 text-xs font-medium tabular-nums transition-colors",
                  active
                    ? "bg-primary/10 text-primary dark:bg-primary/15"
                    : "bg-muted text-muted-foreground",
                )}
              >
                {counts[tab.value] ?? 0}
              </span>
            )}
          </button>
        );
      })}
    </div>
  );
}
