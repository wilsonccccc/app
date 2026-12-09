// @vitest-environment jsdom

import { render, screen, within } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import type { BackofficePublishedPost } from "../types";
import { PublishedPostsTable } from "./published-posts-table";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

function post(overrides: Partial<BackofficePublishedPost> = {}): BackofficePublishedPost {
  return {
    id: 1,
    created_with: "web",
    status: 1,
    published_at: "2026-07-01T14:05:00+00:00",
    activity_at: "2026-07-01T14:05:00+00:00",
    date: "2026-07-01",
    user: { id: 9, name: "Test Author", email: "author@example.com" },
    account: {
      id: 3,
      social: "instagram",
      display_name: "Example Coffee",
      handler: "examplecoffee",
      avatar: null,
    },
    space: { id: 5, name: "Example Coffee" },
    ...overrides,
  };
}

describe("PublishedPostsTable", () => {
  it("names who posted and where each publish went", () => {
    render(<PublishedPostsTable posts={[post()]} />);

    expect(screen.getByRole("link", { name: /Test Author/ })).toHaveAttribute(
      "href",
      "/backoffice/users/9",
    );
    expect(screen.getByRole("link", { name: "Example Coffee" })).toHaveAttribute(
      "href",
      "/backoffice/spaces/5",
    );
    expect(screen.getByText("@examplecoffee · Instagram")).toBeInTheDocument();
  });

  /** The rows are bucketed by UTC day, so the clock beside them has to be UTC
   * too — a local-zone time would put an evening row under the next day. */
  it("shows the publish time in UTC", () => {
    render(<PublishedPostsTable posts={[post({ activity_at: "2026-07-01T23:30:00+00:00" })]} />);

    expect(screen.getByText("23:30")).toBeInTheDocument();
  });

  /** One heading per run of rows, not a date repeated down a column. */
  it("heads each day once", () => {
    render(
      <PublishedPostsTable
        posts={[
          post({ id: 1, date: "2026-07-02", published_at: "2026-07-02T09:00:00+00:00" }),
          post({ id: 2, date: "2026-07-02", published_at: "2026-07-02T08:00:00+00:00" }),
          post({ id: 3, date: "2026-07-01", published_at: "2026-07-01T10:00:00+00:00" }),
        ]}
      />,
    );

    expect(screen.getAllByText(/Jul 2, 2026/)).toHaveLength(1);
    expect(screen.getAllByText(/Jul 1, 2026/)).toHaveLength(1);
  });

  /** A day heading is repeated when a day straddles a page boundary — the
   * alternative is a page opening with rows under no date at all. */
  it("heads the first day even when it continues from the previous page", () => {
    render(<PublishedPostsTable posts={[post({ date: "2026-07-01" })]} />);

    expect(screen.getByText(/Jul 1, 2026/)).toBeInTheDocument();
  });

  it("says so when nothing has been published", () => {
    render(<PublishedPostsTable posts={[]} />);

    expect(screen.getByText("No posts match these filters.")).toBeInTheDocument();
  });

  /** A deleted user or space leaves the publish itself intact. */
  it("survives a publish whose author or space is gone", () => {
    render(<PublishedPostsTable posts={[post({ user: null, space: null })]} />);

    const row = screen.getByText("Example Coffee").closest("tr");

    expect(within(row as HTMLElement).getAllByText("—")).toHaveLength(2);
  });
});

it.each([
  [0, "Scheduled"],
  [1, "Published"],
  [2, "Error"],
  [3, "Draft"],
  [4, "Processing"],
  [5, "Pending approval"],
])("displays status %s", (status, label) => {
  render(<PublishedPostsTable posts={[post({ status: status as number, published_at: null })]} />);
  expect(screen.getByText(label)).toBeInTheDocument();
  expect(screen.getByText("14:05")).toBeInTheDocument();
});
