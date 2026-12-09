import * as Sentry from "@sentry/react";
// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import type { Media, Post, ScheduledComment, Space } from "@/shared/types";
import { resetInertia, router } from "@/test/inertia";
import { PostComposer } from "./post-composer";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});
vi.mock("@sentry/react", () => {
  return { captureException: vi.fn() };
});

const request = vi.hoisted(() => {
  return vi.fn();
});

vi.mock("@/shared/lib/api", () => {
  return { $fetch: request };
});

const space: Space = { id: 7, name: "Test space" };

function attachment(overrides: Partial<Media> = {}): Media {
  return {
    id: 5,
    type: "image",
    url: "https://cdn.test/wide.jpg",
    name: "wide",
    mime: "image/jpeg",
    width: 8000,
    height: 6000,
    size: 1000,
    alt: null,
    order: 0,
    ...overrides,
  };
}

function post(overrides: Partial<Post> = {}): Post {
  return {
    id: 10,
    content: "Ready to go",
    status: "1",
    scheduled_at: "2026-08-20T10:00:00Z",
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
      quota_parked_at: null,
      disconnected_at: null,
    },
    children: [],
    media: [attachment()],
    ...overrides,
  };
}

/** The 422 the save answers with when MediaLimits refuses an attachment. */
function refusal(message: string) {
  return Object.assign(new Error("Unprocessable Content"), {
    status: 422,
    data: { message, errors: { media: [message] } },
  });
}

/**
 * `abort(422, '…')` — how the app raises every refusal a rule object cannot
 * express. It carries no validation bag at all, only a message.
 */
function bare(message: string) {
  return Object.assign(new Error(message), { status: 422, data: { message } });
}

describe("PostComposer (edit)", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
    vi.mocked(Sentry.captureException).mockClear();
  });

  it("shows X's weighted character count", () => {
    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={vi.fn()}
        space={space}
        post={post({
          content: `${"a".repeat(279)}✅`,
          account: { ...post().account, social: "x" },
        })}
      />,
    );

    // Weighted (the emoji counts double) and held against X's own limit.
    expect(screen.getByText("281 / 280 · X")).toBeInTheDocument();
  });

  /**
   * Api\PostController replaces the whole metadata bag when the key is present
   * and leaves it alone when it is absent, so an empty bag has to travel or the
   * last setting on a network can never be cleared: blanking a Threads topic
   * tag used to drop the key, and the stored tag survived the save and came
   * back when the sheet reopened.
   */
  it("sends an empty metadata bag on a network that has settings", async () => {
    request.mockResolvedValue({});

    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={vi.fn()}
        space={space}
        post={post({ metadata: null })}
        canPublish
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Update Schedule" }));

    const [, options] = request.mock.calls[0];

    expect(options.body).toHaveProperty("metadata", {});
  });

  /**
   * The same column carries the publish error the sheet reads back, so a
   * platform with no settings must not send a bag it could only ever blank it
   * with.
   */
  it("omits metadata entirely on a network that has none", async () => {
    request.mockResolvedValue({});

    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={vi.fn()}
        space={space}
        post={post({ account: { ...post().account, social: "x" } })}
        canPublish
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Update Schedule" }));

    const [, options] = request.mock.calls[0];

    expect(options.body).not.toHaveProperty("metadata");
  });

  /**
   * The composer checks the same limits before submitting, so this only fires
   * for an attachment it could not judge — one it has no measurements for, or
   * one the backend has since tightened the limits on. It reads in the header
   * banner with every other refusal; without it the sheet simply refuses to
   * close, saying nothing.
   */
  it("explains a save the server refuses over its media", async () => {
    const message = "wide is 9000×8000px (72MP), which is more than we can process.";

    request.mockRejectedValue(refusal(message));

    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={vi.fn()}
        space={space}
        post={post()}
        canPublish
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Update Schedule" }));

    expect(await screen.findByText(message)).toBeInTheDocument();
  });

  /**
   * A 422 whose bag came back empty used to be read as "a validation failure
   * with nothing to say": the spinner stopped, the dialog stayed open and
   * nothing appeared, so the save had silently done nothing.
   */
  it("explains a rejected save that carries no validation messages at all", async () => {
    request.mockRejectedValue(
      Object.assign(new Error("Unprocessable Content"), {
        status: 422,
        data: { message: "Unprocessable Content", errors: {} },
      }),
    );

    const onOpenChange = vi.fn();

    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={onOpenChange}
        space={space}
        post={post()}
        canPublish
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Update Schedule" }));

    expect(await screen.findByText(/Something went wrong saving this post/)).toBeInTheDocument();
    expect(onOpenChange).not.toHaveBeenCalledWith(false);
  });

  it("explains a save that failed for no reason the server put in a bag", async () => {
    request.mockRejectedValue(new Error("Network request failed"));

    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={vi.fn()}
        space={space}
        post={post()}
        canPublish
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Update Schedule" }));

    expect(await screen.findByText(/Something went wrong saving this post/)).toBeInTheDocument();
  });

  /**
   * The plan quota, a thread reply on a child post, an approval that is not
   * needed: all raised with `abort(422, $message)`, which carries no bag. They
   * used to be reported as "try again in a moment" — advice that could never
   * work — and each one filed a Sentry issue for a rule behaving as designed.
   */
  it("reports a refusal the server sent without a validation bag", async () => {
    const message =
      "You've hit the Starter plan limit of 30 posts this month. Upgrade to create more.";

    request.mockRejectedValue(bare(message));

    const onOpenChange = vi.fn();

    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={onOpenChange}
        space={space}
        post={post()}
        canPublish
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Update Schedule" }));

    expect(await screen.findByText(message)).toBeInTheDocument();
    expect(Sentry.captureException).not.toHaveBeenCalled();
    expect(onOpenChange).not.toHaveBeenCalledWith(false);
  });

  it("closes the sheet when the save goes through", async () => {
    request.mockResolvedValue({});
    const onOpenChange = vi.fn();

    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={onOpenChange}
        space={space}
        post={post()}
        canPublish
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Update Schedule" }));

    expect(onOpenChange).toHaveBeenCalledWith(false);
    expect(screen.queryByText("This media can't be published")).not.toBeInTheDocument();
  });
});

