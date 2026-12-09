import { hasReachedLimit } from "@/shared/lib/quota";
import type {
  BackofficeAccountRow,
  BackofficeBilling,
  BackofficeInvitation,
  BackofficeMembership,
  BackofficeOrganizationMember,
  BackofficePostTotals,
  BackofficeUserDetail,
} from "../types";

/** Something on a detail page an admin should look at, and the tab that shows it. */
export type AttentionItem = {
  tone: "destructive" | "warning";
  text: string;
  tab: string;
};

const DAY_MS = 86_400_000;

function plural(count: number, one: string, many = `${one}s`): string {
  return `${count} ${count === 1 ? one : many}`;
}

function billingAttention(billing: BackofficeBilling, now: number): AttentionItem[] {
  const items: AttentionItem[] = [];
  const status = billing.subscription_status;

  if (status === "past_due") {
    items.push({
      tone: "destructive",
      text: "Payment is past due; Stripe is retrying the charge.",
      tab: "billing",
    });
  } else if (status === "unpaid" || status === "incomplete" || status === "incomplete_expired") {
    items.push({
      tone: "destructive",
      text: `Subscription is ${status.replace("_", " ")}.`,
      tab: "billing",
    });
  }

  if (billing.cancels_at && Date.parse(billing.cancels_at) > now) {
    items.push({
      tone: "warning",
      text: "Subscription is cancelled and will end.",
      tab: "billing",
    });
  }

  if (
    billing.on_trial &&
    billing.trial_ends_at &&
    Date.parse(billing.trial_ends_at) - now < 3 * DAY_MS
  ) {
    items.push({ tone: "warning", text: "Trial ends within 3 days.", tab: "billing" });
  }

  if (
    !billing.is_gifted &&
    hasReachedLimit(billing.posts_used_this_month, billing.monthly_post_limit)
  ) {
    items.push({ tone: "destructive", text: "Monthly post limit reached.", tab: "billing" });
  }

  if (
    !billing.is_gifted &&
    hasReachedLimit(billing.accounts_used, billing.max_connectable_accounts)
  ) {
    items.push({ tone: "warning", text: "Social account limit reached.", tab: "billing" });
  }

  return items;
}

function postAttention(stats: BackofficePostTotals): AttentionItem[] {
  return stats.failed_last_30_days > 0
    ? [
        {
          tone: "destructive",
          text: `${plural(stats.failed_last_30_days, "post")} failed to publish in the last 30 days.`,
          tab: "posts",
        },
      ]
    : [];
}

function accountAttention(accounts: BackofficeAccountRow[], tab: string): AttentionItem[] {
  const items: AttentionItem[] = [];

  const disconnected = accounts.filter((a) => {
    return a.status === "disconnected";
  }).length;

  const parked = accounts.filter((a) => {
    return a.status === "parked";
  }).length;

  if (disconnected > 0) {
    items.push({
      tone: "destructive",
      text: `${plural(disconnected, "account")} disconnected.`,
      tab,
    });
  }

  if (parked > 0) {
    items.push({
      tone: "warning",
      text: `${plural(parked, "account")} parked over the plan limit.`,
      tab,
    });
  }

  return items;
}

export function organizationAttention(
  data: {
    billing: BackofficeBilling;
    stats: BackofficePostTotals;
    accounts: BackofficeAccountRow[];
    members: BackofficeOrganizationMember[];
    invitations: BackofficeInvitation[];
  },
  now = Date.now(),
): AttentionItem[] {
  const suspended = data.members.filter((m) => {
    return m.suspended_at !== null;
  }).length;

  const expired = data.invitations.filter((i) => {
    return i.expired;
  }).length;

  return [
    ...billingAttention(data.billing, now),
    ...postAttention(data.stats),
    ...accountAttention(data.accounts, "overview"),
    ...(suspended > 0
      ? [
          {
            tone: "warning" as const,
            text: `${plural(suspended, "member")} suspended by the plan.`,
            tab: "overview",
          },
        ]
      : []),
    ...(expired > 0
      ? [
          {
            tone: "warning" as const,
            text: `${plural(expired, "invitation")} expired unaccepted.`,
            tab: "overview",
          },
        ]
      : []),
  ];
}

export function userAttention(
  data: {
    user: BackofficeUserDetail;
    billing: BackofficeBilling;
    stats: BackofficePostTotals;
    accounts: BackofficeAccountRow[];
    memberships: BackofficeMembership[];
    ownedOrganizations: number;
  },
  now = Date.now(),
): AttentionItem[] {
  const suspended = data.memberships.filter((m) => {
    return m.suspended_at !== null;
  }).length;

  return [
    ...(data.ownedOrganizations === 0 && data.memberships.length === 0
      ? [
          {
            tone: "warning" as const,
            text: "Owns no organization and belongs to none.",
            tab: "overview",
          },
        ]
      : []),
    ...(data.user.auth_method === "email" && !data.user.email_verified_at
      ? [{ tone: "warning" as const, text: "Email address not verified.", tab: "account" }]
      : []),
    ...billingAttention(data.billing, now),
    ...postAttention(data.stats),
    ...accountAttention(data.accounts, "overview"),
    ...(suspended > 0
      ? [
          {
            tone: "warning" as const,
            text: `${plural(suspended, "membership")} suspended by the owner's plan.`,
            tab: "overview",
          },
        ]
      : []),
  ];
}
