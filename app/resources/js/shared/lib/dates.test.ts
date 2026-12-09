import { DateTime, Settings } from "luxon";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import {
  formatCalendarDateTime,
  formatDate,
  formatDateTime,
  formatShortDate,
  formatShortDateTime,
  relativeTime,
} from "./dates";

describe("formatDate", () => {
  it("renders an em dash for missing values", () => {
    expect(formatDate(null)).toBe("—");
    expect(formatDate(undefined)).toBe("—");
  });

  it("renders a locale medium date", () => {
    expect(formatDate("2026-06-13T12:00:00Z")).toBe(
      DateTime.fromISO("2026-06-13T12:00:00Z").toLocaleString(DateTime.DATE_MED),
    );
  });
});

describe("formatDateTime", () => {
  it("renders an em dash for missing values", () => {
    expect(formatDateTime(null)).toBe("—");
    expect(formatDateTime(undefined)).toBe("—");
  });

  it("renders a locale medium date and time", () => {
    expect(formatDateTime("2026-06-13T12:00:00Z")).toBe(
      DateTime.fromISO("2026-06-13T12:00:00Z").toLocaleString(DateTime.DATETIME_MED),
    );
  });
});

describe("formatShortDate", () => {
  // A negative-offset zone is where UTC-midnight parsing of a date-only string
  // shifts the rendered day backwards, so pin one for the regression to show.
  it("keeps date-only values on their calendar day regardless of timezone", () => {
    const prevTZ = process.env.TZ;

    process.env.TZ = "America/Sao_Paulo";
    Settings.defaultZone = "America/Sao_Paulo";
    try {
      expect(formatShortDate("2026-06-13")).toMatch(/13/);
    } finally {
      Settings.defaultZone = "system";
      if (prevTZ === undefined) {
        delete process.env.TZ;
      } else {
        process.env.TZ = prevTZ;
      }
    }
  });

  it("accepts full ISO datetimes", () => {
    expect(formatShortDate("2026-06-13T15:30:00")).toMatch(/13/);
  });

  it("omits the year", () => {
    expect(formatShortDate("2026-06-13")).not.toMatch(/2026/);
  });
});

describe("formatShortDateTime", () => {
  it("renders month, day and time without a year", () => {
    const out = formatShortDateTime("2026-06-13T15:30:00");

    expect(out).toMatch(/13/);
    expect(out).toMatch(/30/);
    expect(out).not.toMatch(/2026/);
  });
});

/** Built off the frozen clock so "today" holds whatever timezone the suite runs in. */
const at = (days: number, hour: number): string => {
  return (
    DateTime.now().plus({ days }).set({ hour, minute: 30, second: 0, millisecond: 0 }).toISO() ?? ""
  );
};

const time = (iso: string): string => {
  return DateTime.fromISO(iso).toLocaleString(DateTime.TIME_SIMPLE);
};

describe("formatCalendarDateTime", () => {
  beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date("2026-07-13T12:00:00Z"));
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("renders an em dash for missing values", () => {
    expect(formatCalendarDateTime(null)).toBe("—");
    expect(formatCalendarDateTime(undefined)).toBe("—");
  });

  it("puts today's time behind the word rather than the date", () => {
    const iso = at(0, 15);

    expect(formatCalendarDateTime(iso)).toBe(`Today, ${time(iso)}`);
  });

  it("puts tomorrow's time behind the word rather than the date", () => {
    const iso = at(1, 9);

    expect(formatCalendarDateTime(iso)).toBe(`Tomorrow, ${time(iso)}`);
  });

  /** Calendar days, not a rolling 24 hours: 11pm tonight is still Today. */
  it("splits on the calendar day", () => {
    expect(formatCalendarDateTime(at(0, 23))).toMatch(/^Today, /);
    expect(formatCalendarDateTime(at(1, 1))).toMatch(/^Tomorrow, /);
  });

  it("leaves every other day as the plain date and time", () => {
    for (const iso of [at(-1, 12), at(2, 12), at(30, 12)]) {
      expect(formatCalendarDateTime(iso)).toBe(formatDateTime(iso));
    }
  });
});

describe("relativeTime", () => {
  beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date("2026-07-13T12:00:00Z"));
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("renders empty for missing timestamps", () => {
    expect(relativeTime(null)).toBe("");
  });

  it("renders now / minutes / hours / days for recent activity", () => {
    expect(relativeTime("2026-07-13T11:59:50Z")).toBe("now");
    expect(relativeTime("2026-07-13T11:15:00Z")).toBe("45m ago");
    expect(relativeTime("2026-07-13T07:00:00Z")).toBe("5h ago");
    expect(relativeTime("2026-07-10T12:00:00Z")).toBe("3d ago");
  });

  it("falls back to a locale date beyond a week", () => {
    expect(relativeTime("2026-06-13T12:00:00Z")).toBe(formatDate("2026-06-13T12:00:00Z"));
  });
});
