import { describe, expect, it } from "vitest";
import type { InboxComment, ThreadTurn } from "../types";
import { conversationTurns } from "./turns";

function makeComment(overrides: Partial<InboxComment> = {}): InboxComment {
  return {
    id: 42,
    status: 0,
    remote_comment_id: "rc-1",
    remote_parent_id: null,
    author_username: "jane",
    author_name: "Jane Doe",
    author_avatar: "https://example.test/jane.jpg",
    content: "Love this post!",
    permalink: "https://example.test/c/1",
    is_verified: false,
    remote_created_at: "2026-07-01T10:00:00Z",
    latest_activity_at: null,
    account_id: 1,
    post_id: null,
    ...overrides,
  };
}

function makeTurn(overrides: Partial<ThreadTurn> = {}): ThreadTurn {
  return {
    key: "t-1",
    direction: "outgoing",
    source: "app",
    content: "Thanks Jane!",
    at: "2026-07-01T11:00:00Z",
    permalink: null,
    author_username: null,
    author_name: null,
    author_avatar: null,
    status: 2,
    error: null,
    reply_id: 1,
    ...overrides,
  };
}

describe("conversationTurns", () => {
  it("puts the root comment first, fully attributed", () => {
    const [root] = conversationTurns(makeComment());

    expect(root).toMatchObject({
      key: "root-42",
      direction: "incoming",
      source: "platform",
      content: "Love this post!",
      at: "2026-07-01T10:00:00Z",
      permalink: "https://example.test/c/1",
      author_name: "Jane Doe",
      author_username: "jane",
      author_avatar: "https://example.test/jane.jpg",
    });
  });

  it("appends thread turns after the root, oldest first", () => {
    const turns = conversationTurns(
      makeComment({ thread: [makeTurn({ key: "t-1" }), makeTurn({ key: "t-2" })] }),
    );

    expect(
      turns.map((t) => {
        return t.key;
      }),
    ).toEqual(["root-42", "t-1", "t-2"]);
  });

  it("returns just the root when the conversation has no replies", () => {
    expect(conversationTurns(makeComment({ thread: undefined }))).toHaveLength(1);
    expect(conversationTurns(makeComment({ thread: [] }))).toHaveLength(1);
  });

  it("carries no reply status on the root, so it can never render as failed", () => {
    const [root] = conversationTurns(makeComment());

    expect(root.status).toBeNull();
    expect(root.error).toBeNull();
    expect(root.reply_id).toBeNull();
  });
});
