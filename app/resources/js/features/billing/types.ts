import type { CurrentPlanKey, PlanInfo } from "@/shared/types";

export type { PlanInfo } from "@/shared/types";

export type SubscriptionInfo = {
  subscribed: boolean;
  is_gifted: boolean;
  plan: CurrentPlanKey;
  plans: PlanInfo[];
  ends_at: string | null;
  on_grace_period: boolean;
  accounts_used: number;
  max_connectable_accounts: number | null;
  posts_used_this_month: number;
  monthly_post_limit: number | null;
  on_trial: boolean;
  trial_ends_at: string | null;
  /** A card on file: a trial with one converts by itself when it ends. */
  has_payment_method: boolean;
  /**
   * Stripe is retrying a failed charge. Not the opposite of `subscribed`: the app
   * keeps past-due customers on their plan for the whole retry window, so both
   * flags are true at once.
   */
  past_due: boolean;
};
