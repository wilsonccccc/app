// @vitest-environment jsdom
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import type { Post, Space } from "@/shared/types";
import { resetInertia } from "@/test/inertia";
import { PostsCalendar } from "./posts-calendar";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const request = vi.hoisted(() => {
  return vi.fn();
});

vi.mock("@/shared/lib/api", () => {
  return { $fetch: request };
});

const space: Space = { id: 3, name: "Test space" };

/** Well inside the rendered month, and far enough ahead never to be a past day. */
const MONTH = new Date(2099, 5, 15);
const DAY = "2099-06-15T10:00:00Z";

/** A day that has been and gone: undraggable, but still openable. */
const PAST_MONTH = new Date(2020, 5, 15);
const PAST_DAY = "2020-06-15T10:00:00Z";

function post(overrides: Partial<Post> = {}): Post {
  return {
    id: 1,
    content: "Hello",
    status: "2",
    scheduled_at: DAY,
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

function renderCalendar(
  posts: Post[],
  { month = MONTH, onEdit = vi.fn(), onPlusClick = vi.fn() } = {},
) {
  request.mockImplementation((url: string) => {
    return Promise.resolve({ data: url.includes("/slots") ? [] : posts });
  });

  render(
    <PostsCalendar
      space={space}
      currentMonth={month}
      filters={{ statuses: [], account_ids: [] }}
      canCreate
      canEdit
      onEdit={onEdit}
      onSlotClick={vi.fn()}
      onPlusClick={onPlusClick}
    />,
  );

  return { onEdit, onPlusClick };
}

describe("PostsCalendar", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
  });

  /**
   * A past day refuses every drop, so a card on one cannot be dragged — but
   * reading it is still fair, and it opens. dnd-kit stamps aria-disabled on
   * whatever it is given, which announces that openable card as disabled.
   */
  it("does not announce an undraggable but openable card as disabled", async () => {
    const { onEdit } = renderCalendar(
      [post({ id: 7, status: "0", content: "Last year", scheduled_at: PAST_DAY })],
      { month: PAST_MONTH },
    );

    const card = await screen.findByRole("button", { name: /Last year/ });

    expect(card).not.toHaveAttribute("aria-disabled", "true");
    expect(card).not.toHaveAttribute("aria-roledescription", "draggable");

    await userEvent.click(card);
    expect(onEdit).toHaveBeenCalled();
  });

  /** The one affordance meaning "show me the rest" must not compose instead. */
  it("expands the day from the overflow counter rather than opening the composer", async () => {
    const posts = Array.from({ length: 8 }, (_, i) => {
      return post({ id: i + 1, content: `Post ${i + 1}` });
    });

    const { onPlusClick } = renderCalendar(posts);

    const more = await screen.findByRole("button", { name: "+2 more" });

    await userEvent.click(more);

    expect(onPlusClick).not.toHaveBeenCalled();
    expect(await screen.findByRole("button", { name: "Show less" })).toBeInTheDocument();
    await waitFor(() => {
      return expect(screen.getByText("Post 8")).toBeInTheDocument();
    });
  });

  it("collapses the day again", async () => {
    const posts = Array.from({ length: 8 }, (_, i) => {
      return post({ id: i + 1, content: `Post ${i + 1}` });
    });

    renderCalendar(posts);

    await userEvent.click(await screen.findByRole("button", { name: "+2 more" }));
    await userEvent.click(await screen.findByRole("button", { name: "Show less" }));

    expect(await screen.findByRole("button", { name: "+2 more" })).toBeInTheDocument();
    expect(screen.queryByText("Post 8")).not.toBeInTheDocument();
  });
});
