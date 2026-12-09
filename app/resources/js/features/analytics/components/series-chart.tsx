import { ChartContainer, ChartTooltip, ChartTooltipContent } from "@zilfu/ui/chart";
import { useId, useMemo } from "react";
import { Area, ComposedChart, XAxis, YAxis } from "recharts";
import { formatShortDate } from "@/shared/lib/dates";
import { anchorsAtZero, hasReading, seriesValue, type SeriesVariant } from "../domain/series";

export type SeriesPoint = { date: string; values: Record<string, number | null> | null };

/**
 * One metric's shape, sized to sit inside a stat card.
 *
 * It carries no axes, no grid and no legend on purpose. These are small
 * multiples: six of them share a screen, each on its own scale — 23.2K views
 * beside 9 likes — so a y-axis per card would be six different rulers competing
 * for the eye, and one shared ruler would be a lie. The magnitude is already on
 * the card, in the figure above the chart; the shape is what the chart adds,
 * and the tooltip carries the individual days.
 *
 * The axis is still anchored, invisibly: an area encodes its value as height
 * from the baseline, so letting recharts auto-scale the floor would make a
 * flat-but-nonzero week look like a mountain range. `anchorsAtZero` is what
 * keeps the geometry honest whether or not anyone can see the ticks.
 */
export function SeriesChart({
  points,
  metricKey,
  label,
  color,
  variant,
  connectNulls = false,
  zeroFillQuietDays = false,
}: {
  points: SeriesPoint[];
  metricKey: string;
  label: string;
  color: string;
  variant: SeriesVariant;
  connectNulls?: boolean;
  zeroFillQuietDays?: boolean;
}) {
  /** Each card draws its own gradient; a shared id would leak one fill into the rest. */
  const gradientId = useId();

  const data = useMemo(() => {
    return points.map((point) => {
      return {
        date: point.date,
        value: seriesValue(point, metricKey, zeroFillQuietDays),
      };
    });
  }, [points, metricKey, zeroFillQuietDays]);

  /**
   * Asked of the payload rather than of the plotted values: zero-filling would
   * otherwise turn a range that published nothing at all into a measured flat
   * line along the baseline.
   */
  if (!hasReading(points, metricKey)) {
    return null;
  }

  const nonNull = data.filter((point) => {
    return point.value !== null;
  }).length;

  /**
   * A day whose neighbours are both gaps draws a zero-length segment, which
   * paints nothing at all. Dots go on whenever the series has a gap, so those
   * isolated days stay visible, and a single reading needs one because a
   * dotless stroke needs two points to paint.
   */
  const dot = (!connectNulls && nonNull < data.length) || nonNull < 2 ? { r: 2 } : false;

  const config = { value: { label, color } };

  return (
    <ChartContainer config={config} className="h-16 w-full">
      {/* ChartContainer supplies the ResponsiveContainer; a second one nests to zero height. */}
      <ComposedChart data={data} margin={{ top: 4, right: 2, bottom: 0, left: 2 }}>
        {/**
         * Hidden, but not optional: the tooltip takes its label from the
         * category axis, so with no XAxis declared recharts hands the formatter
         * the row index instead of the date and every tooltip reads "Invalid
         * DateTime".
         */}
        <XAxis dataKey="date" hide />
        <YAxis hide domain={anchorsAtZero(variant) ? [0, "auto"] : ["auto", "auto"]} />
        <ChartTooltip
          cursor={false}
          content={<ChartTooltipContent labelFormatter={formatShortDate} />}
        />
        {/**
         * The gradient and the Area are siblings rather than one fragment, and
         * must stay that way. Recharts finds its graphical children by walking
         * `children` through a `toArray` that unwraps fragments via react-is —
         * but it bundles react-is 18, whose `isFragment` tests for the
         * `react.element` marker React 19 renamed to
         * `react.transitional.element`. It returns false, the fragment is
         * never unwrapped, and the Area inside it is simply never found: the
         * card draws nothing, with no error anywhere.
         */}
        <defs>
          <linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stopColor={color} stopOpacity={0.3} />
            <stop offset="100%" stopColor={color} stopOpacity={0.02} />
          </linearGradient>
        </defs>
        <Area
          dataKey="value"
          name={label}
          type="monotone"
          stroke={color}
          strokeWidth={1.5}
          fill={`url(#${gradientId})`}
          baseValue={variant === "line" ? "dataMin" : 0}
          dot={dot}
          activeDot={{ r: 3 }}
          connectNulls={connectNulls}
        />
      </ComposedChart>
    </ChartContainer>
  );
}
