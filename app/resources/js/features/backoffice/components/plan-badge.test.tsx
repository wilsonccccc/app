// @vitest-environment jsdom

import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, expect, it } from "vitest";
import { PlanBadge } from "./plan-badge";

afterEach(cleanup);

it("shows the plan alone for an active subscription", () => {
  render(
    <PlanBadge plan={{ plan_label: "Pro", is_gifted: false, subscription_status: "active" }} />,
  );

  expect(screen.getByText("Pro")).toBeTruthy();
  expect(screen.queryByText("Trial")).toBeNull();
});

it("shows the trial beside the plan", () => {
  render(
    <PlanBadge plan={{ plan_label: "Pro", is_gifted: false, subscription_status: "trialing" }} />,
  );

  expect(screen.getByText("Pro")).toBeTruthy();
  expect(screen.getByText("Trial")).toBeTruthy();
});

it("shows a failed payment beside a gifted plan", () => {
  render(
    <PlanBadge
      plan={{ plan_label: "No plan", is_gifted: true, subscription_status: "past_due" }}
    />,
  );

  expect(screen.getByText("Gifted")).toBeTruthy();
  expect(screen.getByText("Past due")).toBeTruthy();
});
