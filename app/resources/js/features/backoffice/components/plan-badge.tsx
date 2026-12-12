import { Badge } from "@zilfu/ui/badge";
import { subscriptionStatusBadge } from "../domain/subscription-status";
import type { BackofficeOrganizationQuota } from "../types";

/**
 * The plan, and beside it the subscription status when it is anything but
 * plainly active: a trial, a failed payment, a cancellation.
 */
export function PlanBadge({
  plan,
}: {
  plan: Pick<BackofficeOrganizationQuota, "plan_label" | "is_gifted" | "subscription_status">;
}) {
  const status = subscriptionStatusBadge(plan.subscription_status);

  return (
    <>
      <Badge variant={plan.is_gifted ? "secondary" : "outline"} className="font-normal">
        {plan.is_gifted ? "Gifted" : plan.plan_label}
      </Badge>
      {status && (
        <Badge
          variant="secondary"
          className={
            status.tone === "destructive"
              ? "border-transparent bg-destructive/10 font-normal text-destructive"
              : "font-normal"
          }
        >
          {status.label}
        </Badge>
      )}
    </>
  );
}
