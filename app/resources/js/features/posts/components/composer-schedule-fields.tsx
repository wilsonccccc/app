import { Button } from "@zilfu/ui/button";
import { Popover, PopoverContent, PopoverTrigger } from "@zilfu/ui/popover";
import * as chrono from "chrono-node";
import {
  addDays,
  format,
  formatDistanceToNowStrict,
  isToday,
  isTomorrow,
  nextMonday,
  startOfToday,
} from "date-fns";
import {
  CalendarIcon,
  CheckIcon,
  ChevronDownIcon,
  ClockIcon,
  FileTextIcon,
  SearchIcon,
  type LucideIcon,
  SendIcon,
} from "lucide-react";
import { type ReactNode, useState } from "react";
import { cn } from "@/shared/lib/utils";
import type { PostMode } from "../domain/post-composer";
import type { AvailableSlot } from "../types";

/** "Today, 18:00", "Tomorrow, 09:00", "Fri 24, 12:30". */
function shortMoment(date: Date): string {
  const day = isToday(date) ? "Today" : isTomorrow(date) ? "Tomorrow" : format(date, "EEE d");

  return `${day}, ${format(date, "HH:mm")}`;
}

/** Whether a suggested moment is still ahead (a minute's grace for "now"). */
function future(date: Date): boolean {
  return date.getTime() > Date.now() - 60_000;
}

/**
 * Moments to offer before anything is typed: the usual "later"s, one click.
 */
function defaultSuggestions(): Date[] {
  const tomorrow = addDays(startOfToday(), 1);
  const monday = nextMonday(startOfToday());
  const inAnHour = new Date(Date.now() + 60 * 60_000);

  tomorrow.setHours(9, 0, 0, 0);
  monday.setHours(9, 0, 0, 0);
  inAnHour.setMinutes(Math.ceil(inAnHour.getMinutes() / 15) * 15, 0, 0);

  return [inAnHour, tomorrow, monday];
}

/**
 * What the writer typed, read as dates: "tomorrow 9am", "next fri 18:00",
 * "in 2 hours". A day with no time lands at 09:00 — "friday" means friday
 * morning far more often than friday at this very minute.
 */
function parseSuggestions(text: string): Date[] {
  const seen = new Set<number>();

  return chrono
    .parse(text, new Date(), { forwardDate: true })
    .map((result) => {
      const date = result.start.date();

      if (!result.start.isCertain("hour")) {
        date.setHours(9, 0, 0, 0);
      }

      return date;
    })
    .filter((date) => {
      const key = date.getTime();

      if (seen.has(key)) {
        return false;
      }

      seen.add(key);

      return true;
    })
    .slice(0, 3);
}

/**
 * Pick a moment by saying it. Type "tomorrow 9am" or "next friday 18:00" and
 * the readings appear underneath as ready-made choices — Enter takes the
 * first. Before anything is typed the usual "later"s are offered instead.
 */
function SchedulePicker({
  value,
  onChange,
  onDone,
}: {
  value: Date | undefined;
  onChange: (date: Date) => void;
  /** The moment is chosen: close the list. */
  onDone: () => void;
}) {
  const [text, setText] = useState("");
  const suggestions = text.trim() === "" ? defaultSuggestions() : parseSuggestions(text);

  const choose = (date: Date) => {
    onChange(date);
    onDone();
  };

  // Laid out exactly like the slot list — same rows, same indent — so the two
  // ways of picking a moment read as one.
  return (
    <div className="mx-1.5 mb-1.5 flex flex-col gap-0.5">
      {/* A faint outline and no fill: a field, but one that sits back and
          leaves the rows under it to carry the weight. */}
      <div className="relative mb-1.5">
        <SearchIcon
          aria-hidden
          className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
        />
        <input
          type="text"
          // oxlint-disable-next-line jsx-a11y/no-autofocus -- opening this choice means typing a moment
          autoFocus
          aria-label="When, in your own words"
          placeholder="Try “tomorrow 9am” or “next fri 18:00”"
          value={text}
          onChange={(event) => {
            return setText(event.target.value);
          }}
          onKeyDown={(event) => {
            if (event.key !== "Enter") {
              return;
            }

            // Enter here picks a moment; it must never submit the post.
            event.preventDefault();

            const first = suggestions.find(future);

            if (first) {
              choose(first);
            }
          }}
          className="h-8 w-full rounded-md border border-border/50 bg-transparent pr-2.5 pl-8 text-xs transition-colors outline-none placeholder:text-muted-foreground/70 hover:border-border focus-visible:border-foreground/25"
        />
      </div>

      {suggestions.length === 0 ? (
        <p className="py-1.5 pr-2.5 pl-8 text-xs text-muted-foreground">
          Couldn't read that as a date.
        </p>
      ) : (
        <div role="radiogroup" aria-label="Suggested times" className="flex flex-col gap-0.5">
          {suggestions.map((date) => {
            const ok = future(date);
            const picked = value !== undefined && date.getTime() === value.getTime();

            return (
              <button
                key={date.getTime()}
                type="button"
                role="radio"
                aria-checked={picked}
                disabled={!ok}
                onClick={() => {
                  return choose(date);
                }}
                className={cn(
                  "flex shrink-0 cursor-pointer items-center justify-between gap-3 rounded-md py-1.5 pr-2.5 pl-8 text-left text-xs transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-default disabled:opacity-40",
                  picked
                    ? "bg-background text-foreground shadow-xs"
                    : "text-muted-foreground hover:bg-background/60 hover:text-foreground",
                )}
              >
                <span className="font-medium tabular-nums">{shortMoment(date)}</span>
                <span className="text-muted-foreground">
                  {ok ? formatDistanceToNowStrict(date, { addSuffix: true }) : "Already passed"}
                </span>
              </button>
            );
          })}
        </div>
      )}
    </div>
  );
}

