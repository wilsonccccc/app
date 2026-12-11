// @vitest-environment jsdom
import {
  CheckoutProvider,
  useCheckout,
  type CheckoutState,
} from "@stripe/react-stripe-js/checkout";
import { act, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import type { PropsWithChildren } from "react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { capture } from "@/analytics";
import { PlanPickerProvider, usePlanPicker } from "@/shared/hooks/use-plan-picker";
import { $fetch } from "@/shared/lib/api";
import { resetInertia, setPageProps } from "@/test/inertia";
import type { PlanInfo } from "../types";
import { PlanPickerDialog } from "./plan-picker-dialog";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});
vi.mock("@/analytics", () => {
  return { capture: vi.fn() };
});
vi.mock("@/shared/lib/api", () => {
  return { $fetch: vi.fn() };
});
vi.mock("@/shared/hooks/use-timezones", () => {
  return {
    useTimezones: () => {
      return { detected: "Europe/Malta" };
    },
  };
});
vi.mock("@stripe/stripe-js/pure", () => {
  return {
    loadStripe: vi.fn(() => {
      return Promise.resolve(null);
    }),
  };
});
vi.mock("@stripe/react-stripe-js/checkout", () => {
  return {
    CheckoutProvider: vi.fn(({ children }: PropsWithChildren) => {
      return children;
    }),
    PaymentElement: () => {
      return <div>Stripe payment fields</div>;
    },
    useCheckout: vi.fn(),
  };
});

const confirm = vi.fn();

const plan = (key: PlanInfo["key"], label: string, cents: number, accounts: number): PlanInfo => {
  return {
    key,
    label,
    account_limit: accounts,
    monthly_price_cents: cents,
    monthly_post_limit: null,
    team_member_limit: null,
    trial_available: key === "pro",
  };
};

const plans = [
  plan("pro", "Pro", 1900, 10),
  plan("business", "Business", 7900, 100),
  plan("scale", "Scale", 17900, 300),
];

function picker(overrides: Partial<{ required: boolean; trial_ended: boolean }> = {}) {
  return { required: true, trial_ended: false, plans, stripe_key: "pk_test_paywall", ...overrides };
}

function Opener({ plan: requested }: { plan?: PlanInfo["key"] }) {
  const { show } = usePlanPicker();

  return (
    <button
      type="button"
      onClick={() => {
        return show(requested);
      }}
    >
      Open picker
    </button>
  );
}

function renderPicker(opener?: { plan?: PlanInfo["key"] }) {
  return render(
    <PlanPickerProvider>
      {opener && <Opener plan={opener.plan} />}
      <PlanPickerDialog />
    </PlanPickerProvider>,
  );
}

function checkoutOptions() {
  return vi.mocked(CheckoutProvider).mock.calls.at(-1)![0].options;
}

beforeEach(() => {
  vi.clearAllMocks();
  resetInertia();
  vi.mocked(useCheckout).mockReturnValue({
    type: "success",
    checkout: { confirm, recurring: null } as unknown as Extract<
      CheckoutState,
      { type: "success" }
    >["checkout"],
  });
  confirm.mockResolvedValue({ type: "error", error: { message: "Your card was declined." } });
  vi.mocked($fetch).mockResolvedValue({ client_secret: "cs_test_secret" });
});

afterEach(() => {
  document.documentElement.classList.remove("dark");
});

it("renders nothing for someone with no plan to choose", () => {
  setPageProps({ plan_picker: null });
  renderPicker();

  expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
});

it("is forced on an owner with no plan, and cannot be dismissed", async () => {
  setPageProps({ plan_picker: picker() });
  const user = userEvent.setup();

  renderPicker();

  expect(screen.getByRole("dialog", { name: "Choose your plan" })).toBeInTheDocument();
  expect(screen.queryByRole("button", { name: "Close" })).not.toBeInTheDocument();

  await user.keyboard("{Escape}");
  expect(screen.getByRole("dialog")).toBeInTheDocument();
});

it("tells someone whose trial ran out that it ended", () => {
  setPageProps({ plan_picker: picker({ trial_ended: true }) });
  renderPicker();

  expect(screen.getByRole("dialog", { name: "Your free trial has ended" })).toBeInTheDocument();
  expect(capture).toHaveBeenCalledWith("paywall_viewed", {
    plan: "pro",
    trial_ended: true,
    required: true,
  });
});

it("opens for a trialist on request, preselected, and closes again", async () => {
  setPageProps({ plan_picker: picker({ required: false }) });
  const user = userEvent.setup();

  renderPicker({ plan: "business" });

  expect(screen.queryByRole("dialog")).not.toBeInTheDocument();

  await user.click(screen.getByRole("button", { name: "Open picker" }));

  expect(screen.getByRole("dialog", { name: "Upgrade your plan" })).toBeInTheDocument();
  expect(screen.getByRole("radio", { name: "Business" })).toBeChecked();
  expect(screen.getByText("100 social accounts")).toBeInTheDocument();

  await user.keyboard("{Escape}");
  expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
});

it("opens a checkout session for the chosen plan, with the browser timezone", async () => {
  setPageProps({ plan_picker: picker() });
  const user = userEvent.setup();

  renderPicker();

  await user.click(screen.getByRole("radio", { name: "Scale" }));

  expect(screen.getByRole("button", { name: "Subscribe for $179/month" })).toBeEnabled();
  await expect(checkoutOptions().fetchClientSecret()).resolves.toBe("cs_test_secret");
  expect($fetch).toHaveBeenCalledWith("/paywall/session", {
    method: "POST",
    body: { plan: "scale", timezone: "Europe/Malta" },
  });
});

it("shows payment failures and lets the user retry", async () => {
  setPageProps({ plan_picker: picker() });
  const user = userEvent.setup();

  renderPicker();

  await user.click(screen.getByRole("button", { name: "Subscribe for $19/month" }));

  expect(confirm).toHaveBeenCalledOnce();
  expect(screen.getByRole("alert")).toHaveTextContent("Your card was declined.");
  expect(capture).toHaveBeenCalledWith("paywall_payment_submitted", { plan: "pro" });

  confirm.mockResolvedValue({ type: "success" });
  await user.click(screen.getByRole("button", { name: "Subscribe for $19/month" }));
  expect(screen.getByRole("button", { name: "Processing…" })).toBeDisabled();
});

it("passes readable session errors through to Stripe", async () => {
  vi.mocked($fetch).mockRejectedValue({ data: { message: "Please choose another plan." } });
  setPageProps({ plan_picker: picker() });
  renderPicker();

  await expect(checkoutOptions().fetchClientSecret()).rejects.toThrow(
    "Please choose another plan.",
  );
});

it("keeps Stripe's appearance in sync with the app theme", async () => {
  setPageProps({ plan_picker: picker() });
  renderPicker();
  expect(checkoutOptions().elementsOptions?.appearance?.theme).toBe("stripe");

  await act(async () => {
    document.documentElement.classList.add("dark");
  });

  await waitFor(() => {
    return expect(checkoutOptions().elementsOptions?.appearance?.theme).toBe("night");
  });
});
