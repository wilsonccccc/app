import { describe, expect, it } from "vitest";
import type { BackofficeBilling, BackofficePostTotals } from "../types";
import { describeDeletion } from "../use-cases/use-delete-user";
import { organizationAttention } from "./attention";

const NOW = Date.parse("2026-11-23T12:00:00Z");

const billing: BackofficeBilling = {
  plan: "pro",
  plan_label: "Pro",
  is_gifted: false,
  subscribed: true,
  subscription_status: "active",
  accounts_used: 1,
  max_connectable_accounts: 10,
  posts_used_this_month: 1,
  monthly_post_limit: null,
  on_trial: false,
  trial_started_at: null,
  trial_ends_at: null,
  cancels_at: null,
  customer_since: null,
  payment_method: null,
  legacy_free_plan_at: null,
};

const stats: BackofficePostTotals = {
  created: 0,
  imported: 0,
  scheduled: 0,
  published_last_30_days: 0,
  failed_last_30_days: 0,
  last_published_at: null,
};

const quiet = { billing, stats, accounts: [], members: [], invitations: [] };

describe("organizationAttention", () => {
  it("is empty when nothing is wrong", () => {
    expect(organizationAttention(quiet, NOW)).toEqual([]);
  });

  it("points each problem at the tab that shows it", () => {
    const items = organizationAttention(
      {
        ...quiet,
        billing: { ...billing, subscription_status: "past_due", accounts_used: 10 },
        stats: { ...stats, failed_last_30_days: 2 },
      },
      NOW,
    );

    expect(items).toEqual([
      {
        tone: "destructive",
        text: "Payment is past due; Stripe is retrying the charge.",
        tab: "billing",
      },
      { tone: "warning", text: "Social account limit reached.", tab: "billing" },
      { tone: "destructive", text: "2 posts failed to publish in the last 30 days.", tab: "posts" },
    ]);
  });

  it("never flags caps for a gifted plan", () => {
    const items = organizationAttention(
      { ...quiet, billing: { ...billing, is_gifted: true, accounts_used: 99 } },
      NOW,
    );

    expect(items).toEqual([]);
  });

  it("warns about a trial ending within three days only", () => {
    const soon = { ...billing, on_trial: true, trial_ends_at: "2026-11-25T00:00:00Z" };
    const later = { ...billing, on_trial: true, trial_ends_at: "2026-12-10T00:00:00Z" };

    expect(organizationAttention({ ...quiet, billing: soon }, NOW)).toHaveLength(1);
    expect(organizationAttention({ ...quiet, billing: later }, NOW)).toEqual([]);
  });
});

describe("describeDeletion", () => {
  it("names posts elsewhere and members who lose access", () => {
    expect(
      describeDeletion({
        posts: 5,
        posts_in_other_organizations: 2,
        organizations: 1,
        members_losing_access: 3,
        spaces: 2,
        accounts: 4,
      }),
    ).toBe(
      "Permanently deletes 5 posts they wrote (2 in other people's organizations), and 1 organization with 2 spaces and 4 accounts. 3 members will lose access. Their own accounts stay.",
    );
  });
});
