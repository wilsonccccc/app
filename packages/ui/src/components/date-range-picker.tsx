import { format } from "date-fns";
import { CalendarIcon } from "lucide-react";
import { useEffect, useState } from "react";
import type { DateRange } from "react-day-picker";
import { monthToDate, parseDay, presetRange, upcomingRange, weekToDate } from "../lib/date-range";
import { cn } from "../lib/utils";
import { Button } from "./button";
import { Calendar } from "./calendar";
import { Popover, PopoverContent, PopoverTrigger } from "./popover";

export interface SelectedDateRange {
  from: string;
  to: string;
}

interface Props extends SelectedDateRange {
  timezone: string;
  onChange: (range: SelectedDateRange) => void;
  maxDate?: string;
  className?: string;
  size?: "sm" | "default";
  align?: "start" | "center" | "end";
  includeFuturePresets?: boolean;
}

const PAST_PRESETS: Array<{ label: string; range: (timezone: string) => SelectedDateRange }> = [
  {
    label: "Last 7 days",
    range: (timezone) => {
      return presetRange(7, timezone);
    },
  },
  {
    label: "Last 30 days",
    range: (timezone) => {
      return presetRange(30, timezone);
    },
  },
  {
    label: "Last 90 days",
    range: (timezone) => {
      return presetRange(90, timezone);
    },
  },
];

const CALENDAR_PRESETS: Array<{
  label: string;
  range: (timezone: string) => SelectedDateRange;
}> = [
  { label: "This week", range: weekToDate },
  { label: "This month", range: monthToDate },
];

const FUTURE_PRESETS: Array<{
  label: string;
  range: (timezone: string) => SelectedDateRange;
}> = [
  {
    label: "Next 7 days",
    range: (timezone) => {
      return upcomingRange(7, timezone);
    },
  },
  {
    label: "Next 30 days",
    range: (timezone) => {
      return upcomingRange(30, timezone);
    },
  },
];

function formatRangeLabel(from: Date, to: Date): string {
  return `${format(from, "LLL d, y")} – ${format(to, "LLL d, y")}`;
}

export function DateRangePicker({
  from,
  to,
  timezone,
  onChange,
  maxDate,
  className,
  size = "default",
  align = "start",
  includeFuturePresets = false,
}: Props) {
  const [open, setOpen] = useState(false);

  const [range, setRange] = useState<DateRange | undefined>({
    from: parseDay(from),
    to: parseDay(to),
  });

  useEffect(() => {
    setRange({ from: parseDay(from), to: parseDay(to) });
  }, [from, to]);

  const commit = (selected: SelectedDateRange) => {
    setRange({ from: parseDay(selected.from), to: parseDay(selected.to) });
    setOpen(false);
    onChange(selected);
  };

  const onApply = () => {
    if (range?.from && range.to) {
      commit({
        from: format(range.from, "yyyy-MM-dd"),
        to: format(range.to, "yyyy-MM-dd"),
      });
    }
  };

  const label = range?.from && range.to ? formatRangeLabel(range.from, range.to) : "Select range";
  const latestSelectable = maxDate ? parseDay(maxDate) : undefined;

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          type="button"
          variant="outline"
          size={size}
          aria-label={`Date range (${timezone}): ${label}`}
          className={cn(
            "justify-start gap-2 text-left font-normal",
            !range && "text-muted-foreground",
            className,
          )}
        >
          <CalendarIcon className="size-3.5 text-muted-foreground" />
          <span className="truncate">{label}</span>
        </Button>
      </PopoverTrigger>
      <PopoverContent className="flex w-auto flex-col gap-0 p-0 sm:flex-row" align={align}>
        <div className="flex flex-col gap-1 border-b p-2 sm:border-r sm:border-b-0">
          {PAST_PRESETS.map((preset) => {
            return (
              <Button
                key={preset.label}
                type="button"
                variant="ghost"
                size="sm"
                className="justify-start font-normal"
                onClick={() => {
                  return commit(preset.range(timezone));
                }}
              >
                {preset.label}
              </Button>
            );
          })}
          {includeFuturePresets && (
            <>
              <div className="my-1 h-px bg-border" />
              {FUTURE_PRESETS.map((preset) => {
                return (
                  <Button
                    key={preset.label}
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="justify-start font-normal"
                    onClick={() => {
                      return commit(preset.range(timezone));
                    }}
                  >
                    {preset.label}
                  </Button>
                );
              })}
              <div className="my-1 h-px bg-border" />
            </>
          )}
          {CALENDAR_PRESETS.map((preset) => {
            return (
              <Button
                key={preset.label}
                type="button"
                variant="ghost"
                size="sm"
                className="justify-start font-normal"
                onClick={() => {
                  return commit(preset.range(timezone));
                }}
              >
                {preset.label}
              </Button>
            );
          })}
        </div>
        <div className="flex flex-col">
          <Calendar
            mode="range"
            defaultMonth={range?.from}
            selected={range}
            onSelect={setRange}
            numberOfMonths={2}
            weekStartsOn={1}
            disabled={
              latestSelectable
                ? (date) => {
                    return date > latestSelectable;
                  }
                : undefined
            }
          />
          <div className="flex justify-end gap-2 border-t p-2">
            <Button
              type="button"
              variant="ghost"
              size="sm"
              onClick={() => {
                return setOpen(false);
              }}
            >
              Cancel
            </Button>
            <Button type="button" size="sm" disabled={!range?.from || !range.to} onClick={onApply}>
              Set range
            </Button>
          </div>
        </div>
      </PopoverContent>
    </Popover>
  );
}
