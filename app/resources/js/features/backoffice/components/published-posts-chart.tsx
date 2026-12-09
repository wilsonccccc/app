import { Card, CardContent } from "@zilfu/ui/card";
import { ChartContainer, ChartTooltip } from "@zilfu/ui/chart";
import { useMemo } from "react";
import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from "recharts";
import { formatShortDate } from "@/shared/lib/dates";
import { useSocials } from "@/shared/platforms/use-socials";
import { postStatuses } from "../post-statuses";
import type { BackofficePublishedDay } from "../types";

const config = Object.fromEntries(
  postStatuses.map((status) => {
    return [`status_${status.value}`, { label: status.label, color: status.color }];
  }),
);

function PublishedDayTooltip({ active, payload }: React.ComponentProps<typeof ChartTooltip>) {
  const { socials } = useSocials();
  const day = payload?.[0]?.payload as BackofficePublishedDay | undefined;

  if (!active || !day) {
    return null;
  }

  return (
    <div className="grid min-w-44 items-start gap-1.5 rounded-lg border border-border/50 bg-background px-2.5 py-1.5 text-xs shadow-xl">
      <div className="font-medium">{formatShortDate(day.date)}</div>

      <div className="flex items-center justify-between gap-3 leading-none">
        <span className="text-muted-foreground">Total posts</span>
        <span className="font-mono font-medium text-foreground tabular-nums">
          {day.count.toLocaleString()}
        </span>
      </div>

      {postStatuses.map((status) => {
        return (
          <div key={status.value} className="flex items-center justify-between gap-3">
            <span className="flex items-center gap-2">
              <span className="size-2 rounded-full" style={{ backgroundColor: status.color }} />
              {status.label}
            </span>
            <span className="font-mono">{day.statuses[`status_${status.value}`] ?? 0}</span>
          </div>
        );
      })}

      {day.socials.length > 0 && (
        <div className="grid gap-1.5 border-t border-border/50 pt-1.5">
          {day.socials.map((entry) => {
            const social = socials.find((platform) => {
              return platform.id === entry.social;
            });

            return (
              <div key={entry.social} className="flex items-center gap-2 leading-none">
                {social ? (
                  <social.icon className={`size-3 shrink-0 ${social.color}`} />
                ) : (
                  <span className="size-3 shrink-0" />
                )}
                <div className="flex flex-1 items-center justify-between gap-3">
                  <span className="text-muted-foreground capitalize">
                    {social?.name ?? entry.social}
                  </span>
                  <span className="font-mono font-medium text-foreground tabular-nums">
                    {entry.count.toLocaleString()}
                  </span>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}

export function PublishedPostsChart({
  days,
  statuses,
}: {
  days: BackofficePublishedDay[];
  statuses: number[];
}) {
  const total = useMemo(() => {
    return days.reduce((sum, day) => {
      return sum + day.count;
    }, 0);
  }, [days]);

  return (
    <Card>
      <CardContent className="flex flex-col gap-5">
        <div className="flex flex-col gap-1.5">
          <span className="text-[10px] font-semibold tracking-[0.1em] text-muted-foreground uppercase">
            Posts by status
          </span>
          <span className="flex items-baseline gap-2">
            <span className="font-mono text-3xl leading-none font-semibold">
              {total.toLocaleString()}
            </span>
            <span className="text-xs text-muted-foreground">across {days.length} days (UTC)</span>
          </span>
        </div>

        <div className="flex flex-wrap gap-x-4 gap-y-2 text-xs">
          {postStatuses
            .filter((status) => {
              return statuses.includes(status.value);
            })
            .map((status) => {
              return (
                <span key={status.value} className="flex items-center gap-2">
                  <span className="size-2 rounded-full" style={{ backgroundColor: status.color }} />
                  {status.label}
                </span>
              );
            })}
        </div>
        {total === 0 ? (
          <p className="py-12 text-center text-sm text-muted-foreground">
            No posts match these filters.
          </p>
        ) : (
          <ChartContainer config={config} className="h-72 w-full">
            <BarChart data={days} accessibilityLayer barCategoryGap={2}>
              <CartesianGrid vertical={false} />
              <XAxis
                dataKey="date"
                tickLine={false}
                axisLine={false}
                tickMargin={8}
                minTickGap={24}
                tickFormatter={formatShortDate}
              />
              <YAxis
                tickLine={false}
                axisLine={false}
                width={40}
                domain={[0, "auto"]}
                allowDecimals={false}
              />
              <ChartTooltip content={<PublishedDayTooltip />} />
              {postStatuses
                .filter((status) => {
                  return statuses.includes(status.value);
                })
                .map((status) => {
                  return (
                    <Bar
                      key={status.value}
                      dataKey={`statuses.status_${status.value}`}
                      name={status.label}
                      fill={status.color}
                      stackId="posts"
                      maxBarSize={32}
                    />
                  );
                })}
            </BarChart>
          </ChartContainer>
        )}
      </CardContent>
    </Card>
  );
}
