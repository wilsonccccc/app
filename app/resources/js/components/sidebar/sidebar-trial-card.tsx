import { Button } from "@zilfu/ui/button";
import { usePlanPicker } from "@/shared/hooks/use-plan-picker";
import { useTrialCountdown } from "@/shared/hooks/use-trial-countdown";

/**
 * The trial's countdown, as one compact row above the sidebar footer: the
 * count and a small button that opens the plan picker, where picking a plan
 * and paying starts it on the spot.
 *
 * Kept to a single row with a solid hairline rather than the dashed empty-state
 * card: it shares the column with the accounts list, whose own empty card is
 * dashed and large, and two of those stacked read as competing panels. Shown
 * to the owner only, until a card is on file.
 */
export function SidebarTrialCard() {
  const trial = useTrialCountdown();
  const { show } = usePlanPicker();

  if (!trial) {
    return null;
  }

  const lastDay = trial.days === 1;

  return (
    <div className="ml-2 flex items-center gap-3 rounded-lg border border-sidebar-border bg-sidebar-accent/40 py-2 pr-2 pl-3">
      <p className="min-w-0 flex-1 text-xs font-medium text-sidebar-foreground">
        {lastDay ? "Trial ends today" : `Trial ends in ${trial.days} days`}
      </p>
      <Button
        size="xs"
        className="shrink-0"
        onClick={() => {
          return show();
        }}
      >
        Upgrade
      </Button>
    </div>
  );
}
