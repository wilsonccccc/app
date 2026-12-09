// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import type { Paginated, Post } from "@/shared/types";
import { resetInertia, router } from "@/test/inertia";
import { PostsTable } from "./posts-table";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

function post(overrides: Partial<Post> = {}): Post {
  return {
    id: 1,
    content: "Hello",
    status: "2",
    scheduled_at: "2099-06-15T10:00:00Z",
    published_at: null,
    metadata: null,
    analytics: null,
    cluster_id: "c-1",
    account_id: 1,
    account: {
      id: 1,
      social: "threads",
      display_name: "My Brand",
      handler: "brand",
      avatar: null,
      is_active: true,
      disconnected_at: null,
    },
    children: [],
    media: [],
    ...overrides,
  } as Post;
}

function paginated(page: number, lastPage: number): Paginated<Post> {
  return {
    data: [post()],
    links: {
      first: "/posts?page=1",
      last: `/posts?page=${lastPage}`,
      prev: page > 1 ? `/posts?page=${page - 1}` : null,
      next: page < lastPage ? `/posts?page=${page + 1}` : null,
    },
    meta: {
      current_page: page,
      from: 1,
      last_page: lastPage,
      path: "/posts",
      per_page: 15,
      to: 1,
      total: lastPage * 15,
    },
  } as Paginated<Post>;
}

function renderTable(posts: Paginated<Post>) {
  render(
    <PostsTable
      posts={posts}
      canEdit
      canDelete
      canPublish
      onEdit={vi.fn()}
      onView={vi.fn()}
      onDelete={vi.fn()}
      onRetry={vi.fn()}
      pendingRetries={new Set()}
    />,
  );
}

describe("PostsTable pagination", () => {
  beforeEach(() => {
    resetInertia();
    router.visit.mockClear();
  });

  /**
   * `posts` is a scroll prop the feed appends to. The table shows one page
   * against a `Page N of M` counter, so paging has to replace the rows — an
   * appended second page would leave the counter describing a fraction of what
   * is on screen.
   */
  it("replaces the rows rather than appending when paging forward", async () => {
    const user = userEvent.setup();

    renderTable(paginated(2, 4));

    await user.click(screen.getByRole("button", { name: "Go to next page" }));

    expect(router.visit).toHaveBeenCalledWith("/posts?page=3", {
      only: ["posts"],
      reset: ["posts"],
      preserveState: true,
      preserveScroll: false,
    });
  });

  it("does the same going back", async () => {
    const user = userEvent.setup();

    renderTable(paginated(2, 4));

    await user.click(screen.getByRole("button", { name: "Go to previous page" }));

    expect(router.visit).toHaveBeenCalledWith(
      "/posts?page=1",
      expect.objectContaining({
        reset: ["posts"],
      }),
    );
  });

  it("shows which page it is on", () => {
    renderTable(paginated(2, 4));

    expect(screen.getByText("Page 2 of 4")).toBeInTheDocument();
  });

  it("hides the pager on a single page", () => {
    renderTable(paginated(1, 1));

    expect(screen.queryByRole("button", { name: "Go to next page" })).not.toBeInTheDocument();
  });
});
