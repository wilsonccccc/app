// @vitest-environment jsdom
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { formRequests, resetInertia, router } from "@/test/inertia";
import type { InboxComment } from "../types";
import { Conversation } from "./conversation";

vi.mock("@inertiajs/react", async () => {
  return await import("@/test/inertia");
});

const PLACEHOLDER = /Write a public reply/;

function makeComment(overrides: Partial<InboxComment> = {}): InboxComment {
  return {
    id: 42,
    status: 0,
    remote_comment_id: "rc-1",
    remote_parent_id: null,
    author_username: "jane",
    author_name: "Jane Doe",
    author_avatar: null,
    content: "Love this post!",
    permalink: null,
    is_verified: false,
    remote_created_at: null,
    latest_activity_at: null,
    account_id: 1,
    post_id: null,
    account: { id: 1, social: "threads", display_name: "My Brand", handler: "brand", avatar: null },
    ...overrides,
  };
}

describe("Conversation reply flow", () => {
  beforeEach(() => {
    resetInertia();
  });

  it("submits a reply and clears the composer on success", async () => {
    const user = userEvent.setup();

    render(<Conversation comment={makeComment()} spaceId={7} canEdit onClose={() => {}} />);

    const composer = screen.getByPlaceholderText(PLACEHOLDER);

    await user.type(composer, "Thanks Jane!");
    await user.click(screen.getByRole("button", { name: "Reply publicly" }));

    expect(formRequests).toEqual([
      { method: "post", url: "/spaces/7/inbox/42/reply", data: { content: "Thanks Jane!" } },
    ]);
    expect(composer).toHaveValue("");
  });

  it("does not submit while the reply is empty", () => {
    render(<Conversation comment={makeComment()} spaceId={7} canEdit onClose={() => {}} />);

    expect(screen.getByRole("button", { name: "Reply publicly" })).toBeDisabled();
    expect(formRequests).toEqual([]);
  });

  it("hides the composer when the conversation is ignored", () => {
    render(
      <Conversation comment={makeComment({ status: 2 })} spaceId={7} canEdit onClose={() => {}} />,
    );

    expect(screen.queryByPlaceholderText(PLACEHOLDER)).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Reply publicly" })).not.toBeInTheDocument();
  });

  it("names the account it is about to reply as, so the reply reads as public", () => {
    render(<Conversation comment={makeComment()} spaceId={7} canEdit onClose={() => {}} />);

    expect(screen.getByLabelText(/replying publicly as @brand on Threads/i)).toBeInTheDocument();
  });

  it("ignores the conversation and closes the pane", async () => {
    const user = userEvent.setup();
    const onClose = vi.fn();
    const onArchived = vi.fn();

    render(
      <Conversation
        comment={makeComment()}
        spaceId={7}
        canEdit
        onClose={onClose}
        onArchived={onArchived}
      />,
    );

    await user.click(screen.getByRole("button", { name: "Ignore" }));

    expect(router.patch).toHaveBeenCalledWith(
      "/spaces/7/inbox/42",
      { status: 2 },
      expect.anything(),
    );
    expect(onClose).toHaveBeenCalled();
    expect(onArchived).toHaveBeenCalledWith(42);
  });

  it("offers Reopen instead of Ignore on an ignored conversation", async () => {
    const user = userEvent.setup();

    render(
      <Conversation comment={makeComment({ status: 2 })} spaceId={7} canEdit onClose={() => {}} />,
    );

    expect(screen.queryByRole("button", { name: "Ignore" })).not.toBeInTheDocument();
    await user.click(screen.getByRole("button", { name: "Reopen" }));

    expect(router.patch).toHaveBeenCalledWith(
      "/spaces/7/inbox/42",
      { status: 0 },
      expect.anything(),
    );
  });

  it("retries a failed reply, posting to the retry route without touching comments", async () => {
    const user = userEvent.setup();

    render(
      <Conversation
        comment={makeComment({
          thread: [
            {
              key: "r-99",
              reply_id: 99,
              direction: "outgoing",
              source: "app",
              content: "our answer",
              at: "2026-07-01T11:00:00Z",
              permalink: null,
              author_username: null,
              author_name: null,
              author_avatar: null,
              status: 3, // Error
              error: "rate limited",
            },
          ],
        })}
        spaceId={7}
        canEdit
        onClose={() => {}}
      />,
    );

    await user.click(screen.getByRole("button", { name: "Retry" }));

    expect(router.post).toHaveBeenCalledWith(
      "/spaces/7/inbox/replies/99/retry",
      {},
      // Never `comments` — it is a deferred scroll prop, and reloading it here
      // would discard every page the reader has scrolled through.
      expect.objectContaining({ only: ["selected", "counts", "inbox_unanswered"] }),
    );
  });

  it("shows no Retry button on a successfully published reply", () => {
    render(
      <Conversation
        comment={makeComment({
          thread: [
            {
              key: "r-42",
              reply_id: 42,
              direction: "outgoing",
              source: "app",
              content: "our answer",
              at: "2026-07-01T11:00:00Z",
              permalink: null,
              author_username: null,
              author_name: null,
              author_avatar: null,
              status: 2, // Published
              error: null,
            },
          ],
        })}
        spaceId={7}
        canEdit
        onClose={() => {}}
      />,
    );

    expect(screen.queryByRole("button", { name: "Retry" })).not.toBeInTheDocument();
  });
});
