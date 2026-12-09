import { describe, expect, it } from "vitest";
import {
  CHARACTER_LIMITS,
  INBOX_CAPABLE_SOCIALS,
  OWNER_ONLY_REPLY_SOCIALS,
  REPLY_CAPABLE_SOCIALS,
} from "./capabilities";
import { PLATFORMS, platformChartColor } from "./registry";

const ids = PLATFORMS.map((p) => {
  return p.id;
});

describe("platform registry", () => {
  it("has unique ids", () => {
    expect(new Set(ids).size).toBe(ids.length);
  });

  it("resolves every capability list entry to a known platform", () => {
    for (const social of [
      ...REPLY_CAPABLE_SOCIALS,
      ...OWNER_ONLY_REPLY_SOCIALS,
      ...INBOX_CAPABLE_SOCIALS,
    ]) {
      expect(ids).toContain(social);
    }
  });

  it("resolves every character limit key to a known platform", () => {
    for (const key of Object.keys(CHARACTER_LIMITS)) {
      expect(ids).toContain(key);
    }
  });

  // Every platform in the registry has a driver behind it, so every one of them
  // can be composed for the moment its rollout flag flips server-side.
  it("gives every platform a character limit", () => {
    for (const platform of PLATFORMS) {
      expect(CHARACTER_LIMITS[platform.id], platform.id).toBeGreaterThan(0);
    }
  });

  // Recharts paints into SVG fill/stroke attributes, which cannot resolve a
  // Tailwind class, so a chart colour has to be a literal hex.
  it("gives every platform a chart colour a charting library can paint with", () => {
    for (const platform of PLATFORMS) {
      expect(platform.chartColor, platform.id).toMatch(/^#[0-9A-Fa-f]{6}$/);
    }
  });
});

describe("platformChartColor", () => {
  it("resolves a known social to its hex", () => {
    expect(platformChartColor("instagram")).toBe("#E4405F");
  });

  it("falls back to a neutral for a social with no registry entry", () => {
    expect(platformChartColor("myspace")).toMatch(/^#[0-9A-Fa-f]{6}$/);
    expect(platformChartColor(undefined)).toMatch(/^#[0-9A-Fa-f]{6}$/);
  });
});
