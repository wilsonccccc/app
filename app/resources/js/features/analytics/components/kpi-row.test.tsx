// @vitest-environment jsdom

import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { TooltipProvider } from "@zilfu/ui/tooltip";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { AccountReport, MetricStatus, ReportInteractions, ReportTotal } from "../types";
import { KpiRow } from "./kpi-row";

vi.mock("../domain/share-image", async (importOriginal) => {
  const actual = await importOriginal<typeof import("../domain/share-image")>();

  return {
    ...actual,
    renderShareChartPng: vi.fn().mockResolvedValue(
      new File(["png"], "zilfu-likes-2026-07-31.png", {
        type: "image/png",
      }),
    ),
  };
});

afterEach(() => {
  Reflect.deleteProperty(navigator, "clipboard");
  vi.unstubAllGlobals();
});

function total(overrides: Partial<ReportTotal> = {}): ReportTotal {
  return {
    key: "likes",
    label: "Likes",
    unit: "actions",
    value: 100,
    previous: 80,
    change_pct: 25,
    change_unit: "percent",
    status: "ok",
    reason: null,
    remedy: null,
    ...overrides,
  };
}

function interactions(overrides: Partial<ReportInteractions> = {}): ReportInteractions {
  return {
    key: "interactions",
    label: "Interactions",
    definition: "Every interaction the platform counts on a post.",
    native: true,
    source: "native",
    components: ["total_interactions"],
    value: 1240,
    previous: 1000,
    change_pct: 24,
    change_unit: "percent",
    status: "ok",
    reason: null,
    remedy: null,
    ...overrides,
  };
}

function report(totals: ReportTotal[], score: ReportInteractions | null = null): AccountReport {
  return {
    account: {
      id: 7,
      social: "threads",
      display_name: "Atlas Coffee",
      handler: "@atlas",
      avatar: null,
      disconnected_at: null,
    },
    range: {
      from: "2026-07-01",
      to: "2026-07-31",
    },
    series: {
      metrics: ["likes"],
      points: [
        { date: "2026-07-01", posts: 1, values: { likes: 40 } },
        { date: "2026-07-02", posts: 1, values: { likes: 60 } },
      ],
    },
    basis: null,
    metrics: [
      {
        key: "likes",
        label: "Likes",
        definition: "People who liked the post.",
        scope: "post",
        status: totals[0]?.status ?? "ok",
      },
    ],
    totals,
    interactions: score,
    rates: [],
  } as unknown as AccountReport;
}

function renderKpis(totals: ReportTotal[], score: ReportInteractions | null = null) {
  return render(
    <TooltipProvider>
      <KpiRow report={report(totals, score)} />
    </TooltipProvider>,
  );
}

/** The provenance sentence lives in the tile's tooltip, so it needs the hover. */
async function detailFor(label: string): Promise<string> {
  await userEvent.hover(screen.getByLabelText(`What ${label} counts`));

  const tooltip = await screen.findByRole("tooltip");

  return tooltip.textContent ?? "";
}

