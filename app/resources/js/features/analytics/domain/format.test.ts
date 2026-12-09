import { describe, expect, it } from "vitest";
import {
  ANALYTICS_RELOAD_PROPS,
  carriedSort,
  exportUrl,
  formatChange,
  formatRate,
  postsUrl,
  reasonLabel,
  servesValue,
} from "./format";

describe("exportUrl", () => {
  it("carries the single selected account, not a legacy account_ids list", () => {
    expect(exportUrl("2026-07-01", "2026-07-31", 7)).toBe(
      "/analytics/export?from=2026-07-01&to=2026-07-31&account_id=7",
    );
  });

  it("omits the account when there is none to send", () => {
    expect(exportUrl("2026-07-01", "2026-07-31", null)).toBe(
      "/analytics/export?from=2026-07-01&to=2026-07-31",
    );
    expect(exportUrl()).toBe("/analytics/export");
  });
});

describe("ANALYTICS_RELOAD_PROPS", () => {
  // The pickers rewrite each other's query params, so a prop missing here comes
  // back stale: omitting account_id is what reset the picker on a range change.
  it("includes the plain props as well as the deferred ones", () => {
    expect(ANALYTICS_RELOAD_PROPS).toContain("account_id");
    expect(ANALYTICS_RELOAD_PROPS).toContain("from");
    expect(ANALYTICS_RELOAD_PROPS).toContain("to");
    expect(ANALYTICS_RELOAD_PROPS).toContain("report");
    expect(ANALYTICS_RELOAD_PROPS).toContain("posts");
  });
});

describe("postsUrl", () => {
  // The table reloads one prop, but the view has to be linkable: a sort and a
  // page kept in component state alone vanish on refresh and cannot be shared.
  it("puts the whole view in the query string", () => {
    expect(
      postsUrl({
        accountId: 7,
        from: "2026-07-01",
        to: "2026-07-31",
        sort: "saves",
        direction: "asc",
        page: 3,
      }),
    ).toBe("/analytics?account_id=7&from=2026-07-01&to=2026-07-31&sort=saves&dir=asc&page=3");
  });
});

describe("carriedSort", () => {
  // The ordering is the reader's and survives a range change; the page number
  // is the range's and cannot — page 7 of a window that now holds two is empty.
  it("carries the ordering forward and leaves the page behind", () => {
    expect(carriedSort("?account_id=7&sort=saves&dir=asc&page=7")).toEqual({
      sort: "saves",
      dir: "asc",
    });
  });

  it("carries nothing when the URL says nothing", () => {
    expect(carriedSort("")).toEqual({});
    expect(carriedSort("?from=2026-07-01")).toEqual({});
  });
});

describe("reasonLabel", () => {
  it("phrases a known reason", () => {
    expect(reasonLabel("permission_missing")).toContain("permission");
  });

  it("degrades to readable text for a reason it has no copy for", () => {
    expect(reasonLabel("some_new_reason")).toBe("some new reason");
    expect(reasonLabel(null)).toBeNull();
  });
});

describe("servesValue", () => {
  // The mirror of MetricStatus::servesValue() in PHP. ANALYTICS_DISABLED_SOCIALS
  // pauses every X account in production, and blanking those tiles hid history
  // the REST API and MCP were both still serving from the same payload.
  it("keeps showing a paused figure, because it was collected before the pause", () => {
    expect(servesValue("paused")).toBe(true);
  });

  it("shows a collected figure and withholds one that never was", () => {
    expect(servesValue("ok")).toBe(true);
    expect(servesValue("unavailable")).toBe(false);
  });
});

describe("formatRate", () => {
  it("refuses to print a rate it was not given", () => {
    expect(formatRate(null)).toBe("—");
    expect(formatRate(1.5)).toBe("1.50%");
  });
});

describe("formatChange", () => {
  it("moves counts in percent and rates in percentage points", () => {
    expect(formatChange(-12.4, "percent")).toBe("12.4%");
    expect(formatChange(240, "percent")).toBe("240%");
    expect(formatChange(-2, "percentage_points")).toBe("2.00 pp");
  });
});
