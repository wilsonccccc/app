import { describe, expect, it } from "vitest";
import type { Account, ScheduledComment } from "@/shared/types";
import {
  DEFAULT_METADATA,
  metadataForAccount,
  metadataFromPost,
  ownsMetadata,
  type PostMetadata,
  scheduledCommentAction,
} from "./post-composer";

function account(id: number, social: string): Account {
  return { id, social } as Account;
}

function meta(overrides: Partial<PostMetadata> = {}): PostMetadata {
  return { ...DEFAULT_METADATA, ...overrides };
}

describe("metadataForAccount", () => {
  it("sends youtube the four keys it reads and nothing else", () => {
    const sent = metadataForAccount(
      account(1, "youtube"),
      meta({
        title: "Winter menu",
        privacy_status: "unlisted",
        category_id: "26",
        board_id: "should-not-travel",
        topic_tag: "should-not-travel",
      }),
    );

    expect(sent).toEqual({
      title: "Winter menu",
      privacy_status: "unlisted",
      category_id: "26",
      // false survives the empty-value filter, which is what lets the driver
      // tell an explicit "no" from an absent key.
      made_for_kids: false,
    });
  });

  it("keeps the youtube keys away from every other platform", () => {
    const pinterest = metadataForAccount(
      account(1, "pinterest"),
      meta({ title: "Winter menu", privacy_status: "unlisted", made_for_kids: true }),
    );

    expect(pinterest).toEqual({ title: "Winter menu" });
  });
});

describe("ownsMetadata", () => {
  /**
   * What the update path asks before deciding to send an *empty* bag: a
   * platform with settings has to send one either way or its last setting can
   * never be cleared, and a platform with none must not send one at all.
   */
  it("separates the platforms with a settings surface from those without", () => {
    expect(
      ["threads", "tiktok", "pinterest", "youtube"].map((s) => {
        return ownsMetadata(account(1, s));
      }),
    ).toEqual([true, true, true, true]);

    expect(
      ["x", "facebook", "instagram", "linkedin"].map((s) => {
        return ownsMetadata(account(1, s));
      }),
    ).toEqual([false, false, false, false]);
  });
});

describe("metadataFromPost", () => {
  it("seeds the youtube keys back off a stored post so a reopened edit keeps them", () => {
    expect(
      metadataFromPost({ title: "Winter menu", privacy_status: "unlisted", made_for_kids: true }),
    ).toMatchObject({
      title: "Winter menu",
      privacy_status: "unlisted",
      made_for_kids: true,
      category_id: "",
    });
  });
});

const editable = (overrides: Partial<ScheduledComment> = {}): ScheduledComment => {
  return {
    id: 99,
    content: "more here",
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

describe("scheduledCommentAction", () => {
  it("schedules a comment written on a post that had none", () => {
    expect(scheduledCommentAction(null, { content: "hi", delay_minutes: 45 })).toBe("create");
  });

  it("does nothing when no comment was written and none existed", () => {
    expect(scheduledCommentAction(null, null)).toBe("none");
  });

  it("cancels the comment when its body is cleared", () => {
    expect(scheduledCommentAction(editable(), null)).toBe("delete");
  });

  it("rewrites the comment when its body changed", () => {
    expect(scheduledCommentAction(editable(), { content: "different", delay_minutes: 45 })).toBe(
      "update",
    );
  });

  it("rewrites the comment when only its delay changed", () => {
    expect(scheduledCommentAction(editable(), { content: "more here", delay_minutes: 15 })).toBe(
      "update",
    );
  });

  /** Saving a post whose comment nobody touched must not touch the comment. */
  it("leaves an unchanged comment alone", () => {
    expect(scheduledCommentAction(editable(), { content: "more here", delay_minutes: 45 })).toBe(
      "none",
    );
  });

  /**
   * Once it has started publishing it is out of our hands — including the
   * blanked case, which must not be read as a cancellation.
   */
  it("never touches a comment that has passed the point of editing", () => {
    for (const status of [2, 3, 4, 5, 6]) {
      expect(scheduledCommentAction(editable({ status }), null)).toBe("none");
      expect(scheduledCommentAction(editable({ status }), { content: "x", delay_minutes: 5 })).toBe(
        "none",
      );
    }
  });
});

it("sends an explicit TikTok title only with photos", () => {
  const tiktok = account(1, "tiktok");
  const settings = meta({ title: "Summer photos" });

  expect(metadataForAccount(tiktok, settings, [{ type: "image" }])).toHaveProperty(
    "title",
    "Summer photos",
  );
  expect(metadataForAccount(tiktok, settings, [{ type: "video" }])).not.toHaveProperty("title");
  expect(metadataForAccount(tiktok, meta(), [{ type: "image" }])).not.toHaveProperty("title");
});
