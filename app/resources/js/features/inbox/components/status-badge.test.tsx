// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { INBOX_STATUS } from "../domain/status";
import { StatusBadge } from "./status-badge";

describe("StatusBadge", () => {
  /** The stored status is Archived; the UI has called it Ignored since Aug 2026. */
  it("shows the archived status as Ignored", () => {
    render(<StatusBadge status={INBOX_STATUS.Archived} />);

    expect(screen.getByText("Ignored")).toBeInTheDocument();
  });

  it("names the other two statuses", () => {
    const { rerender } = render(<StatusBadge status={INBOX_STATUS.Open} />);

    expect(screen.getByText("Needs reply")).toBeInTheDocument();

    rerender(<StatusBadge status={INBOX_STATUS.Replied} />);
    expect(screen.getByText("Replied")).toBeInTheDocument();
  });
});
