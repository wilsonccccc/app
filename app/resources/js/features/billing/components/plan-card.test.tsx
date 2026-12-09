// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import type { PlanInfo } from "../types";
import { PlanCard } from "./plan-card";

function renderPlan(plan: PlanInfo) {
  render(
    <PlanCard
      plan={plan}
      isCurrent={false}
      isPopular={false}
      hasSubscription={false}
      loading={null}
      onSubscribe={vi.fn()}
      onSwap={vi.fn()}
    />,
  );
}

it("shows the concise Free team limit", () => {
  renderPlan({
    key: "free",
    label: "Free",
    account_limit: 2,
    monthly_price_cents: 0,
    monthly_post_limit: 15,
    team_member_limit: 1,
    trial_available: false,
  });

  expect(screen.getByText("1 user")).toBeInTheDocument();
  expect(screen.queryByText("1 user (owner only)")).not.toBeInTheDocument();
});

it("shows priority support on Pro", () => {
  renderPlan({
    key: "pro",
    label: "Pro",
    account_limit: 10,
    monthly_price_cents: 1900,
    monthly_post_limit: null,
    team_member_limit: null,
    trial_available: true,
  });

  expect(screen.getByText("Priority support")).toBeInTheDocument();
  expect(screen.queryByText("Email support")).not.toBeInTheDocument();
});

it("subscribes directly on every paid plan, with no checkout trial", () => {
  const pro: PlanInfo = {
    key: "pro",
    label: "Pro",
    account_limit: 10,
    monthly_price_cents: 1900,
    monthly_post_limit: null,
    team_member_limit: null,
    trial_available: true,
  };

  renderPlan(pro);
  renderPlan({ ...pro, key: "business", label: "Business", trial_available: false });
  renderPlan({ ...pro, key: "scale", label: "Scale", trial_available: false });

  expect(screen.getAllByRole("button", { name: "Subscribe" })).toHaveLength(3);
  expect(screen.queryByRole("button", { name: /trial/i })).not.toBeInTheDocument();
});