describe("KpiRow", () => {
  it("shows a collected figure and its movement", () => {
    renderKpis([total()]);

    expect(screen.getByText("100")).toBeInTheDocument();
    expect(screen.getByText("25.0%")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Share Likes chart" })).toBeInTheDocument();
  });

  it("previews a branded image for the selected chart", async () => {
    renderKpis([total()]);

    await userEvent.click(screen.getByRole("button", { name: "Share Likes chart" }));

    expect(screen.getByRole("dialog", { name: "Share this result" })).toBeInTheDocument();
    expect(await screen.findByAltText("Share image preview for Likes")).toHaveAttribute(
      "src",
      expect.stringContaining("data:image/svg+xml"),
    );
    expect(screen.getByRole("button", { name: "Copy" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Download" })).toBeInTheDocument();
  });

  it("keeps a copied confirmation visible after the clipboard write finishes", async () => {
    const write = vi.fn().mockResolvedValue(undefined);

    Object.defineProperty(navigator, "clipboard", {
      configurable: true,
      value: { write },
    });
    vi.stubGlobal("ClipboardItem", vi.fn());

    renderKpis([total()]);
    await userEvent.click(screen.getByRole("button", { name: "Share Likes chart" }));
    await screen.findByAltText("Share image preview for Likes");
    await userEvent.click(screen.getByRole("button", { name: "Copy" }));

    expect(await screen.findByRole("button", { name: "Copied" })).toBeInTheDocument();
    expect(write).toHaveBeenCalledOnce();
  });

  it("keeps a quiet range shareable when the KPI is a valid zero", () => {
    const quietReport = report([total({ value: 0, previous: 100, change_pct: -100 })]);

    if (quietReport.series) {
      quietReport.series.points = [
        { date: "2026-07-01", posts: 0, values: null },
        { date: "2026-07-02", posts: 0, values: null },
      ];
    }

    render(
      <TooltipProvider>
        <KpiRow report={quietReport} />
      </TooltipProvider>,
    );

    expect(screen.getByText("0")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Share Likes chart" })).toBeInTheDocument();
  });

  /**
   * `ANALYTICS_DISABLED_SOCIALS` defaults to `x`, so in production every X
   * account is paused. The payload still carries the impressions and likes
   * collected before the pause — the REST API and MCP both print them — and
   * the page blanking all four tiles was the page alone disagreeing.
   */
  it("still shows a paused figure, with the caveat attached", () => {
    const paused: MetricStatus = "paused";

    renderKpis([total({ status: paused, reason: "social_disabled" })]);

    expect(screen.getByText("100")).toBeInTheDocument();
    expect(
      screen.getByLabelText("Likes: Collection is paused for this network."),
    ).toBeInTheDocument();
  });

  it("withholds a figure that was never collected, and says why", () => {
    renderKpis([
      total({
        value: null,
        previous: null,
        change_pct: null,
        status: "unavailable",
        reason: "permission_missing",
      }),
    ]);

    expect(screen.getByText("—")).toBeInTheDocument();
    expect(screen.queryByText("100")).not.toBeInTheDocument();
    expect(
      screen.getByLabelText("Likes: This connection is missing the permission it needs."),
    ).toBeInTheDocument();
  });

  /**
   * Instagram omits `total_interactions` for some media types, so `source`
   * changes with the range: one Reel in the week flips it to `mixed`. Gating the
   * tile on it meant the Interactions card was there one week, gone the
   * next and back the week after, with no banner and no em-dash — while the
   * figure sat in the payload the whole time and appeared in no other tile,
   * because Instagram's total is not a headline metric.
   */
  it.for(["native", "summed", "mixed"] as const)(
    "keeps the platform's own figure on screen when the range was scored %s",
    (source) => {
      renderKpis([total()], interactions({ source }));

      expect(screen.getByText("Interactions")).toBeInTheDocument();
      expect(screen.getByText("1.2K")).toBeInTheDocument();
    },
  );

  /**
   * A platform with no native total still carries the score in the payload — it
   * ranks posts and feeds the engagement rate — but it does not get a tile
   * naming a metric the network never publishes, beside the components already
   * shown as tiles of their own.
   */
  it("shows no tile where the platform publishes no total of its own", () => {
    renderKpis([total()], interactions({ native: false, source: "summed" }));

    expect(screen.queryByText("Interactions")).not.toBeInTheDocument();
    expect(screen.queryByText("1.2K")).not.toBeInTheDocument();
  });

  it("credits the platform for a figure it reported for every post", async () => {
    renderKpis([total()], interactions({ source: "native" }));

    expect(await detailFor("Interactions")).toContain(
      "Reported by the platform as a single figure.",
    );
  });

  it("names the parts it added up when the platform reported none of them", async () => {
    renderKpis(
      [total()],
      interactions({ source: "summed", components: ["likes", "comments", "saved", "shares"] }),
    );

    expect(await detailFor("Interactions")).toContain(
      "Summed from Likes, Comments, Saved, Shares.",
    );
  });

  /**
   * The union of keys behind a mixed range includes the platform's own total AND
   * the parts behind it, so the sentence says what happened instead of naming
   * addends a reader could add up to a figure that counts half the range twice.
   */
  it("says the range was scored both ways when it was", async () => {
    renderKpis(
      [total()],
      interactions({
        source: "mixed",
        components: ["total_interactions", "likes", "comments", "saved", "shares"],
      }),
    );

    const detail = await detailFor("Interactions");

    expect(detail).toContain("Reported by the platform for some of these posts");
    expect(detail).toContain("summed from the interaction metrics for the rest");
    expect(detail).not.toContain("Summed from Interactions");
  });
});
