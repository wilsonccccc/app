import { describe, expect, it } from "vitest";
import type { PlanInfo } from "../types";
import { labelOf, paywallSummary } from "./plans";

const plans: PlanInfo[] = [
  {
    key: "pro",
    label: "Pro",
    account_limit: 10,
    monthly_price_cents: 1900,
    monthly_post_limit: null,
    team_member_limit: null,
    trial_available: true,
  },
];

describe("labelOf", () => {
  it("names a catalog plan by its label", () => {
    expect(labelOf(plans, "pro")).toBe("Pro");
  });

  it("names the absence of a plan, which the catalog never lists", () => {
    expect(labelOf(plans, "none")).toBe("No plan");
  });
});

describe("paywallSummary", () => {
  const business: PlanInfo = {
    ...plans[0],
    key: "business",
    label: "Business",
    monthly_price_cents: 7900,
  };

  it("asks for the monthly price, since checkout never carries a trial", () => {
    expect(paywallSummary(business)).toEqual({
      note: "Business is $79/month, billed monthly. Cancel anytime from Billing.",
      action: "Subscribe for $79/month",
    });
    expect(paywallSummary(plans[0]).action).toBe("Subscribe for $19/month");
  });
});
