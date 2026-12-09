import { buttonVariants } from "@zilfu/ui/button";
import { CheckCircle2Icon, Clock3Icon, RotateCcwIcon, type LucideIcon } from "lucide-react";
import { cn } from "@/shared/lib/utils";
import type { ApprovalTab } from "../types";

const TABS: { value: ApprovalTab; label: string; icon: LucideIcon }[] = [
  { value: "waiting", label: "Waiting", icon: Clock3Icon },
  { value: "changes_requested", label: "Sent back", icon: RotateCcwIcon },
  { value: "approved", label: "Approved", icon: CheckCircle2Icon },
];

export function ApprovalStatusTabs({
  value,
  counts,
  onChange,
}: {
  value: ApprovalTab;
  counts: Record<ApprovalTab, number>;
  onChange: (tab: ApprovalTab) => void;
}) {
  return (
    <div
      role="tablist"
      aria-label="Approval status"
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
            aria-current={active ? "page" : undefined}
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
            <span
              className={cn(
                "rounded-full px-1.5 text-xs font-medium tabular-nums",
                active
                  ? "bg-primary/10 text-primary dark:bg-primary/15"
                  : "bg-muted text-muted-foreground",
              )}
            >
              {counts[tab.value] ?? 0}
            </span>
          </button>
        );
      })}
    </div>
  );
}
