// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import { beforeEach, expect, it, vi } from "vitest";
import type { Account, Paginated, PostReview, Space } from "@/shared/types";
import { resetInertia, setPageProps } from "@/test/inertia";
import Approvals from "./approvals";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const account: Account = {
  id: 1,
  social: "instagram",
  display_name: "Example Coffee",
  handler: "examplecoffee",
  profile_url: "https://example.com/profiles/examplecoffee",
  avatar: null,
  is_active: true,
  quota_parked_at: null,
  disconnected_at: null,
  unavailable_capabilities: [],
};

const selected = {
  id: 4,
  post_id: 5,
  decision: null,
  publish_now: false,
  requested_at: "2026-09-08T07:23:11.000000Z",
  decided_at: null,
  scheduled_at: "2026-09-10T11:00:00.000000Z",
  requested_by: { id: 2, name: "Test Reviewer" },
  decided_by: null,
  comments: [],
  rounds: [],
  post: {
    id: 5,
    content: "A scheduled test post awaiting review.",
    status: 5,
    order: 0,
    scheduled_at: "2026-09-10T11:00:00.000000Z",
    published_at: null,
    metadata: { demo_seed: "approvals_ux" },
    type: "text",
    analytics: null,
    cluster_id: "01ARZ3NDEKTSV4RRFFQ69G5FAV",
    account_id: 1,
    account,
    children: [],
    media: [],
    scheduled_comments: [],
  },
} as unknown as PostReview;

const reviews: Paginated<PostReview> = {
  data: [selected],
  links: { first: null, last: null, prev: null, next: null },
  meta: {
    current_page: 1,
    from: 1,
    last_page: 1,
    path: "/approvals",
    per_page: 20,
    to: 1,
    total: 1,
  },
};

beforeEach(() => {
  resetInertia();
  setPageProps({
    auth: {
      user: {
        id: 2,
        name: "Test Reviewer",
        email: "reviewer@example.com",
        email_verified_at: null,
        is_admin: false,
        is_app_owner: false,
      },
      spaces: [
        {
          id: 3,
          name: "Personal Space",
          is_owner: true,
          role: "owner",
          permissions: [],
        },
      ],
    },
    current_space_id: 3,
  });
});

it("renders a selected approval using the production resource shape", () => {
  render(
    <Approvals
      space={{ id: 3, name: "Personal Space", timezone: "UTC" } as Space}
      accounts={{ data: [account] }}
      filters={{ tab: "waiting", account_ids: [] }}
      counts={{ waiting: 4, changes_requested: 1, approved: 2 }}
      reviews={reviews}
      selected={selected}
    />,
  );

  // Radix hides the page from the accessibility tree while the modal sheet is
  // open, but the table must remain mounted behind it.
  expect(document.querySelector('table[aria-label="Post reviews"]')).toBeInTheDocument();
  expect(screen.getByRole("dialog", { name: "Review submission for Example Coffee" })).toHaveClass(
    "overflow-hidden",
  );
  expect(screen.getByRole("heading", { name: "Review submission" })).toBeInTheDocument();
  expect(screen.getAllByText("Example Coffee")).toHaveLength(2);
  expect(screen.getByRole("button", { name: "Approve & schedule" })).toBeInTheDocument();
});
