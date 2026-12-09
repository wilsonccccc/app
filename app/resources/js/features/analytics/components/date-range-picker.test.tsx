// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import { resetInertia, router } from "@/test/inertia";
import { DateRangePicker } from "./date-range-picker";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

afterEach(() => {
  resetInertia();
  window.history.replaceState({}, "", "/analytics");
});

async function pickLastSevenDays(search: string) {
  window.history.replaceState({}, "", `/analytics${search}`);

  const user = userEvent.setup();

  render(<DateRangePicker from="2026-07-01" to="2026-07-31" accountId={7} timezone="UTC" />);

  await user.click(screen.getByRole("button", { name: /2026/ }));
  await user.click(screen.getByRole("button", { name: "Last 7 days" }));

  return router.get.mock.calls[0]?.[1] as Record<string, string>;
}

describe("DateRangePicker", () => {
  /**
   * The account is unchanged, so the ordering the reader chose still means
   * something over the new window — losing it on every nudge of the dates made
   * the table's sort feel like it had not been applied at all.
   */
  it("carries the table's ordering across a range change", async () => {
    const params = await pickLastSevenDays("?account_id=7&sort=saves&dir=asc");

    expect(params).toMatchObject({ account_id: "7", sort: "saves", dir: "asc" });
  });

  /** Page 7 of a window that now holds two pages is an empty table nobody asked for. */
  it("leaves the page number behind, because the new window may not have that page", async () => {
    const params = await pickLastSevenDays("?account_id=7&sort=saves&dir=asc&page=7");

    expect(params).not.toHaveProperty("page");
  });
});
