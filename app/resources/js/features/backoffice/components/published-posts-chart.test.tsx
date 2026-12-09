// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import { expect, it, vi } from "vitest";
import { postStatuses } from "../post-statuses";
import { PublishedPostsChart } from "./published-posts-chart";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

it("lists every status even for an empty date range", () => {
  render(
    <PublishedPostsChart
      days={[]}
      statuses={postStatuses.map((status) => {
        return status.value;
      })}
    />,
  );
  for (const status of postStatuses) {
    expect(screen.getByText(status.label)).toBeInTheDocument();
  }

  expect(screen.getByText("No posts match these filters.")).toBeInTheDocument();
});

it("limits the legend to selected statuses", () => {
  render(<PublishedPostsChart days={[]} statuses={[0, 2]} />);
  expect(screen.getByText("Scheduled")).toBeInTheDocument();
  expect(screen.getByText("Error")).toBeInTheDocument();
  expect(screen.queryByText("Published")).not.toBeInTheDocument();
});
