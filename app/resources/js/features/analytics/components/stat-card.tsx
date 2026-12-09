import { Card } from "@zilfu/ui/card";
import { Tooltip, TooltipContent, TooltipItem, TooltipTrigger } from "@zilfu/ui/tooltip";
import { InfoIcon, MoveDownRightIcon, MoveUpRightIcon } from "lucide-react";

export type StatChange = {
  text: string;
  direction: "up" | "down";
  /** Percentages get a trend arrow; absolute deltas already carry a sign. */
  arrow?: boolean;
};

/**
 * One grid, shared by every stat block on the page, so the tiles cannot drift
 * apart. Three across, because each tile now carries a chart as well as a
 * figure and four of those on a laptop leaves the shapes too narrow to read.
 */
export const STAT_GRID = "grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3";

/**
 * One figure, its movement, and an optional explanation behind an info badge.
 *
 * Post metrics and audience metrics had grown two separate implementations of
 * this tile that disagreed on padding and type scale, so the same page showed
 * the same kind of number at two sizes. They are one component now — the size
 * is not a per-caller decision.
 */
export function StatCard({
  label,
  value,
  change,
  action,
  definition,
  detail,
  note,
  chart,
}: {
  label: string;
  value: string;
  change?: StatChange | null;
  /** A compact card-level action, such as exporting the chart as an image. */
  action?: React.ReactNode;
  /** Shown in the info tooltip; the badge only renders when this is present. */
  definition?: string | null;
  /** Extra provenance for the tooltip — how the figure was arrived at. */
  detail?: string | null;
  /**
   * The caveat on the figure — missing, or collected and since frozen. It
   * reads in the tooltip, not on the card face: the same sentence printed
   * under every affected tile repeated itself four times on one screen,
   * directly beneath a banner already saying it once and offering the fix.
   *
   * It is also the trigger's accessible name, because a paused metric shows
   * its number and the old "Why {label} is unavailable" then contradicted the
   * figure an inch below it.
   */
  note?: string | null;
  /**
   * The metric's shape over the range, under the figure.
   *
   * Optional because not every tile has one to draw: a rate is computed from
   * two series rather than being one, and a metric the platform never reported
   * has nothing to plot. Those tiles are the same tile, minus the chart.
   */
  chart?: React.ReactNode;
}) {
  return (
    <Card className="gap-2 p-4 text-left">
      <span className="flex items-start justify-between gap-2">
        <span className="text-[10px] font-semibold tracking-[0.1em] text-muted-foreground uppercase">
          {label}
        </span>

        <span className="flex items-center gap-2.5">
          {action}
          {(definition || note) && (
            <Tooltip>
              <TooltipTrigger asChild>
                <button
                  type="button"
                  aria-label={note ? `${label}: ${note}` : `What ${label} counts`}
                  className={`-m-1 shrink-0 rounded-full p-1 transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${
                    note ? "text-muted-foreground" : "text-muted-foreground/60"
                  }`}
                >
                  <InfoIcon className="size-3.5" />
                </button>
              </TooltipTrigger>
              <TooltipContent rich side="bottom">
                <TooltipItem term={label}>
                  {definition && <span>{definition}</span>}
                  {note ? <span>{note}</span> : detail && <span>{detail}</span>}
                </TooltipItem>
              </TooltipContent>
            </Tooltip>
          )}
        </span>
      </span>

      <span className="flex items-baseline gap-2">
        <span className="font-mono text-2xl leading-none font-semibold tabular-nums">{value}</span>
        {change && (
          <span
            className={`inline-flex items-center gap-0.5 text-xs font-medium tabular-nums ${
              change.direction === "up"
                ? "text-emerald-600 dark:text-emerald-400"
                : "text-red-600 dark:text-red-400"
            }`}
          >
            {change.arrow &&
              (change.direction === "up" ? (
                <MoveUpRightIcon className="size-3" />
              ) : (
                <MoveDownRightIcon className="size-3" />
              ))}
            {change.text}
          </span>
        )}
      </span>

      {chart}
    </Card>
  );
}