/** One choice in the list: an icon, what it is, and when that lands. */
function Choice({
  icon: Icon,
  label,
  detail,
  active,
  onSelect,
  children,
}: {
  icon: LucideIcon;
  label: string;
  detail: string;
  active: boolean;
  onSelect: () => void;
  /** Shown under the row while it is the active choice — its picker. */
  children?: ReactNode;
}) {
  return (
    <div className={cn("rounded-md transition-colors", active && "bg-muted")}>
      <button
        type="button"
        role="radio"
        aria-checked={active}
        aria-label={label}
        onClick={onSelect}
        className={cn(
          "flex w-full cursor-pointer items-center gap-3 rounded-md px-2.5 py-2 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring",
          !active && "hover:bg-muted/50",
        )}
      >
        <Icon
          className={cn("size-4 shrink-0", active ? "text-primary" : "text-muted-foreground")}
        />
        <span className="flex min-w-0 flex-1 flex-col">
          <span className="text-sm font-medium">{label}</span>
          <span className="truncate text-xs text-muted-foreground">{detail}</span>
        </span>
        {active && <CheckIcon className="size-4 shrink-0 text-primary" />}
      </button>
      {active && children}
    </div>
  );
}

/**
 * The composer's send control: one button that says what will happen and
 * when — "Schedule · Thu 23, 09:00", "Publish Now" — and an arrow beside it
 * for changing either.
 *
 * Timing used to be a mode switch, a separate picker and the button, which
 * left the writer assembling a sentence out of three controls. Now the
 * sentence is the button, and the arrow opens one short list: publish now,
 * the next posting slot (with the rest under it), a date of your own — whose
 * calendar opens in place — and, set apart, saving as a draft.
 */
