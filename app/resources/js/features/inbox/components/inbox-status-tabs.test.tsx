// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { InboxStatusTabs } from "./inbox-status-tabs";

const counts = { unanswered: 3, open: 0, archived: 41 };

describe("InboxStatusTabs", () => {
  it("counts the tabs that are a workload, including zero", () => {
    render(<InboxStatusTabs value="unanswered" counts={counts} onChange={vi.fn()} />);

    expect(screen.getByRole("tablist", { name: "Conversation status" })).toBeInTheDocument();
    const needsReply = screen.getByRole("tab", { name: /^Needs reply\s*3$/ });

    expect(needsReply).toHaveAttribute("aria-selected", "true");
    expect(needsReply).toHaveClass("h-7", "px-2.5", "hover:bg-muted", "text-primary");
    expect(screen.getByRole("tab", { name: /^All open\s*0$/ })).toBeInTheDocument();
  });

  /** How much you have ignored is not a number anyone acts on. */
  it("leaves the ignored tab uncounted", () => {
    render(<InboxStatusTabs value="unanswered" counts={counts} onChange={vi.fn()} />);

    expect(screen.getByRole("tab", { name: /^Ignored$/ })).toBeInTheDocument();
    expect(screen.queryByRole("tab", { name: /41/ })).not.toBeInTheDocument();
  });

  it("reports the tab that was clicked", async () => {
    const user = userEvent.setup();
    const onChange = vi.fn();

    render(<InboxStatusTabs value="unanswered" counts={counts} onChange={onChange} />);

    await user.click(screen.getByRole("tab", { name: /^Ignored$/ }));

    expect(onChange).toHaveBeenCalledWith("archived");
  });
});
