import { Button } from "@zilfu/ui/button";
import { CheckIcon } from "lucide-react";
import { cn } from "@/shared/lib/utils";
import { formatPrice, PLAN_TAGLINES, planFeatures } from "../domain/plans";
import type { PlanInfo } from "../types";

export function PlanCard({
  plan,
  isCurrent,
  isPopular,
  hasSubscription,
  loading,
  onSubscribe,
  onSwap,
}: {
  plan: PlanInfo;
  isCurrent: boolean;
  isPopular: boolean;
  hasSubscription: boolean;
  loading: string | null;
  onSubscribe: () => void;
  onSwap: () => void;
}) {
  const checkoutLoading = loading === `checkout:${plan.key}`;
  const swapLoading = loading === `swap:${plan.key}`;
  const highlightPopular = isPopular && !isCurrent && !hasSubscription;

  let button: React.ReactNode;

  if (isCurrent) {
    button = (
      <Button variant="outline" disabled className="w-full">
        Current plan
      </Button>
    );
  } else if (hasSubscription) {
    button = (
      <Button className="w-full" onClick={onSwap} disabled={swapLoading || loading !== null}>
        {swapLoading ? "Switching..." : "Switch to this plan"}
      </Button>
    );
  } else {
    button = (
      <Button
        className="w-full"
        onClick={onSubscribe}
        disabled={checkoutLoading || loading !== null}
      >
        {checkoutLoading ? "Redirecting..." : "Subscribe"}
      </Button>
    );
  }

  const features = planFeatures(plan);

  return (
    <div
      className={cn(
        "relative flex flex-col rounded-xl border-2 bg-card p-6 transition-shadow",
        isCurrent && "border-primary shadow-sm",
        highlightPopular && "border-foreground/30 shadow-sm",
      )}
    >
      {highlightPopular && (
        <span className="absolute top-0 left-1/2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-foreground px-3 py-1 text-[10px] font-semibold tracking-wide whitespace-nowrap text-background uppercase">
          Most popular
        </span>
      )}

      <div className="flex flex-col gap-1.5">
        <h3 className="text-lg font-semibold">{plan.label}</h3>
        <p className="min-h-[3em] text-sm text-muted-foreground">{PLAN_TAGLINES[plan.key]}</p>
      </div>

      <div className="mt-5 flex items-baseline gap-1.5">
        <span className="text-4xl font-bold tracking-tight tabular-nums">
          {formatPrice(plan.monthly_price_cents)}
        </span>
        <span className="text-xs text-muted-foreground">/ month</span>
      </div>

      <ul className="mt-6 flex flex-1 flex-col gap-2.5 text-sm">
        {features.map((feature) => {
          return (
            <li key={feature} className="flex items-start gap-2">
              <CheckIcon className="mt-0.5 size-4 shrink-0 text-primary" />
              <span className="text-foreground/90">{feature}</span>
            </li>
          );
        })}
      </ul>

      <div className="mt-6">{button}</div>
    </div>
  );
}
