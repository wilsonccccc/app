// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { trialDaysLeft } from "@/shared/hooks/use-trial-countdown";
import { resetInertia, setPageProps } from "@/test/inertia";
import { SidebarTrialCard } from "./sidebar-trial-card";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

afterEach(resetInertia);

function renderFor({
  isOwner = true,
  onTrial = true,
  hasPaymentMethod = false,
  trialEndsAt = new Date(Date.now() + 6.5 * 86_400_000).toISOString() as string | null,
} = {}) {
  setPageProps({
    auth: {
      user: { id: 1, name: "Ada", email: "ada@example.com" },
      spaces: [{ id: 1, name: "Space", is_owner: isOwner, permissions: [] }],
    },
    current_space_id: 1,
    quota: {
      plan_label: "Pro",
      on_trial: onTrial,
      trial_ends_at: trialEndsAt,
      has_payment_method: hasPaymentMethod,
    },
  });

  return render(<SidebarTrialCard />);
}

it("counts down the owner's trial, with the way to upgrade", () => {
  renderFor();

  expect(screen.getByText("Trial ends in 7 days")).toBeInTheDocument();
  expect(screen.getByRole("button", { name: "Upgrade" })).toBeInTheDocument();
});

it.each([
  ["a member", { isOwner: false }],
  ["a trial with a card on file", { hasPaymentMethod: true }],
  ["a cancelled trial", { trialEndsAt: null }],
  ["no trial", { onTrial: false, trialEndsAt: null }],
])("says nothing for %s", (_, props) => {
  renderFor(props);

  expect(screen.queryByText(/Trial ends/)).not.toBeInTheDocument();
});

it("rounds the trial's last hours up to a day", () => {
  const now = Date.parse("2026-11-25T12:00:00Z");

  expect(trialDaysLeft("2026-11-25T15:00:00Z", now)).toBe(1);
  expect(trialDaysLeft("2026-12-02T12:00:00Z", now)).toBe(7);
});
