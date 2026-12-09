import { describe, expect, it } from "vitest";
import { characterLimitForSocial } from "./capabilities";
import {
  accountSupportsScheduledComment,
  commentLimitAcrossSocials,
  commentLimitForSocial,
  replyCapableSocialsSentence,
  supportsConnect,
  supportsInbox,
  supportsScheduledComment,
} from "./capabilities";

describe("supportsScheduledComment", () => {
  it("is on for the rolled-out networks regardless of who is asking", () => {
    for (const social of ["threads", "instagram", "facebook"]) {
      expect(supportsScheduledComment(social)).toBe(true);
    }
  });

  it("keeps linkedin behind the app-owner flag", () => {
    expect(supportsScheduledComment("linkedin")).toBe(false);
    expect(supportsScheduledComment("linkedin", { isAppOwner: true })).toBe(true);
  });

  it("is off for networks with no comment capability", () => {
    expect(supportsScheduledComment("x", { isAppOwner: true })).toBe(false);
    // YouTube grants no comment scope at all, so there is no follow-up comment
    // and no Inbox — not even for the owner.
    expect(supportsScheduledComment("youtube", { isAppOwner: true })).toBe(false);
    expect(supportsInbox("youtube")).toBe(false);
  });
});

describe("supportsConnect", () => {
  /** The shape the server shares: six socials rolled out, YouTube owner-only. */
  const connect = {
    supported: ["threads", "instagram", "facebook", "linkedin", "tiktok", "pinterest", "youtube"],
    enabled: ["threads", "instagram", "facebook", "linkedin", "tiktok", "pinterest"],
  };

  it("is on for every platform the server has rolled out", () => {
    for (const social of connect.enabled) {
      expect(supportsConnect(social, connect)).toBe(true);
      expect(supportsConnect(social, connect, { isAppOwner: false })).toBe(true);
    }
  });

  it("keeps a driver that is built but not rolled out behind the app-owner flag", () => {
    expect(supportsConnect("youtube", connect)).toBe(false);
    expect(supportsConnect("youtube", connect, { isAppOwner: false })).toBe(false);
    expect(supportsConnect("youtube", connect, { isAppOwner: true })).toBe(true);
  });

  it("does not offer a reconnect-only social for a new connection, even to the owner", () => {
    expect(supportsConnect("x", connect)).toBe(false);
    expect(supportsConnect("x", connect, { isAppOwner: true })).toBe(false);
  });

  // Not even for the owner: without a driver the redirect answers "is not
  // available yet", so offering the tile would only produce a dead end.
  it("is off for a social the server has no driver for", () => {
    expect(supportsConnect("myspace", connect, { isAppOwner: true })).toBe(false);
  });

  /**
   * Fails closed. OAuthManager::connectEnabled() yields an empty list when the
   * config is missing or malformed, and the grid must go dark with it rather
   * than fall back to offering everything.
   */
  it("offers nothing when the server rolls out nothing", () => {
    const dark = { supported: connect.supported, enabled: [] };

    expect(supportsConnect("threads", dark)).toBe(false);
  });
});

describe("accountSupportsScheduledComment", () => {
  it("is on when the connection reports no lost capability", () => {
    expect(accountSupportsScheduledComment({ social: "instagram" })).toBe(true);
    expect(
      accountSupportsScheduledComment({ social: "instagram", unavailable_capabilities: [] }),
    ).toBe(true);
  });

  it("is off when the connection is known to have lost follow-up comments", () => {
    expect(
      accountSupportsScheduledComment({
        social: "instagram",
        unavailable_capabilities: ["first_comment"],
      }),
    ).toBe(false);
  });

  it("stays on when some other capability was lost", () => {
    expect(
      accountSupportsScheduledComment({
        social: "instagram",
        unavailable_capabilities: ["inbox"],
      }),
    ).toBe(true);
  });

  it("keeps the platform gate — a lost capability cannot enable an unsupported network", () => {
    expect(accountSupportsScheduledComment({ social: "x" })).toBe(false);
    expect(accountSupportsScheduledComment({ social: "linkedin" })).toBe(false);
    expect(accountSupportsScheduledComment({ social: "linkedin" }, { isAppOwner: true })).toBe(
      true,
    );
  });

  it("treats an unknown connection as usable, which is what Threads always is", () => {
    // undefined means the platform never told us, not that it was refused.
    expect(accountSupportsScheduledComment({ social: "threads" })).toBe(true);
  });
});

describe("commentLimitForSocial", () => {
  it("uses the platform's own comment ceiling, not its post ceiling", () => {
    expect(commentLimitForSocial("threads")).toBe(500);
    expect(commentLimitForSocial("instagram")).toBe(2200);
    expect(commentLimitForSocial("facebook")).toBe(8000);
  });

  it("falls back to the tightest limit for an unknown network", () => {
    expect(commentLimitForSocial("myspace")).toBe(500);
  });
});

describe("commentLimitAcrossSocials", () => {
  it("returns the strictest limit of the selection", () => {
    expect(commentLimitAcrossSocials(["instagram", "threads"])).toBe(500);
    expect(commentLimitAcrossSocials(["instagram", "facebook"])).toBe(2200);
  });

  it("ignores networks that take no comment", () => {
    expect(commentLimitAcrossSocials(["instagram", "tiktok"])).toBe(2200);
  });

  it("falls back when nothing in the selection takes a comment", () => {
    expect(commentLimitAcrossSocials(["tiktok"])).toBe(500);
    expect(commentLimitAcrossSocials([])).toBe(500);
  });
});

describe("replyCapableSocialsSentence", () => {
  it("names the rolled-out networks", () => {
    expect(replyCapableSocialsSentence()).toBe("Threads, Instagram, and Facebook");
  });

  it("adds the owner-only networks for the app owner", () => {
    expect(replyCapableSocialsSentence({ isAppOwner: true })).toBe(
      "Threads, Instagram, Facebook, and LinkedIn",
    );
  });
});

it("uses the photo caption limit only for TikTok photos", () => {
  expect(characterLimitForSocial("tiktok", [{ type: "image" }])).toBe(4000);
  expect(characterLimitForSocial("tiktok", [{ type: "video" }])).toBe(2200);
  expect(characterLimitForSocial("tiktok")).toBe(2200);
  expect(characterLimitForSocial("instagram", [{ type: "image" }])).toBe(2200);
});
