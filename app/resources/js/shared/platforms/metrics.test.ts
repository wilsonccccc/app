import { describe, expect, it } from "vitest";
import { formatMetricLabel, formatMetricValue, metricIcon } from "@/shared/platforms/metrics";

describe("formatMetricValue", () => {
  it("renders a dash for missing values", () => {
    expect(formatMetricValue(null)).toBe("—");
  });

  it("renders small numbers plainly and large numbers compacted", () => {
    expect(formatMetricValue(999)).toBe("999");
    expect(formatMetricValue(1500)).toBe("1.5K");
    expect(formatMetricValue(2_000_000)).toBe("2M");
  });
});

describe("formatMetricLabel", () => {
  it("title-cases snake_case metric keys", () => {
    expect(formatMetricLabel("total_interactions")).toBe("Total Interactions");
    expect(formatMetricLabel("views")).toBe("Views");
  });
});

describe("metricIcon", () => {
  it("gives an unknown metric an icon rather than nothing", () => {
    expect(metricIcon("some_metric_the_server_invented")).toBe(metricIcon("another_invention"));
    expect(metricIcon("likes")).not.toBe(metricIcon("shares"));
  });
});
