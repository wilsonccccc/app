// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, expect, it, vi } from "vitest";
import { capture } from "@/analytics";
import { formRequests, resetInertia, setPageProps } from "@/test/inertia";
import type { PlanInfo } from "../types";
import { TrialOfferDialog } from "./trial-offer-dialog";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});
vi.mock("@/analytics", () => {
  return { capture: vi.fn() };
});
vi.mock("@/shared/hooks/use-timezones", () => {
  return {
    useTimezones: () => {
      return { detected: "Europe/Malta" };
    },
  };
});

const pro: PlanInfo = {
  key: "pro",
  label: "Pro",
  account_limit: 10,
  monthly_price_cents: 1900,
  monthly_post_limit: null,
  team_member_limit: null,
  trial_available: true,
};

beforeEach(() => {
  vi.clearAllMocks();
  resetInertia();
});

it("renders nothing for someone with no trial to start", () => {
  setPageProps({ trial_offer: null });

  render(<TrialOfferDialog />);

  expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
});

it("presents the trial as granted, acknowledged with one button, sent with the browser timezone", async () => {
  setPageProps({ trial_offer: { days: 7, plan: pro } });
  const user = userEvent.setup();

  render(<TrialOfferDialog />);

  const dialog = screen.getByRole("dialog", { name: "You've got a 7-day Pro trial" });

  expect(dialog).toHaveTextContent(
    "Everything in Pro is yours for the next 7 days. No credit card needed.",
  );
  expect(screen.getByText("10 social accounts")).toBeInTheDocument();
  expect(screen.getAllByRole("button")).toHaveLength(1);
  expect(capture).toHaveBeenCalledWith("trial_offer_viewed", { days: 7 });

  await user.click(screen.getByRole("button", { name: "Let's go" }));

  expect(formRequests).toEqual([
    { method: "post", url: "/paywall/trial", data: { timezone: "Europe/Malta" } },
  ]);
});

it("cannot be dismissed with Escape", async () => {
  setPageProps({ trial_offer: { days: 7, plan: pro } });
  const user = userEvent.setup();

  render(<TrialOfferDialog />);
  await user.keyboard("{Escape}");

  expect(screen.getByRole("dialog")).toBeInTheDocument();
});

it("shows why the trial could not start", () => {
  setPageProps({
    trial_offer: { days: 7, plan: pro },
    flash: { error: "We couldn't start your trial just now." },
  });

  render(<TrialOfferDialog />);

  expect(screen.getByText("We couldn't start your trial just now.")).toBeInTheDocument();
});
