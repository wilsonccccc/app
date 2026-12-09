import { formatDate } from "@/shared/lib/dates";
import { hasReachedLimit } from "@/shared/lib/quota";
import type { BackofficeBilling } from "../types";
import { DetailSection } from "./detail-section";
import { FactList } from "./fact-list";
import { UserStatCard } from "./user-stat-card";

/** `17 / 20`, or `17 / ∞` where the plan doesn't cap. */
function usage(used: number, limit: number | null): string {
  return `${used} / ${limit ?? "∞"}`;
}

function capitalize(value: string): string {
  return value.charAt(0).toUpperCase() + value.slice(1).replace(/_/g, " ");
}

/**
 * The plan, what it allows and what has been spent, and the Stripe lifecycle
 * behind it. Both pools belong to the plan holder and count across every space
 * they own; a post costs one per account it targets.
 */
export function BillingPanel({ billing }: { billing: BackofficeBilling }) {
  const postsFull =
    !billing.is_gifted &&
    hasReachedLimit(billing.posts_used_this_month, billing.monthly_post_limit);

  const accountsFull =
    !billing.is_gifted && hasReachedLimit(billing.accounts_used, billing.max_connectable_accounts);

  return (
    <>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <UserStatCard label="Plan" value={billing.is_gifted ? "Gifted" : billing.plan_label} />
        <UserStatCard
          label="Posts this month"
          value={usage(billing.posts_used_this_month, billing.monthly_post_limit)}
          tone={postsFull ? "destructive" : "default"}
        />
        <UserStatCard
          label="Social accounts"
          value={usage(billing.accounts_used, billing.max_connectable_accounts)}
          tone={accountsFull ? "destructive" : "default"}
        />
      </div>

      <DetailSection title="Subscription">
        <div className="grid gap-x-6 sm:grid-cols-2">
          <FactList
            facts={[
              {
                label: "Stripe status",
                value: billing.subscription_status
                  ? capitalize(billing.subscription_status)
                  : "No subscription",
              },
              { label: "Customer since", value: formatDate(billing.customer_since) },
              {
                label: "Payment method",
                value: billing.payment_method
                  ? `${capitalize(billing.payment_method.brand)} •••• ${billing.payment_method.last_four ?? "????"}`
                  : "None on file",
              },
              { label: "Gifted", value: billing.is_gifted ? "Yes, caps lifted" : "No" },
            ]}
          />
          <FactList
            facts={[
              { label: "Trial started", value: formatDate(billing.trial_started_at) },
              {
                label: "Trial ends",
                value: billing.on_trial ? formatDate(billing.trial_ends_at) : "Not on trial",
              },
              {
                label: "Cancels on",
                value: billing.cancels_at ? formatDate(billing.cancels_at) : "Not cancelled",
              },
              {
                label: "Legacy Free plan",
                value: billing.legacy_free_plan_at
                  ? `Since ${formatDate(billing.legacy_free_plan_at)}`
                  : "No",
              },
            ]}
          />
        </div>
      </DetailSection>
    </>
  );
}
