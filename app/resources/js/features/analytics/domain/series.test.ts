import { describe, expect, it } from "vitest";
import type { AccountReport, ReportMetric, ReportSeriesPoint } from "../types";
import { anchorsAtZero, chartOptions, hasReading, seriesTotal, seriesValue } from "./series";

function point(date: string, values: Record<string, number | null> | null): ReportSeriesPoint {
  return { date, posts: values === null ? 0 : 1, values };
}

function metric(key: string, overrides: Partial<ReportMetric> = {}): ReportMetric {
  return {
    key,
    label: key.replace(/_/g, " "),
    definition: "",
    unit: "events",
    accumulation: "cumulative",
    scope: "post",
    role: "interaction",
    window_days: null,
    headline: false,
    chartable: true,
    status: "ok",
    reason: null,
    remedy: null,
    ...overrides,
  } as ReportMetric;
}

function report(metrics: ReportMetric[], points: ReportSeriesPoint[]): AccountReport {
  return {
    metrics,
    totals: [],
    series: {
      basis: "published_at",
      values: "to date",
      note: "",
      interval: "day",
      timezone: "UTC",
      metrics: metrics.map((m) => {
        return m.key;
      }),
      points,
    },
  } as unknown as AccountReport;
}

describe("seriesTotal", () => {
  it("sums the days the line is actually drawn from", () => {
    const points = [point("2026-07-01", { reach: 10 }), point("2026-07-02", { reach: 5 })];

    expect(seriesTotal(points, "reach")).toBe(15);
  });

  it("skips a quiet day rather than counting it as a zero", () => {
    const points = [point("2026-07-01", { reach: 10 }), point("2026-07-02", null)];

    expect(seriesTotal(points, "reach")).toBe(10);
  });

  it("counts a stored zero, which is a measurement", () => {
    const points = [point("2026-07-01", { reach: 0 }), point("2026-07-02", { reach: 0 })];

    expect(seriesTotal(points, "reach")).toBe(0);
  });

  it("stays null when the metric was never collected on any day", () => {
    const points = [point("2026-07-01", { reach: null }), point("2026-07-02", { reach: null })];

    expect(seriesTotal(points, "reach")).toBeNull();
    expect(seriesTotal([], "reach")).toBeNull();
  });

  /**
   * A week where nothing was published sends `values: null` on every day, which
   * is not the same fact as a metric that could not be collected. Reading it as
   * one printed "—" over the chart while the KPI tile above it, and the API
   * behind both, said 0.
   */
  it("reads a range that published nothing as zero, not as never collected", () => {
    const points = [point("2026-07-01", null), point("2026-07-02", null)];

    expect(seriesTotal(points, "reach")).toBe(0);
  });

  it("still reads a metric as uncollected when the quiet days sit beside posted ones", () => {
    const points = [point("2026-07-01", null), point("2026-07-02", { reach: null })];

    expect(seriesTotal(points, "reach")).toBeNull();
  });
});

describe("chartOptions", () => {
  /**
   * The chart's figure used to be looked up in `report.totals`, which only
   * covers the headline metrics, while the selector offers the wider chartable
   * set — so Instagram Reach and Saves printed an em-dash above a fully drawn
   * line.
   */
  it("figures a chartable non-headline metric from its own line", () => {
    const options = chartOptions(
      report(
        [metric("reach", { headline: false })],
        [point("2026-07-01", { reach: 900 }), point("2026-07-02", { reach: 100 })],
      ),
    );

    expect(options).toEqual([{ key: "reach", label: "reach", value: 1000 }]);
  });

  it("keeps offering a paused metric, whose stored history still draws", () => {
    const options = chartOptions(
      report(
        [metric("likes", { status: "paused", reason: "social_disabled" })],
        [point("2026-07-01", { likes: 42 })],
      ),
    );

    expect(options).toEqual([{ key: "likes", label: "likes", value: 42 }]);
  });

  it("offers a healthy metric at zero over a range that published nothing", () => {
    const options = chartOptions(
      report([metric("reach")], [point("2026-07-01", null), point("2026-07-02", null)]),
    );

    expect(options).toEqual([{ key: "reach", label: "reach", value: 0 }]);
  });

  it("drops a metric that was never collected, whose line can never draw", () => {
    const options = chartOptions(
      report(
        [
          metric("likes"),
          metric("clicks", { status: "unavailable", reason: "permission_missing" }),
        ],
        [point("2026-07-01", { likes: 42, clicks: null })],
      ),
    );

    expect(
      options.map((option) => {
        return option.key;
      }),
    ).toEqual(["likes"]);
  });
});

describe("anchorsAtZero", () => {
  it("pins the floor under an area, whose height is the quantity", () => {
    expect(anchorsAtZero("area")).toBe(true);
  });

  it("lets a line auto-scale, so a narrow domain still shows a slope", () => {
    expect(anchorsAtZero("line")).toBe(false);
  });
});

describe("seriesValue", () => {
  it("leaves both kinds of absence as gaps by default", () => {
    expect(seriesValue({ values: null }, "views")).toBeNull();
    expect(seriesValue({ values: { views: null } }, "views")).toBeNull();
  });

  it("draws a day that published nothing as zero when asked, because it earned nothing", () => {
    expect(seriesValue({ values: null }, "views", true)).toBe(0);
  });

  it("keeps an uncollected metric a gap even when asked to zero-fill", () => {
    // The day published; the platform refused the metric. Those posts may have
    // earned anything, so zero would be a fabrication rather than a reading.
    expect(seriesValue({ values: { views: null } }, "views", true)).toBeNull();
  });

  it("keeps a metric absent from a published day a gap", () => {
    expect(seriesValue({ values: { likes: 3 } }, "views", true)).toBeNull();
  });

  it("passes a stored zero through as the measurement it is", () => {
    expect(seriesValue({ values: { views: 0 } }, "views")).toBe(0);
    expect(seriesValue({ values: { views: 0 } }, "views", true)).toBe(0);
  });
});

describe("hasReading", () => {
  it("is false for a range that published nothing, so the empty state still shows", () => {
    expect(hasReading([{ values: null }, { values: null }], "views")).toBe(false);
  });

  it("is false for a metric that was never collected", () => {
    expect(hasReading([{ values: { views: null } }, { values: { views: null } }], "views")).toBe(
      false,
    );
  });

  it("is true once any day carries a real number", () => {
    expect(hasReading([{ values: null }, { values: { views: 4 } }], "views")).toBe(true);
    expect(hasReading([{ values: { views: 0 } }], "views")).toBe(true);
  });
});