export function ComposerSendButton({
  label,
  mode,
  onModeChange,
  scheduledAt,
  onScheduledAtChange,
  availableSlots,
  selectedSlotMs,
  onSlotChange,
  canChoose,
  disabled,
  atMark,
  onOpen,
}: {
  /** What the button does, as `composerSubmitLabel` words it. */
  label: string;
  mode: PostMode;
  onModeChange: (mode: string) => void;
  scheduledAt: Date | undefined;
  onScheduledAtChange: (date: Date | undefined) => void;
  availableSlots: AvailableSlot[];
  selectedSlotMs: string;
  onSlotChange: (value: string) => void;
  /** False for a member who may only save drafts: no arrow, no moment. */
  canChoose: boolean;
  disabled: boolean;
  /** The banner line refusing the schedule, when one does — marks the arrow. */
  atMark?: string;
  /** Runs as the list opens — to fetch the slots it names. */
  onOpen?: () => void;
}) {
  const [open, setOpen] = useState(false);

  // The list portals here, inside the composer sheet: portalled to the body
  // it sat outside the sheet's scroll lock, and the slot list could not scroll.
  const [container, setContainer] = useState<HTMLDivElement | null>(null);

  const slot = availableSlots.find((candidate) => {
    return String(candidate.timestamp_ms) === selectedSlotMs;
  });

  const nextSlot = availableSlots[0];

  const moment =
    mode === "schedule" && scheduledAt
      ? shortMoment(scheduledAt)
      : mode === "slot" && slot
        ? shortMoment(new Date(slot.timestamp_ms))
        : undefined;

  return (
    <div ref={setContainer} className="flex shrink-0 items-center">
      <Button
        type="submit"
        disabled={disabled}
        className={cn("h-9 gap-1.5 border-0 px-4", canChoose && "rounded-r-none")}
      >
        {label}
        {/* Part of what the button says, but not its name: the name stays the
            action, and the moment is announced with the arrow's state. */}
        {canChoose && moment && (
          <span aria-hidden className="font-normal text-primary-foreground/75 tabular-nums">
            {moment}
          </span>
        )}
      </Button>
      {canChoose && (
        <Popover
          open={open}
          onOpenChange={(next) => {
            if (next) {
              onOpen?.();
            }

            setOpen(next);
          }}
        >
          <PopoverTrigger asChild>
            <Button
              type="button"
              size="icon"
              aria-label={moment ? `Choose when (now ${moment})` : "Choose when"}
              aria-invalid={atMark !== undefined}
              aria-describedby={atMark}
              disabled={disabled}
              className="h-9 w-8 rounded-l-none border-0 aria-invalid:ring-2 aria-invalid:ring-destructive/40"
            >
              <ChevronDownIcon className="size-4" />
            </Button>
          </PopoverTrigger>
          <PopoverContent
            container={container}
            align="end"
            side="top"
            sideOffset={8}
            className="w-80 gap-0 p-1.5"
            onOpenAutoFocus={(event) => {
              return event.preventDefault();
            }}
          >
            <div role="radiogroup" aria-label="When to post" className="flex flex-col gap-0.5">
              <Choice
                icon={SendIcon}
                label="Publish now"
                detail="Goes out right away"
                active={mode === "publish"}
                onSelect={() => {
                  onModeChange("publish");
                  setOpen(false);
                }}
              />
              <Choice
                icon={ClockIcon}
                label="Next slot"
                detail={
                  nextSlot
                    ? `${shortMoment(new Date(nextSlot.timestamp_ms))} · ${formatDistanceToNowStrict(new Date(nextSlot.timestamp_ms), { addSuffix: true })}`
                    : "No posting times yet — add them in Settings"
                }
                active={mode === "slot"}
                onSelect={() => {
                  onModeChange("slot");

                  if (nextSlot && !slot) {
                    onSlotChange(String(nextSlot.timestamp_ms));
                  }
                }}
              >
                {/* Every upcoming slot, one per line with how far off it is;
                    a long queue scrolls inside the row instead of growing the
                    list past the screen. */}
                {availableSlots.length > 1 && (
                  <div
                    role="radiogroup"
                    aria-label="Available slot"
                    className="mx-1.5 mb-1.5 flex max-h-44 flex-col gap-0.5 overflow-y-auto"
                  >
                    {availableSlots.map((candidate) => {
                      const value = String(candidate.timestamp_ms);
                      const at = new Date(candidate.timestamp_ms);
                      const picked = selectedSlotMs === value;

                      return (
                        <button
                          key={value}
                          type="button"
                          role="radio"
                          aria-checked={picked}
                          title={candidate.label}
                          onClick={() => {
                            // Picking the slot is the whole decision.
                            onSlotChange(value);
                            setOpen(false);
                          }}
                          className={cn(
                            "flex shrink-0 cursor-pointer items-center justify-between gap-3 rounded-md py-1.5 pr-2.5 pl-8 text-left text-xs transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring",
                            picked
                              ? "bg-background text-foreground shadow-xs"
                              : "text-muted-foreground hover:bg-background/60 hover:text-foreground",
                          )}
                        >
                          <span className="font-medium tabular-nums">{shortMoment(at)}</span>
                          <span className="text-muted-foreground">
                            {formatDistanceToNowStrict(at, { addSuffix: true })}
                          </span>
                        </button>
                      );
                    })}
                  </div>
                )}
              </Choice>
              <Choice
                icon={CalendarIcon}
                label="Pick date & time"
                detail={
                  mode === "schedule" && scheduledAt
                    ? format(scheduledAt, "EEE, MMM d 'at' HH:mm")
                    : "Any day and time you like"
                }
                active={mode === "schedule"}
                onSelect={() => {
                  return onModeChange("schedule");
                }}
              >
                <SchedulePicker
                  value={scheduledAt}
                  onChange={onScheduledAtChange}
                  onDone={() => {
                    return setOpen(false);
                  }}
                />
              </Choice>
              <Choice
                icon={FileTextIcon}
                label="Draft"
                detail="Save it without a time"
                active={mode === "draft"}
                onSelect={() => {
                  onModeChange("draft");
                  setOpen(false);
                }}
              />
            </div>
          </PopoverContent>
        </Popover>
      )}
    </div>
  );
}
