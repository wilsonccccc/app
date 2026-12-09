import type { AccountReport, ReportMetric, ReportSeriesPoint } from "../types";
import { servesValue } from "./format";

/** A metric offered in the chart's selector, with the figure shown above its line. */
export type ChartOption = {
  key: string;
  label: string;
  value: number | null;
};

/**
 * The range figure for one metric, summed from the very points the line is
 * drawn from.
 *
 * It deliberately does not read `report.totals`. Totals only cover the
 * headline metrics, while the selector offers the wider chartable set, so
 * looking the figure up there printed an em-dash — the payload's word for "not
 * collected" — above a fully drawn Instagram Reach or Threads Quotes line.
 * Summing the series instead means the number can never disagree with the
 * shape beneath it.
 *
 * A null day is a gap, never a zero, so it is skipped. The two nulls the
 * payload sends are different facts and are read as such: a day carrying no
 * `values` at all published nothing, while a day that carries `values` with
 * this key null published something the metric was not collected for.
 *
 * So a metric null on every day that had posts stays null — it was never
 * collected, and "—" is the honest reading. A range where nothing was
 * published at all sums to 0, because there is nothing to add rather than
 * nothing to trust: the KPI tile an inch above prints 0 and the API returns 0
 * for the same metric, and a quiet week must not read as a broken one.
 */
export function seriesTotal(points: ReportSeriesPoint[], key: string): number | null {
  let total: number | null = null;
  let quiet = points.length > 0;

  for (const point of points) {
    if (point.values === null) {
      continue;
    }

    quiet = false;

    const value = point.values[key];

    if (value === undefined || value === null) {
      continue;
    }

    total = (total ?? 0) + value;
  }

  return total ?? (quiet ? 0 : null);
}

/**
 * What the chart lets the reader pick between.
 *
 * A metric the report could not collect is null on every day, so offering it
 * would advertise a line that can never draw. One whose collection is merely
 * paused still has its stored history and stays on the list — its KPI card
 * carries the caveat.
 */
export function chartOptions(report: AccountReport): ChartOption[] {
  const byKey = new Map<string, ReportMetric>();

  for (const metric of report.metrics) {
    if (metric.scope === "post" && !byKey.has(metric.key)) {
      byKey.set(metric.key, metric);
    }
  }

  const points = report.series?.points ?? [];

  return (report.series?.metrics ?? [])
    .filter((key) => {
      return servesValue(byKey.get(key)?.status ?? "ok");
    })
    .map((key) => {
      return {
        key,
        label: byKey.get(key)?.label ?? key,
        value: seriesTotal(points, key),
      };
    });
}

/**
 * Which mark the series is drawn with, chosen by what the numbers ARE.
 *
 * `area` is for a per-day cohort — the posts published that day, and what they
 * have earned since. The quantity is the filled height, and a day with nothing
 * published is a real zero, so the fill may touch the baseline and mean it.
 *
 * `line` is for a standing level such as a follower count, which exists on every
 * day between two snapshots whether or not anyone measured it. Its floor
 * auto-scales, which is the only way a narrow domain reads at all: followers
 * moving 1,230 to 1,296 is a visible slope on an auto-scaled line and a
 * pixel-thin wobble against a zero floor.
 */
export type SeriesVariant = "line" | "area";

/**
 * Whether the y-axis floor is pinned to zero rather than auto-scaled.
 *
 * An area encodes its value as height from the baseline, so it is only readable
 * against a zero floor: auto-scale it and 18 views looks like a fraction of 20
 * rather than of 200. A line encodes position, so it may auto-scale — and must,
 * to show movement inside a narrow domain.
 *
 * It still matters where no ticks are drawn. The cards hide their axis, but the
 * domain is what the shape is drawn against either way.
 */
export function anchorsAtZero(variant: SeriesVariant): boolean {
  return variant === "area";
}

/**
 * The number a day contributes to the chart, or null for a genuine gap.
 *
 * The payload sends two different nulls and they are not interchangeable.
 * `values: null` is a day nothing was published on — the cohort is empty, so
 * every metric on it really did earn zero, and drawing that as zero states a
 * fact. A null *inside* `values` is a metric that could not be collected on a
 * day that did publish: the posts may have earned anything at all, and the
 * whole health system exists to stop that reading as a confident zero under a
 * card already saying the metric is unavailable.
 *
 * So `zeroFillQuietDays` closes the first kind of gap only. The second stays a
 * gap whatever the caller asks for.
 */
export function seriesValue(
  point: { values: Record<string, number | null> | null },
  key: string,
  zeroFillQuietDays = false,
): number | null {
  if (point.values === null) {
    return zeroFillQuietDays ? 0 : null;
  }

  return point.values[key] ?? null;
}

/**
 * Whether any day in the range carries a real reading.
 *
 * Asked of the payload rather than of the plotted values, because zero-filling
 * makes a range where nothing was published at all look like a fully measured
 * flat line at zero. That range has an empty state to show instead, and it must
 * not be reachable by turning a fill on.
 */
export function hasReading(
  points: { values: Record<string, number | null> | null }[],
  key: string,
): boolean {
  return points.some((point) => {
    return seriesValue(point, key) !== null;
  });
}
