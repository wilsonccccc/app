// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import type { SortOption, StatusTab } from "../types";
import { PostsSortFilter } from "./posts-sort-filter";

async function openMenu(tab: StatusTab, value: SortOption = "newest") {
  const user = userEvent.setup();
  const onChange = vi.fn();

  render(<PostsSortFilter value={value} tab={tab} onChange={onChange} />);
  await user.click(screen.getByRole("button", { name: "Sort posts" }));

  return { user, onChange };
}

describe("PostsSortFilter", () => {
  it("shows the selected option on the trigger", () => {
    render(<PostsSortFilter value="updated" tab="drafts" onChange={vi.fn()} />);

    expect(screen.getByRole("button", { name: "Sort posts" })).toHaveTextContent(
      "Recently updated",
    );
  });

  /**
   * Every tab but Sent is read forwards: ascending means "publishes next", and
   * calling that "oldest first" describes the SQL rather than the schedule.
   */
  it.each(["queue", "drafts", "errors"] as StatusTab[])(
    "names the ascending option after the schedule on the %s tab",
    async (tab) => {
      await openMenu(tab);

      expect(screen.getByRole("menuitemradio", { name: "Next up first" })).toBeInTheDocument();
      expect(screen.queryByRole("menuitemradio", { name: "Oldest first" })).not.toBeInTheDocument();
    },
  );

  it("falls back to plain newest/oldest wording on the sent tab", async () => {
    await openMenu("sent");

    expect(screen.getByRole("menuitemradio", { name: "Newest first" })).toBeInTheDocument();
    expect(screen.getByRole("menuitemradio", { name: "Oldest first" })).toBeInTheDocument();
  });

  it("reports the chosen sort", async () => {
    const { user, onChange } = await openMenu("drafts");

    await user.click(screen.getByRole("menuitemradio", { name: "Recently created" }));

    expect(onChange).toHaveBeenCalledWith("created");
  });
});
