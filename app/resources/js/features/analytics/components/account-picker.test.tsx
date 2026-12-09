// @vitest-environment jsdom

import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { Account } from "@/shared/types";
import { resetInertia, router } from "@/test/inertia";
import { ANALYTICS_RELOAD_PROPS } from "../domain/format";
import { AccountPicker } from "./account-picker";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const accounts: Account[] = [
  {
    id: 7,
    social: "threads",
    display_name: "Cable Club",
    handler: "cableclub",
    avatar: null,
    is_active: true,
    quota_parked_at: null,
    disconnected_at: null,
  },
  {
    id: 8,
    social: "tiktok",
    display_name: "Studio North",
    handler: "northstudio",
    avatar: null,
    is_active: true,
    quota_parked_at: null,
    disconnected_at: null,
  },
  {
    id: 9,
    social: "instagram",
    display_name: "Field Notes",
    handler: "fieldnotes",
    avatar: null,
    is_active: true,
    quota_parked_at: null,
    disconnected_at: null,
  },
];

afterEach(() => {
  resetInertia();
});

describe("AccountPicker", () => {
  it("filters accounts by name, handle, or platform inside a capped list", async () => {
    const user = userEvent.setup();

    render(<AccountPicker accounts={accounts} accountId={7} />);

    await user.click(screen.getByRole("combobox", { name: "Account" }));

    const list = document.querySelector<HTMLElement>('[data-slot="command-list"]');

    expect(list).toHaveClass("max-h-64");

    const search = screen.getByPlaceholderText("Search accounts...");

    await user.type(search, "northstudio");

    expect(within(list!).getByText("Studio North")).toBeInTheDocument();
    expect(within(list!).queryByText("Cable Club")).not.toBeInTheDocument();
    expect(within(list!).queryByText("Field Notes")).not.toBeInTheDocument();
  });

  it("closes and reloads the report for the chosen account", async () => {
    const user = userEvent.setup();

    render(<AccountPicker accounts={accounts} accountId={7} from="2026-08-01" to="2026-08-31" />);

    const trigger = screen.getByRole("combobox", { name: "Account" });

    await user.click(trigger);
    await user.click(screen.getByText("Studio North"));

    expect(trigger).toHaveAttribute("aria-expanded", "false");
    expect(router.get).toHaveBeenCalledWith(
      "/analytics",
      { account_id: "8", from: "2026-08-01", to: "2026-08-31" },
      {
        preserveState: true,
        preserveScroll: true,
        only: ANALYTICS_RELOAD_PROPS,
      },
    );
  });
});
