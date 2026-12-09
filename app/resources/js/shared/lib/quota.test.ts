import { describe, expect, it } from "vitest";
import type { Quota } from "@/shared/types";
import { hasReachedLimit, isAtAccountCapacity, quotaFillPercent } from "./quota";

const quota = (overrides: Partial<Quota> = {}): Quota => {
  return {
    subscribed: true,
    is_gifted: false,
    plan: "pro",
    plan_label: "Pro",
    accounts_used: 0,
    max_connectable_accounts: 3,
    posts_used_this_month: 0,
    monthly_post_limit: null,
    on_trial: false,
    trial_ends_at: null,
    has_payment_method: false,
    past_due: false,
    ...overrides,
  };
};

describe("hasReachedLimit", () => {
  it("is false below the limit", () => {
    expect(hasReachedLimit(2, 3)).toBe(false);
  });

  it("is true at the limit", () => {
    expect(hasReachedLimit(3, 3)).toBe(true);
  });

  it("is true over the limit", () => {
    expect(hasReachedLimit(5, 3)).toBe(true);
  });

  it("is false when the limit is null (unlimited)", () => {
    expect(hasReachedLimit(100, null)).toBe(false);
  });

  it("is true at a zero limit", () => {
    expect(hasReachedLimit(0, 0)).toBe(true);
  });
});

describe("isAtAccountCapacity", () => {
  it("is false when quota is missing", () => {
    expect(isAtAccountCapacity(null)).toBe(false);
  });

  it("is false below capacity", () => {
    expect(isAtAccountCapacity(quota({ accounts_used: 2, max_connectable_accounts: 3 }))).toBe(
      false,
    );
  });

  it("is true at capacity", () => {
    expect(isAtAccountCapacity(quota({ accounts_used: 3, max_connectable_accounts: 3 }))).toBe(
      true,
    );
  });

  it("is true over capacity", () => {
    expect(isAtAccountCapacity(quota({ accounts_used: 4, max_connectable_accounts: 3 }))).toBe(
      true,
    );
  });

  it("is false when the plan is unlimited", () => {
    expect(isAtAccountCapacity(quota({ accounts_used: 50, max_connectable_accounts: null }))).toBe(
      false,
    );
  });

  it("is false for gifted spaces even at capacity", () => {
    expect(
      isAtAccountCapacity(
        quota({ is_gifted: true, accounts_used: 3, max_connectable_accounts: 3 }),
      ),
    ).toBe(false);
  });
});

describe("quotaFillPercent", () => {
  it("is the used share of the limit, rounded", () => {
    expect(quotaFillPercent(1, 3)).toBe(33);
  });

  it("is empty at zero usage", () => {
    expect(quotaFillPercent(0, 20)).toBe(0);
  });

  it("is full at the limit", () => {
    expect(quotaFillPercent(20, 20)).toBe(100);
  });

  it("clamps over the limit", () => {
    expect(quotaFillPercent(50, 20)).toBe(100);
  });

  it("is empty when the plan is unlimited", () => {
    expect(quotaFillPercent(500, null)).toBe(0);
  });

  it("reads full at a zero limit rather than dividing by it", () => {
    expect(quotaFillPercent(1, 0)).toBe(100);
  });
});
