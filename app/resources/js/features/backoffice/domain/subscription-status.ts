/** A Stripe subscription status worth showing beside the plan. */
export type SubscriptionStatusBadge = {
  label: string;
  tone: "neutral" | "destructive";
};

const BADGES: Record<string, SubscriptionStatusBadge> = {
  trialing: { label: "Trial", tone: "neutral" },
  past_due: { label: "Past due", tone: "destructive" },
  unpaid: { label: "Unpaid", tone: "destructive" },
  incomplete: { label: "Incomplete", tone: "destructive" },
  incomplete_expired: { label: "Incomplete expired", tone: "destructive" },
  paused: { label: "Paused", tone: "neutral" },
  canceled: { label: "Cancelled", tone: "neutral" },
};

/**
 * Null for `active` and for no subscription: the plan alone says enough, and a
 * badge on every paying row would bury the ones that need a look.
 */
export function subscriptionStatusBadge(status: string | null): SubscriptionStatusBadge | null {
  if (!status || status === "active") {
    return null;
  }

  // A status Stripe adds later still shows, in its own words.
  return (
    BADGES[status] ?? {
      label: status.charAt(0).toUpperCase() + status.slice(1).replace(/_/g, " "),
      tone: "neutral",
    }
  );
}
