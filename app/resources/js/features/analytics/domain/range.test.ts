import { afterAll, beforeAll, describe, expect, it, vi } from "vitest";
import { monthToDate, presetRange, shiftDays, todayIn, upcomingRange, weekToDate } from "./range";

/**
 * An instant where the calendar date genuinely disagrees between zones: it is
 * already the 26th east of the date line and still the 25th in Hawaii. Anyone
 * viewing a space in one zone from a browser in the other used to get a
 * different cohort from the same preset than the page's own default.
 */
const INSTANT = new Date("2026-07-25T12:00:00Z");

beforeAll(() => {
  vi.useFakeTimers();
  vi.setSystemTime(INSTANT);
});

afterAll(() => {
  vi.useRealTimers();
});

describe("todayIn", () => {
  it("reads today from the space's clock, not the browser's", () => {
    expect(todayIn("Pacific/Kiritimati")).toBe("2026-07-26");
    expect(todayIn("Pacific/Honolulu")).toBe("2026-07-25");
    expect(todayIn("UTC")).toBe("2026-07-25");
  });
});

describe("shiftDays", () => {
  it("walks the calendar, including across month and year ends", () => {
    expect(shiftDays("2026-07-25", -6)).toBe("2026-07-19");
    expect(shiftDays("2026-03-01", -1)).toBe("2026-02-28");
    expect(shiftDays("2026-01-01", -1)).toBe("2025-12-31");
  });
});

describe("presetRange", () => {
  /**
   * Matches `AnalyticsRange::parse`, which defaults to
   * `today(tz)->subDays(6) … today(tz)` — the preset has to return the cohort
   * the page already shows, not one shifted by the viewer's own offset.
   */
  it("ends on the space's today, inclusive of both ends", () => {
    expect(presetRange(7, "Pacific/Honolulu")).toEqual({
      from: "2026-07-19",
      to: "2026-07-25",
    });
  });

  it("never sends a day the space has not reached, nor stops short of one it has", () => {
    expect(presetRange(7, "Pacific/Kiritimati")).toEqual({
      from: "2026-07-20",
      to: "2026-07-26",
    });
  });

  it("spans the longer presets from the same day", () => {
    expect(presetRange(30, "UTC")).toEqual({ from: "2026-06-26", to: "2026-07-25" });
    expect(presetRange(90, "UTC")).toEqual({ from: "2026-04-27", to: "2026-07-25" });
  });
});

describe("upcomingRange", () => {
  it("starts today and includes exactly the requested number of calendar days", () => {
    expect(upcomingRange(7, "UTC")).toEqual({ from: "2026-07-25", to: "2026-07-31" });
    expect(upcomingRange(30, "UTC")).toEqual({ from: "2026-07-25", to: "2026-08-23" });
  });
});

describe("weekToDate", () => {
  /** 2026-07-25 is a Saturday, so the week runs back to Monday the 20th. */
  it("runs from Monday to the space's today", () => {
    expect(weekToDate("UTC")).toEqual({ from: "2026-07-20", to: "2026-07-25" });
  });

  /** The 26th is a Sunday — the end of the Monday-first week, not the start of one. */
  it("keeps Sunday in the week it closes", () => {
    expect(weekToDate("Pacific/Kiritimati")).toEqual({ from: "2026-07-20", to: "2026-07-26" });
  });
});

describe("monthToDate", () => {
  it("runs from the first of the space's month to its today", () => {
    expect(monthToDate("UTC")).toEqual({ from: "2026-07-01", to: "2026-07-25" });
  });
});