/**
 * The comment ladder is four branches behind an async save, and the merge that
 * unified the two composers briefly got one of them wrong — a hidden section
 * read as "the writer cleared it" and deleted a comment nobody had touched.
 */
const pending = (overrides: Partial<ScheduledComment> = {}): ScheduledComment => {
  return {
    id: 99,
    content: "The full write-up: https://example.com",
    /** Scheduled — still callable back. */
    status: 1,
    delay_minutes: 45,
    scheduled_at: null,
    published_at: null,
    metadata: null,
    post_id: 10,
    account_id: 1,
    created_at: "2026-08-19T10:00:00Z",
    updated_at: "2026-08-19T10:00:00Z",
    ...overrides,
  };
};

describe("PostComposer (edit) follow-up comment", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
    request.mockResolvedValue({});
  });

  /** Requests aimed at the comment, so the post's own PUT does not count. */
  const commentCalls = () => {
    return request.mock.calls.filter((call) => {
      return String(call[0]).includes("comment");
    });
  };

  async function saveWith(comment: ScheduledComment, drive?: () => Promise<void>) {
    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={vi.fn()}
        space={space}
        canPublish
        post={post({ scheduled_comments: [comment] })}
      />,
    );

    await drive?.();
    await userEvent.click(screen.getByRole("button", { name: "Update Schedule" }));
  }

  it("says nothing about a comment the writer never touched", async () => {
    await saveWith(pending());

    expect(commentCalls()).toEqual([]);
  });

  it("cancels the comment when its body is cleared", async () => {
    await saveWith(pending(), async () => {
      await userEvent.clear(screen.getByPlaceholderText("Add a comment with your link…"));
    });

    expect(commentCalls()).toEqual([["/spaces/7/comments/99", { method: "DELETE" }]]);
  });

  it("rewrites the comment when its body changed", async () => {
    await saveWith(pending(), async () => {
      const box = screen.getByPlaceholderText("Add a comment with your link…");

      await userEvent.clear(box);
      await userEvent.type(box, "Different now");
    });

    expect(commentCalls()).toEqual([
      [
        "/spaces/7/comments/99",
        { method: "PUT", body: { content: "Different now", delay_minutes: 45 } },
      ],
    ]);
  });

  /**
   * Nothing in the save ladder rolls back, so a refusal after the post itself
   * landed leaves an edit that is already live while the sheet still reads like
   * the save failed. The reload used to sit on the happy path only, so the list
   * and the calendar behind the sheet went on rendering the old content until
   * something else happened to refresh them.
   */
  it("reloads the list when the post landed and the comment was refused", async () => {
    request.mockImplementation((url: string) => {
      return String(url).includes("comment")
        ? Promise.reject(refusal("That comment can't be scheduled."))
        : Promise.resolve({});
    });

    await saveWith(pending(), async () => {
      const box = screen.getByPlaceholderText("Add a comment with your link…");

      await userEvent.clear(box);
      await userEvent.type(box, "Different now");
    });

    expect(await screen.findByText("That comment can't be scheduled.")).toBeInTheDocument();
    expect(router.reload).toHaveBeenCalledWith({ only: ["posts", "counts"] });
  });

  it("leaves the list alone when the post itself was refused", async () => {
    request.mockRejectedValue(refusal("This post can't be saved."));

    await saveWith(pending());

    expect(await screen.findByText("This post can't be saved.")).toBeInTheDocument();
    expect(router.reload).not.toHaveBeenCalled();
  });

  /** Out of our hands once it is publishing — the box is prose, not a form. */
  it("leaves a comment that has already started publishing alone", async () => {
    await saveWith(pending({ status: 2 }));

    expect(commentCalls()).toEqual([]);
    expect(screen.queryByPlaceholderText("Add a comment with your link…")).not.toBeInTheDocument();
  });

  /**
   * The cancel can be refused — the queue may have picked the comment up since
   * the sheet opened. It went out as a bare await, so the rejection surfaced as
   * an unhandled promise and the sheet sat there with the comment still listed
   * and nothing said.
   */
  it("explains a cancel the server refuses, and keeps the sheet open", async () => {
    const message = "This comment can no longer be cancelled.";
    const onOpenChange = vi.fn();

    request.mockRejectedValue(bare(message));

    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={onOpenChange}
        space={space}
        canPublish
        post={post({ scheduled_comments: [pending()] })}
      />,
    );

    await userEvent.click(screen.getByRole("button", { name: "Cancel follow-up comment" }));

    expect(await screen.findByText(message)).toBeInTheDocument();
    expect(onOpenChange).not.toHaveBeenCalledWith(false);
  });
});

