import { buttonVariants } from "@zilfu/ui/button";
import type { LucideIcon } from "lucide-react";
import { cn } from "@/shared/lib/utils";

export type TabRailItem<T extends string> = {
  value: T;
  label: string;
  icon: LucideIcon;
  /** Shown as a pill after the label. */
  count?: number;
  /** Marks a tab holding something in the attention list. */
  alert?: boolean;
};

/** The /posts status rail: one bordered track, selection by colour only. */
export function TabRail<T extends string>({
  items,
  value,
  onChange,
  label,
}: {
  items: TabRailItem<T>[];
  value: T;
  onChange: (value: T) => void;
  label: string;
}) {
  return (
    <div
      role="tablist"
      aria-label={label}
      className="flex w-fit max-w-full items-center gap-0.5 overflow-x-auto rounded-lg border bg-muted/30 p-0.5"
    >
      {items.map((tab) => {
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
            {tab.count !== undefined && (
              <span
                className={cn(
                  "rounded-full px-1.5 text-xs font-medium tabular-nums transition-colors",
                  active
                    ? "bg-primary/10 text-primary dark:bg-primary/15"
                    : "bg-muted text-muted-foreground",
                )}
              >
                {tab.count}
              </span>
            )}
            {tab.alert && (
              <span aria-label="Needs attention" className="size-1.5 rounded-full bg-destructive" />
            )}
          </button>
        );
      })}
    </div>
  );
}
