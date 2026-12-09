import { InfoIcon } from "lucide-react";
import { useMemo } from "react";
import { formatMetricLabel, formatMetricValue } from "@/shared/platforms/metrics";
import { platformNetworkName } from "@/shared/platforms/registry";
import { ANALYTICS_CHART_COLOR, ANALYTICS_SHARE_CHART_COLOR } from "../domain/chart-style";
import { formatChange, formatRate, reasonLabel, servesValue } from "../domain/format";
import { chartOptions, hasReading, seriesValue } from "../domain/series";
import { shareAvatarUrl } from "../domain/share-image";
import type { AccountReport, MetricStatus, ReportInteractions } from "../types";
import { SeriesChart } from "./series-chart";
import { ShareChartDialog } from "./share-chart-dialog";
import { STAT_GRID, StatCard, type StatChange } from "./stat-card";

/**
 * Movement is only worth drawing when there is some — and the report only
 * computes it from periods it was willing to serve, so a paused metric's
 * delta is as real as the two totals it was subtracted from.
 */
function toChange(
  value: number | null,
  unit: "percent" | "percentage_points",
  status: MetricStatus,
): StatChange | null {
  if (!servesValue(status) || value === null || value === 0) {
    return null;
  }

  return {
    text: formatChange(value, unit),
    direction: value > 0 ? "up" : "down",
    arrow: true,
  };
}

/**
 * How this range's interaction figure was arrived at.
 *
 * All three branches are reachable, because the card is gated on the platform's
 * `native` declaration rather than on the range: an Instagram range can be any
 * of them. `mixed` is the sentence the old two-way branch could not say — the
 * platform reported the total for some of these posts and not for others, so
 * neither "reported by the platform" nor "summed from …" describes the number on
 * the card. It deliberately does not list the components: under `mixed` that
 * list is the union of the platform's own total AND the parts behind it, and
 * naming them as the addends invites a reader to add them up and get a figure
 * that counts half the range twice.
 */
function interactionsDetail(interactions: ReportInteractions): string {
  if (interactions.source === "native") {
    return "Reported by the platform as a single figure.";
  }

  if (interactions.source === "mixed") {
    return "Reported by the platform for some of these posts; summed from the interaction metrics for the rest.";
  }

  return `Summed from ${interactions.components.map(formatMetricLabel).join(", ")}.`;
}

/**
 * A metric that was never collected shows an em-dash and says why, never a
 * zero. A metric that was collected and then frozen shows what was collected,
 * and says that too — see `servesValue`.
 *
 * The five hardcoded cross-platform hint strings this replaces described pooled
 * metrics that no longer exist. Each tile now carries the platform's own
 * definition, straight from the catalogue that produced the number.
 */
