// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import type { StatusTab } from "../types";
import { PostsStatusTabs } from "./posts-status-tabs";

const counts: Record<StatusTab, number> = {
  errors: 0,
  queue: 3,
  drafts: 2,
  sent: 5,
};

describe("PostsStatusTabs", () => {
  it("shows a tab with its count for each status", () => {
    render(<PostsStatusTabs value="queue" counts={counts} onChange={() => {}} />);

    expect(screen.getByRole("tablist", { name: "Post status" })).toBeInTheDocument();
    const queue = screen.getByRole("tab", { name: "Queue3" });

    expect(queue).toBeInTheDocument();
    expect(queue).toHaveAttribute("aria-current", "page");
    expect(queue).toHaveAttribute("aria-selected", "true");
    expect(queue).toHaveClass("h-7", "px-2.5", "hover:bg-muted", "text-primary");
    expect(queue.querySelector(".absolute")).toBeNull();
    expect(screen.getByRole("tab", { name: "Drafts2" })).toBeInTheDocument();
    expect(screen.queryByRole("tab", { name: /Approvals/ })).not.toBeInTheDocument();
    expect(screen.getByRole("tab", { name: "Published5" })).toBeInTheDocument();
  });

  it("reports the selected tab when clicked", async () => {
    const user = userEvent.setup();
    const onChange = vi.fn();

    render(<PostsStatusTabs value="queue" counts={counts} onChange={onChange} />);

    await user.click(screen.getByRole("tab", { name: "Drafts2" }));

    expect(onChange).toHaveBeenCalledWith("drafts");
  });

  it("hides the Errors tab while there is nothing to fix", () => {
    render(<PostsStatusTabs value="queue" counts={counts} onChange={() => {}} />);

    expect(screen.queryByRole("tab", { name: /Errors/ })).not.toBeInTheDocument();
  });

  it("shows the Errors tab when errors exist, and keeps it while active at zero", () => {
    const withErrors = { ...counts, errors: 4 };

    const { unmount } = render(
      <PostsStatusTabs value="queue" counts={withErrors} onChange={() => {}} />,
    );

    expect(screen.getByRole("tab", { name: "Errors4" })).toBeInTheDocument();
    unmount();

    render(<PostsStatusTabs value="errors" counts={counts} onChange={() => {}} />);
    expect(screen.getByRole("tab", { name: "Errors0" })).toBeInTheDocument();
  });
});