describe("PostComposer approval context", () => {
  beforeEach(() => {
    resetInertia();
    request.mockReset();
    request.mockResolvedValue({});
  });

  const returnedPost = () => {
    return post({
      status: "3",
      review: {
        id: 4,
        post_id: 10,
        decision: "changes_requested",
        publish_now: false,
        requested_at: "2026-08-19T10:00:00Z",
        decided_at: "2026-08-19T11:00:00Z",
        scheduled_at: null,
        requested_by: { id: 1, name: "Sam" },
        decided_by: { type: "member", name: "Mina" },
        comments: [
          {
            id: 8,
            body: "The opening is already working.",
            author: { type: "member", name: "Sam" },
            created_at: "2026-08-19T10:30:00Z",
          },
          {
            id: 9,
            body: "Make the availability date more prominent.",
            author: { type: "member", name: "Mina" },
            created_at: "2026-08-19T11:00:00Z",
          },
        ],
      },
    });
  };

  it("shows only the latest requested-change feedback while editing", () => {
    render(
      <PostComposer
        intent="edit"
        open
        onOpenChange={vi.fn()}
        space={space}
        post={returnedPost()}
      />,
    );

    expect(screen.getByRole("heading", { name: "Requested changes" })).toBeInTheDocument();
    expect(screen.getByText("Make the availability date more prominent.")).toBeInTheDocument();
    expect(screen.queryByText("The opening is already working.")).not.toBeInTheDocument();
    expect(screen.queryByPlaceholderText("Add a comment…")).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Comment" })).not.toBeInTheDocument();
  });

  it("keeps approval details out of the read-only post view", () => {
    render(
      <PostComposer
        intent="edit"
        open
        readOnly
        onOpenChange={vi.fn()}
        space={space}
        post={returnedPost()}
      />,
    );

    expect(screen.queryByRole("heading", { name: "Requested changes" })).not.toBeInTheDocument();
    expect(
      screen.queryByText("Make the availability date more prominent."),
    ).not.toBeInTheDocument();
    expect(screen.queryByText("Conversation")).not.toBeInTheDocument();
  });
});
