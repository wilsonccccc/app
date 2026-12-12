import { describe, expect, it } from "vitest";
import { characterLimitForSocial } from "./capabilities";
import {
  accountSupportsScheduledComment,
  commentLimitAcrossSocials,
  commentLimitForSocial,
  replyCapableSocialsSentence,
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
