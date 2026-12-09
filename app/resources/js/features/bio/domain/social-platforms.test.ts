import { describe, expect, it } from "vitest";
import { PLATFORMS } from "@/shared/platforms/registry";
import { platformIcon, platformLabel, SOCIAL_PLATFORMS } from "./social-platforms";

describe("bio SOCIAL_PLATFORMS", () => {
  it("has unique ids", () => {
    const ids = SOCIAL_PLATFORMS.map((p) => {
      return p.id;
    });

    expect(new Set(ids).size).toBe(ids.length);
  });

  it("uses canonical ids for connectable platforms — no legacy twitter entry", () => {
    const ids = SOCIAL_PLATFORMS.map((p) => {
      return p.id;
    });

    expect(ids).not.toContain("twitter");
    for (const platform of PLATFORMS) {
      expect(ids).toContain(platform.id);
    }
  });

  it("still resolves the legacy twitter id stored in existing bio blocks", () => {
    const x = PLATFORMS.find((p) => {
      return p.id === "x";
    })!;

    expect(platformIcon("twitter")).toBe(x.icon);
    expect(platformLabel("twitter")).toBe("X / Twitter");
  });

  it("falls back to the website icon and the raw id for unknown platforms", () => {
    const website = SOCIAL_PLATFORMS.find((p) => {
      return p.id === "website";
    })!;

    expect(platformLabel("myspace")).toBe("myspace");
    expect(platformIcon("myspace")).toBe(website.icon);
    expect(platformIcon("threads")).not.toBe(website.icon);
  });
});
