import { Card, CardContent } from "@zilfu/ui/card";
import { formatMetricValue } from "@/shared/platforms/metrics";
import { platformNetworkName } from "@/shared/platforms/registry";
import { ANALYTICS_CHART_COLOR, ANALYTICS_SHARE_CHART_COLOR } from "../domain/chart-style";
import { shareAvatarUrl } from "../domain/share-image";
import type { AccountReport } from "../types";
import { SeriesChart } from "./series-chart";
import { ShareChartDialog } from "./share-chart-dialog";
import { STAT_GRID, StatCard } from "./stat-card";

/**
 * The account's standing figures, each with its own history beneath it.
 *
 * Small multiples rather than one chart with a selector, and that is not only
 * for consistency with Performance: these metrics live on wildly different
 * scales — a Pinterest profile reports 41,000 monthly views beside 200 boards —
 * so any shared axis pins the smaller series flat against the baseline. A chart
 * per metric is the only honest way to show them at once.
 *
 * Movement is an absolute delta in the metric's own unit, not a percentage:
 * these are levels, and "+66 followers" is a fact a reader can check, where
 * "+5.5%" of a follower count is a number they have to unpick.
 *
 * Gaps between snapshots are bridged rather than broken: a day the sync did not
 * run is missing evidence, not a day the account had no followers. That is the
 * opposite of the Performance grid, where an empty day is a real zero.
 */
export function AudienceStats({ report }: { report: AccountReport }) {
  const { audience } = report;

  if (!audience.supported) {
    return (
      <Card>
        <CardContent>
          <p className="py-12 text-center text-sm text-muted-foreground">
            This network exposes no audience history for this account, so there is nothing to track
            over time.
          </p>
        </CardContent>
      </Card>
    );
  }

  if (audience.metrics.length === 0 || audience.latest === null) {
    return (
      <Card>
        <CardContent>
          <p className="py-12 text-center text-sm text-muted-foreground">
            Audience history starts with the next analytics sync — check back tomorrow.
          </p>
        </CardContent>
      </Card>
    );
  }

  const color = ANALYTICS_CHART_COLOR;

  return (
    <div className={STAT_GRID}>
      {audience.metrics.map((key) => {
        const change = audience.change?.[key];
        const label = audience.labels?.[key] ?? key;
        const value = formatMetricValue(audience.latest?.values[key] ?? null);

        const statChange =
          change === undefined || change === 0
            ? null
            : {
                text: `${change > 0 ? "+" : "−"}${formatMetricValue(Math.abs(change))}`,
                direction: change > 0 ? ("up" as const) : ("down" as const),
              };

        return (
          <StatCard
            key={key}
            label={label}
            value={value}
            change={statChange}
            action={
              <ShareChartDialog
                image={{
                  accountName: report.account.display_name,
                  accountHandle: report.account.handler,
                  avatarUrl: shareAvatarUrl(report.account),
                  platformName: platformNetworkName(report.account.social),
                  metricLabel: label,
                  metricValue: value,
                  trend: statChange,
                  from: report.range.from,
                  to: report.range.to,
                  color: ANALYTICS_SHARE_CHART_COLOR,
                  values: audience.points.map((point) => {
                    return point.values[key] ?? null;
                  }),
                  variant: "line",
                }}
              />
            }
            chart={
              <SeriesChart
                points={audience.points}
                metricKey={key}
                label={label}
                color={color}
                variant="line"
                connectNulls
              />
            }
          />
        );
      })}
    </div>
  );
}
