import { buttonVariants } from "@zilfu/ui/button";
import { ClockIcon, FilePenIcon, type LucideIcon, SendIcon, TriangleAlertIcon } from "lucide-react";
import { cn } from "@/shared/lib/utils";
import type { StatusTab } from "../types";

const STATUS_TABS: { value: StatusTab; label: string; icon: LucideIcon }[] = [
  { value: "errors", label: "Errors", icon: TriangleAlertIcon },
  { value: "queue", label: "Queue", icon: ClockIcon },
  { value: "drafts", label: "Drafts", icon: FilePenIcon },
  { value: "sent", label: "Published", icon: SendIcon },
];

export function PostsStatusTabs({
  value,
  counts,
  onChange,
}: {
  value: StatusTab;
  counts: Record<StatusTab, number>;
  onChange: (tab: StatusTab) => void;
}) {
  return (
    <div
      role="tablist"
      aria-label="Post status"
      className="flex items-center gap-0.5 overflow-x-auto rounded-lg border bg-muted/30 p-0.5"
    >
      {STATUS_TABS.map((tab) => {
        const active = value === tab.value;
        const count = counts[tab.value];
        const isErrors = tab.value === "errors";

        // The Errors tab only exists while there is something to fix; keep it
        // visible when active so clearing the last error doesn't strand the view.
        if (isErrors && count === 0 && !active) {
          return null;
        }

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
            // bringing back the persistent fill or underline.
            className={cn(
              buttonVariants({ variant: "ghost", size: "sm" }),
              "group h-7 shrink-0 gap-2 rounded-md px-2.5 font-normal",
              active ? "text-primary" : "text-foreground",
              isErrors && "text-destructive hover:text-destructive",
            )}
          >
            <tab.icon
              className={cn(
                "size-3.5",
                !active && !isErrors && "text-muted-foreground group-hover:text-foreground",
              )}
            />
            {tab.label}
            <span
              className={cn(
                "rounded-full px-1.5 text-xs font-medium tabular-nums transition-colors",
                active
                  ? "bg-primary/10 text-primary dark:bg-primary/15"
                  : "bg-muted text-muted-foreground",
                isErrors && "bg-destructive/10 text-destructive",
              )}
            >
              {count}
            </span>
          </button>
        );
      })}
    </div>
  );
}