export function KpiRow({ report }: { report: AccountReport }) {
  const points = report.series?.points ?? [];
  const color = ANALYTICS_CHART_COLOR;

  /**
   * Every metric with a line worth drawing, keyed for lookup.
   *
   * The chartable set is wider than the headline set the KPI figures come from
   * — Threads charts quotes and shares, and neither is a headline metric — so
   * the extras get tiles of their own below rather than being dropped along
   * with the selector that used to reach them.
   */
  const chartable = useMemo(() => {
    const map = new Map<string, { label: string; value: number | null }>();

    for (const option of chartOptions(report)) {
      map.set(option.key, { label: option.label, value: option.value });
    }

    return map;
  }, [report]);

  const chartFor = (key: string) => {
    return chartable.has(key) ? (
      <SeriesChart
        points={points}
        metricKey={key}
        label={chartable.get(key)?.label ?? key}
        color={color}
        variant="area"
        /**
         * A day nothing was published on is drawn as zero rather than as a hole
         * in the fill. That is a statement of fact — the day's cohort is empty,
         * so it really did earn nothing. The reading the payload cannot support,
         * a metric the platform refused on a day that did publish, stays a gap.
         */
        zeroFillQuietDays
      />
    ) : null;
  };

  const definitions = useMemo(() => {
    const map = new Map<string, string>();

    for (const metric of report.metrics) {
      if (metric.scope === "post" && !map.has(metric.key)) {
        map.set(metric.key, metric.definition);
      }
    }

    return map;
  }, [report.metrics]);

  const { totals, interactions, rates } = report;

  const shareAction = (key: string, label: string, value: string, change: StatChange | null) => {
    const hasSeries = hasReading(points, key);

    return (
      <ShareChartDialog
        image={{
          accountName: report.account.display_name,
          accountHandle: report.account.handler,
          avatarUrl: shareAvatarUrl(report.account),
          platformName: platformNetworkName(report.account.social),
          metricLabel: label,
          metricValue: value,
          trend: change,
          from: report.range.from,
          to: report.range.to,
          color: ANALYTICS_SHARE_CHART_COLOR,
          values: points.map((point) => {
            return seriesValue(point, key, hasSeries);
          }),
          variant: "area",
        }}
      />
    );
  };

  const headlineKeys = useMemo(() => {
    return new Set(
      totals.map((total) => {
        return total.key;
      }),
    );
  }, [totals]);

  /**
   * The aggregate is only shown where the platform publishes one, which is what
   * `native` says: it is a property of the network, identical in every range.
   *
   * Instagram reports `total_interactions` and calls it Interactions, so that
   * tile carries the network's own word for its own figure. Everywhere else
   * there is no such metric — Zilfu adds the parts up — and a tile labelled
   * "Interactions" put a coined name beside the real ones, on top of components
   * already shown as their own tiles two inches to the left. The sum still
   * exists in the payload because it is what ranks top posts and feeds the
   * engagement rate; it just does not get to pose as a metric the network
   * reports.
   *
   * Gating on `source` instead made the tile flicker between weeks: `source`
   * describes the range, and Instagram omits its total for some media types, so
   * one Reel flipped it to `summed`/`mixed` and the card vanished with no
   * explanation while the figure was still in the payload. How the range was
   * scored belongs in the tooltip, not in whether the card exists.
   */
  const showInteractions = interactions !== null && interactions.native;

  if (totals.length === 0 && !showInteractions && rates.length === 0) {
    return null;
  }

  /** Chartable metrics with no headline tile of their own, in catalogue order. */
  const extras = [...chartable.entries()].filter(([key]) => {
    return !headlineKeys.has(key);
  });

  return (
    <div className="flex flex-col gap-4">
      <div className={STAT_GRID}>
        {totals.map((total) => {
          const value = servesValue(total.status) ? formatMetricValue(total.value) : "—";
          const change = toChange(total.change_pct, "percent", total.status);

          return (
            <StatCard
              key={total.key}
              label={total.label}
              value={value}
              definition={definitions.get(total.key) ?? total.label}
              change={change}
              action={
                servesValue(total.status)
                  ? shareAction(total.key, total.label, value, change)
                  : undefined
              }
              note={total.status === "ok" ? null : (reasonLabel(total.reason) ?? "Unavailable")}
              chart={servesValue(total.status) ? chartFor(total.key) : null}
            />
          );
        })}

        {extras.map(([key, option]) => {
          return (
            <StatCard
              key={key}
              label={option.label}
              value={formatMetricValue(option.value)}
              action={shareAction(key, option.label, formatMetricValue(option.value), null)}
              definition={definitions.get(key) ?? option.label}
              /**
               * No movement figure: the report only computes a previous-period
               * comparison for the metrics it leads with, so a delta here would
               * have to be invented.
               */
              chart={chartFor(key)}
            />
          );
        })}

        {showInteractions && interactions !== null && (
          <StatCard
            label={interactions.label}
            value={servesValue(interactions.status) ? formatMetricValue(interactions.value) : "—"}
            definition={interactions.definition}
            detail={interactionsDetail(interactions)}
            change={toChange(interactions.change_pct, "percent", interactions.status)}
            action={
              servesValue(interactions.status)
                ? shareAction(
                    interactions.key,
                    interactions.label,
                    formatMetricValue(interactions.value),
                    toChange(interactions.change_pct, "percent", interactions.status),
                  )
                : undefined
            }
            note={
              interactions.status === "ok"
                ? null
                : (reasonLabel(interactions.reason) ?? "Unavailable")
            }
            chart={servesValue(interactions.status) ? chartFor(interactions.key) : null}
          />
        )}

        {rates.map((rate) => {
          return (
            <StatCard
              key={rate.key}
              label={rate.label}
              value={servesValue(rate.status) ? formatRate(rate.value) : "—"}
              definition={rate.definition}
              detail={
                rate.per_post_mean === null
                  ? `Pooled over ${rate.denominator_label ?? rate.denominator_key}.`
                  : `Pooled over the period. Averaged per post it is ${formatRate(rate.per_post_mean)}.`
              }
              change={toChange(rate.change_pp, "percentage_points", rate.status)}
              note={rate.status === "ok" ? null : (reasonLabel(rate.reason) ?? "Unavailable")}
            />
          );
        })}
      </div>

      {report.basis?.comparison_immature && (
        <p className="flex items-start gap-2 text-xs text-muted-foreground">
          <InfoIcon className="mt-0.5 size-3.5 shrink-0" />
          This range ends recently, so its posts have had less time to earn than the ones they are
          compared against. Expect the movement figures to read low.
        </p>
      )}
    </div>
  );
}
