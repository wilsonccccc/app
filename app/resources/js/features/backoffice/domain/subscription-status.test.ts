import { describe, expect, it } from "vitest";
import { subscriptionStatusBadge } from "./subscription-status";

describe("subscriptionStatusBadge", () => {
  it("shows nothing for an active subscription or none at all", () => {
    expect(subscriptionStatusBadge("active")).toBeNull();
    expect(subscriptionStatusBadge(null)).toBeNull();
  });

  it("marks a trial", () => {
    expect(subscriptionStatusBadge("trialing")).toEqual({ label: "Trial", tone: "neutral" });
  });

  it("flags payment trouble as destructive", () => {
    expect(subscriptionStatusBadge("past_due")).toEqual({
      label: "Past due",
      tone: "destructive",
    });
    expect(subscriptionStatusBadge("unpaid")?.tone).toBe("destructive");
    expect(subscriptionStatusBadge("incomplete")?.tone).toBe("destructive");
    expect(subscriptionStatusBadge("incomplete_expired")?.tone).toBe("destructive");
  });

  it("spells out a status it has no label for", () => {
    expect(subscriptionStatusBadge("some_new_state")).toEqual({
      label: "Some new state",
      tone: "neutral",
    });
  });
});
